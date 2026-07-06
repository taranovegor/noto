<?php

namespace App\Dto\Flashcard;

final readonly class FlashcardSet
{
    /**
     * @param list<FlashcardPair> $flashcards
     */
    public function __construct(
        public array $flashcards,
    ) {
    }
}
