<?php

namespace App\Factory\Flashcard;

use App\Dto\Flashcard\FlashcardGenerationResponseDto;
use App\Entity\FlashcardGeneration;

final readonly class FlashcardGenerationResponseDtoFactory
{
    public function create(FlashcardGeneration $generation): FlashcardGenerationResponseDto
    {
        return new FlashcardGenerationResponseDto(
            id: $generation->id,
            status: $generation->status,
            instructions: $generation->instructions,
            generatedCount: $generation->generatedCount,
            startedAt: $generation->startedAt,
            finishedAt: $generation->finishedAt,
            errorMessage: $generation->errorMessage,
            createdAt: $generation->createdAt,
            updatedAt: $generation->updatedAt,
        );
    }
}
