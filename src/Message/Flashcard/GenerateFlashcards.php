<?php

namespace App\Message\Flashcard;

use Symfony\Component\Uid\Uuid;

final readonly class GenerateFlashcards
{
    public function __construct(
        public Uuid $generationId,
    ) {
    }
}
