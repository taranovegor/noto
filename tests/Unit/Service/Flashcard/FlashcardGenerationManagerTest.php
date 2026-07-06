<?php

namespace App\Tests\Unit\Service\Flashcard;

use App\Entity\FlashcardGeneration;
use App\Entity\Ref;
use App\Enum\FlashcardGenerationStatus;
use App\Enum\RefType;
use App\Event\Flashcard\FlashcardGenerationEvent;
use App\Exception\FlashcardGenerationAlreadyActiveException;
use App\Exception\UnsupportedFlashcardSourceException;
use App\Repository\FlashcardGenerationRepository;
use App\Service\Flashcard\ContentProvider\FlashcardContentProvider;
use App\Service\Flashcard\ContentProvider\FlashcardContentProviderRegistry;
use App\Service\Flashcard\FlashcardGenerationManager;
use App\Service\Flusher;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class FlashcardGenerationManagerTest extends TestCase
{
    public function testStartThrowsForUnsupportedSourceType(): void
    {
        $manager = $this->makeManager(supports: false);
        $source = new Ref(RefType::Task);

        $this->expectException(UnsupportedFlashcardSourceException::class);

        $manager->startGeneration($source, null);
    }

    public function testStartThrowsWhenGenerationIsAlreadyActive(): void
    {
        $source = new Ref(RefType::Note);
        $repository = $this->createStub(FlashcardGenerationRepository::class);
        $repository->method('findActiveBySource')->willReturn(new FlashcardGeneration($source));

        $manager = $this->makeManager(repository: $repository);

        $this->expectException(FlashcardGenerationAlreadyActiveException::class);

        $manager->startGeneration($source, null);
    }

    public function testStartConvertsConcurrentUniqueViolationToAlreadyActive(): void
    {
        $source = new Ref(RefType::Note);
        $repository = $this->createMock(FlashcardGenerationRepository::class);
        $repository->method('findActiveBySource')->willReturn(null);
        $repository->expects($this->once())->method('add');

        $flusher = $this->createStub(Flusher::class);
        $flusher->method('flush')->willThrowException(
            $this->createStub(UniqueConstraintViolationException::class),
        );

        $this->expectException(FlashcardGenerationAlreadyActiveException::class);

        $this->makeManager(repository: $repository, flusher: $flusher)->startGeneration($source, null);
    }

    public function testStartCreatesGenerationAndDispatchesStartedEvent(): void
    {
        $source = new Ref(RefType::Note);
        $repository = $this->createMock(FlashcardGenerationRepository::class);
        $flusher = $this->createMock(Flusher::class);
        $dispatcher = $this->createMock(EventDispatcherInterface::class);

        $repository->method('findActiveBySource')->willReturn(null);
        $repository->expects($this->once())->method('add');
        $flusher->expects($this->once())->method('flush');
        $dispatcher->expects($this->once())->method('dispatch')->with(
            $this->isInstanceOf(FlashcardGenerationEvent::class),
            FlashcardGenerationEvent::Started,
        );

        $generation = $this->makeManager(
            repository: $repository,
            flusher: $flusher,
            dispatcher: $dispatcher,
        )->startGeneration($source, 'focus on formulas');

        $this->assertSame($source, $generation->source);
        $this->assertSame(FlashcardGenerationStatus::Pending, $generation->status);
        $this->assertSame('focus on formulas', $generation->instructions);
    }

    public function testMarkProcessing(): void
    {
        $flusher = $this->createMock(Flusher::class);
        $flusher->expects($this->once())->method('flush');

        $generation = new FlashcardGeneration(new Ref(RefType::Note));
        $this->makeManager(flusher: $flusher)->markProcessing($generation);

        $this->assertSame(FlashcardGenerationStatus::Processing, $generation->status);
        $this->assertNotNull($generation->startedAt);
    }

    public function testMarkDone(): void
    {
        $flusher = $this->createMock(Flusher::class);
        $flusher->expects($this->once())->method('flush');

        $generation = new FlashcardGeneration(new Ref(RefType::Note));
        $this->makeManager(flusher: $flusher)->markDone($generation, 7);

        $this->assertSame(FlashcardGenerationStatus::Done, $generation->status);
        $this->assertSame(7, $generation->generatedCount);
        $this->assertNotNull($generation->finishedAt);
    }

    public function testMarkFailed(): void
    {
        $flusher = $this->createMock(Flusher::class);
        $flusher->expects($this->once())->method('flush');

        $generation = new FlashcardGeneration(new Ref(RefType::Note));
        $this->makeManager(flusher: $flusher)->markFailed($generation, new \RuntimeException('boom'));

        $this->assertSame(FlashcardGenerationStatus::Failed, $generation->status);
        $this->assertSame('boom', $generation->errorMessage);
        $this->assertNotNull($generation->finishedAt);
    }

    private function makeManager(
        bool $supports = true,
        ?FlashcardGenerationRepository $repository = null,
        ?Flusher $flusher = null,
        ?EventDispatcherInterface $dispatcher = null,
    ): FlashcardGenerationManager {
        $provider = $this->createStub(FlashcardContentProvider::class);
        $provider->method('supports')->willReturn($supports);

        return new FlashcardGenerationManager(
            $repository ?? $this->createStub(FlashcardGenerationRepository::class),
            $flusher ?? $this->createStub(Flusher::class),
            new FlashcardContentProviderRegistry([$provider]),
            $dispatcher ?? $this->createStub(EventDispatcherInterface::class),
        );
    }
}
