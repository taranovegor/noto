<?php

namespace App\Factory\Flashcard;

use App\Dto\Flashcard\FlashcardResponseDto;
use App\Entity\Flashcard;

readonly class FlashcardResponseDtoFactory
{
    public function create(Flashcard $flashcard): FlashcardResponseDto
    {
        return new FlashcardResponseDto(
            id: $flashcard->id,
            front: $flashcard->front,
            back: $flashcard->back,
            approved: $flashcard->approved,
            due: $flashcard->due,
            state: $flashcard->state,
            reps: $flashcard->reps,
            lapses: $flashcard->lapses,
            retrievability: $flashcard->retrievability,
            stability: $flashcard->stability,
            difficulty: $flashcard->difficulty,
            scheduledDays: $flashcard->scheduledDays,
            lastReview: $flashcard->lastReview,
            createdAt: $flashcard->createdAt,
        );
    }
}
