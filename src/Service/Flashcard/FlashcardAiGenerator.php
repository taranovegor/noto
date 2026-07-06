<?php

namespace App\Service\Flashcard;

use App\Component\Ai\Extractor\Content\Text;
use App\Component\Ai\Extractor\ExtractionRequest;
use App\Component\Ai\Extractor\Extractor;
use App\Dto\Flashcard\FlashcardPair;
use App\Dto\Flashcard\FlashcardSet;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class FlashcardAiGenerator
{
    public function __construct(
        private Extractor $extractor,
        private FlashcardPromptBuilder $promptBuilder,
        #[Autowire(service: 'monolog.logger.flashcard')]
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return FlashcardPair[]
     *
     * @throws \ReflectionException
     */
    public function generate(string $content, ?string $instructions = null): array
    {
        $this->logger->debug('Sending flashcard generation request.');

        $request = new ExtractionRequest(
            systemPrompt: $this->promptBuilder->systemPrompt(),
            content: [new Text($this->promptBuilder->userPrompt($content, $instructions))],
            schemaClass: FlashcardSet::class,
        );

        $result = $this->extractor->extract($request);

        \assert($result instanceof FlashcardSet);

        $this->logger->info('Flashcard generation completed.', [
            'count' => count($result->flashcards),
        ]);

        return $result->flashcards;
    }
}
