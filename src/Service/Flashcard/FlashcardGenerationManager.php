<?php

namespace App\Service\Flashcard;

use App\Entity\FlashcardGeneration;
use App\Entity\Ref;
use App\Enum\FlashcardGenerationStatus;
use App\Event\Flashcard\FlashcardGenerationEvent;
use App\Exception\FlashcardGenerationAlreadyActiveException;
use App\Exception\UnsupportedFlashcardSourceException;
use App\Repository\FlashcardGenerationRepository;
use App\Service\Flashcard\ContentProvider\FlashcardContentProviderRegistry;
use App\Service\Flusher;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final readonly class FlashcardGenerationManager
{
    public function __construct(
        private FlashcardGenerationRepository $repository,
        private Flusher $flusher,
        private FlashcardContentProviderRegistry $providerRegistry,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @throws UnsupportedFlashcardSourceException       if no content provider handles this RefType
     * @throws FlashcardGenerationAlreadyActiveException if a generation for this source is pending/processing
     */
    public function startGeneration(Ref $source, ?string $instructions): FlashcardGeneration
    {
        if (!$this->providerRegistry->supports($source->type)) {
            throw new UnsupportedFlashcardSourceException($source->type);
        }

        if (null !== $this->findActiveBySource($source)) {
            throw new FlashcardGenerationAlreadyActiveException($source);
        }

        try {
            $generation = $this->create($source, $instructions);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request won the race; the partial unique index rejected ours.
            throw new FlashcardGenerationAlreadyActiveException($source);
        }

        $this->eventDispatcher->dispatch(new FlashcardGenerationEvent($generation), FlashcardGenerationEvent::Started);

        return $generation;
    }

    public function create(Ref $source, ?string $instructions = null): FlashcardGeneration
    {
        $generation = new FlashcardGeneration($source, $instructions);
        $this->repository->add($generation);
        $this->flusher->flush();

        return $generation;
    }

    public function findActiveBySource(Ref $source): ?FlashcardGeneration
    {
        return $this->repository->findActiveBySource($source);
    }

    public function markProcessing(FlashcardGeneration $generation): void
    {
        $generation->status = FlashcardGenerationStatus::Processing;
        $generation->startedAt = new \DateTimeImmutable();
        $generation->touchUpdatedAt();
        $this->flusher->flush();
    }

    public function markDone(FlashcardGeneration $generation, int $count): void
    {
        $generation->status = FlashcardGenerationStatus::Done;
        $generation->finishedAt = new \DateTimeImmutable();
        $generation->generatedCount = $count;
        $generation->touchUpdatedAt();
        $this->flusher->flush();
    }

    public function markFailed(FlashcardGeneration $generation, \Throwable $error): void
    {
        $generation->status = FlashcardGenerationStatus::Failed;
        $generation->finishedAt = new \DateTimeImmutable();
        $generation->errorMessage = $error->getMessage();
        $generation->touchUpdatedAt();
        $this->flusher->flush();
    }
}
