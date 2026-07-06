<?php

namespace App\Dto\Flashcard;

use App\Enum\FlashcardState;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

readonly class FlashcardResponseDto
{
    public function __construct(
        #[Groups(['flashcard:read', 'flashcard:list'])]
        public Uuid $id,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public string $front,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public string $back,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public bool $approved,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public \DateTimeInterface $due,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public FlashcardState $state,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public int $reps,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public int $lapses,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public ?float $retrievability,

        #[Groups(['flashcard:read'])]
        public float $stability,

        #[Groups(['flashcard:read'])]
        public float $difficulty,

        #[Groups(['flashcard:read'])]
        public int $scheduledDays,

        #[Groups(['flashcard:read'])]
        public ?\DateTimeInterface $lastReview,

        #[Groups(['flashcard:read', 'flashcard:list'])]
        public \DateTimeInterface $createdAt,
    ) {
    }
}
