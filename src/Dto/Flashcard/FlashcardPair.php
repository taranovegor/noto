<?php

namespace App\Dto\Flashcard;

use App\Component\Ai\StructuredOutput\Attribute\Schema;

final readonly class FlashcardPair
{
    public function __construct(
        #[Schema(description: 'Question, term, or concept — the front of the card')]
        public string $front,
        #[Schema(description: 'Answer, definition, or explanation — the back of the card')]
        public string $back,
    ) {
    }
}
