<?php

namespace App\Dto\Flashcard;

use App\Enum\FlashcardGenerationStatus;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

final readonly class FlashcardGenerationResponseDto
{
    public function __construct(
        #[Groups(['flashcard_generation:read'])]
        public Uuid $id,
        #[Groups(['flashcard_generation:read'])]
        public FlashcardGenerationStatus $status,
        #[Groups(['flashcard_generation:read'])]
        public ?string $instructions,
        #[Groups(['flashcard_generation:read'])]
        public int $generatedCount,
        #[Groups(['flashcard_generation:read'])]
        public ?\DateTimeImmutable $startedAt,
        #[Groups(['flashcard_generation:read'])]
        public ?\DateTimeImmutable $finishedAt,
        #[Groups(['flashcard_generation:read'])]
        public ?string $errorMessage,
        #[Groups(['flashcard_generation:read'])]
        public \DateTimeImmutable $createdAt,
        #[Groups(['flashcard_generation:read'])]
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
