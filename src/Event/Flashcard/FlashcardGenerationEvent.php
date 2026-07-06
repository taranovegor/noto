<?php

namespace App\Event\Flashcard;

use App\Entity\FlashcardGeneration;
use Symfony\Contracts\EventDispatcher\Event;

final class FlashcardGenerationEvent extends Event
{
    public const string Started = 'flashcard_generation.started';

    public function __construct(
        public readonly FlashcardGeneration $generation,
    ) {
    }
}
