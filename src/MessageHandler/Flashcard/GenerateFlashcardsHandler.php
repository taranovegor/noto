<?php

namespace App\MessageHandler\Flashcard;

use App\Entity\ReferenceableInterface;
use App\Message\Flashcard\GenerateFlashcards;
use App\Repository\FlashcardGenerationRepository;
use App\Service\Flashcard\ContentProvider\FlashcardContentProviderRegistry;
use App\Service\Flashcard\FlashcardAiGenerator;
use App\Service\Flashcard\FlashcardGenerationManager;
use App\Service\Flashcard\FlashcardManager;
use App\Service\Ref\RefDereferencer;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class GenerateFlashcardsHandler
{
    public function __construct(
        private FlashcardGenerationRepository $generationRepository,
        private FlashcardGenerationManager $generationManager,
        private FlashcardManager $flashcardManager,
        private RefDereferencer $refDereferencer,
        private FlashcardContentProviderRegistry $providerRegistry,
        private FlashcardAiGenerator $aiGenerator,
        #[Autowire(service: 'monolog.logger.flashcard')]
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(GenerateFlashcards $message): void
    {
        $generation = $this->generationRepository->find($message->generationId);
        if (null === $generation) {
            $this->logger->error('Generation not found.', ['generationId' => $message->generationId]);

            return;
        }

        if (!$generation->isActive()) {
            $this->logger->info('Generation is no longer active, skipping.', [
                'generationId' => $message->generationId,
                'status' => $generation->status->value,
            ]);

            return;
        }

        $this->generationManager->markProcessing($generation);

        $entity = $this->refDereferencer->dereference($generation->source);

        if (!$entity instanceof ReferenceableInterface) {
            $this->logger->error('Could not dereference source ref.', ['refId' => $generation->source->id]);
            $this->generationManager->markFailed($generation, new \RuntimeException('Source could not be dereferenced'));

            return;
        }

        $provider = $this->providerRegistry->get($generation->source->type);

        try {
            $pairs = $this->aiGenerator->generate(
                $provider->getContent($entity),
                $generation->instructions,
            );
        } catch (\Throwable $e) {
            $this->logger->error('Flashcard AI generation failed.', [
                'refId' => $generation->source->id,
                'error' => $e->getMessage(),
            ]);
            $this->generationManager->markFailed($generation, $e);

            return;
        }

        foreach ($pairs as $pair) {
            $this->flashcardManager->createFromGeneration($pair->front, $pair->back, $generation->source);
        }

        $this->generationManager->markDone($generation, count($pairs));

        $this->logger->info('Flashcards generated and persisted.', [
            'refId' => $generation->source->id,
            'count' => count($pairs),
        ]);
    }
}
