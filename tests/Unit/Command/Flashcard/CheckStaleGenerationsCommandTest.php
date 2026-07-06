<?php

namespace App\Tests\Unit\Command\Flashcard;

use App\Command\Flashcard\CheckStaleGenerationsCommand;
use App\Entity\FlashcardGeneration;
use App\Entity\Ref;
use App\Enum\FlashcardGenerationStatus;
use App\Enum\RefType;
use App\Repository\FlashcardGenerationRepository;
use App\Service\Flashcard\ContentProvider\FlashcardContentProviderRegistry;
use App\Service\Flashcard\FlashcardGenerationManager;
use App\Service\Flusher;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class CheckStaleGenerationsCommandTest extends TestCase
{
    private function manager(FlashcardGenerationRepository $repository): FlashcardGenerationManager
    {
        return new FlashcardGenerationManager(
            $repository,
            $this->createStub(Flusher::class),
            new FlashcardContentProviderRegistry([]),
            $this->createStub(EventDispatcherInterface::class),
        );
    }

    public function testMarksStaleGenerationsAsFailed(): void
    {
        $generation = new FlashcardGeneration(new Ref(RefType::Note));
        $generation->status = FlashcardGenerationStatus::Processing;

        $repository = $this->createStub(FlashcardGenerationRepository::class);
        $repository->method('findStale')->willReturn([$generation]);

        $tester = new CommandTester(new CheckStaleGenerationsCommand($repository, $this->manager($repository)));
        $tester->execute(['staleTimeout' => 'PT10M']);

        $tester->assertCommandIsSuccessful();
        $this->assertSame(FlashcardGenerationStatus::Failed, $generation->status);
        $this->assertStringContainsString('timed out after 10m', (string) $generation->errorMessage);
        $this->assertStringContainsString('Marked 1', $tester->getDisplay());
    }

    public function testNoStaleGenerations(): void
    {
        $repository = $this->createStub(FlashcardGenerationRepository::class);
        $repository->method('findStale')->willReturn([]);

        $tester = new CommandTester(new CheckStaleGenerationsCommand($repository, $this->manager($repository)));
        $tester->execute(['staleTimeout' => 'PT10M']);

        $tester->assertCommandIsSuccessful();
        $this->assertStringContainsString('No stale flashcard generations', $tester->getDisplay());
    }

    public function testInvalidDateInterval(): void
    {
        $repository = $this->createStub(FlashcardGenerationRepository::class);

        $tester = new CommandTester(new CheckStaleGenerationsCommand($repository, $this->manager($repository)));
        $tester->execute(['staleTimeout' => 'nonsense']);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('Invalid DateInterval', $tester->getDisplay());
    }
}
