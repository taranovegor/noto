<?php

namespace App\Entity;

use App\Enum\FlashcardRating;
use App\Enum\FlashcardState;
use App\Repository\FlashcardReviewLogRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: FlashcardReviewLogRepository::class)]
#[ORM\Table(name: 'flashcard_review_logs')]
#[ORM\Index(columns: ['reviewed_at'])]
class FlashcardReviewLog
{
    use UidTrait;

    #[ORM\ManyToOne(targetEntity: Flashcard::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Flashcard $flashcard;

    #[ORM\Column(type: 'smallint', enumType: FlashcardRating::class)]
    public FlashcardRating $rating;

    #[ORM\Column(type: 'smallint', enumType: FlashcardState::class)]
    public FlashcardState $stateBefore;

    #[ORM\Column(type: 'float')]
    public float $stabilityBefore;

    #[ORM\Column(type: 'float')]
    public float $difficultyBefore;

    #[ORM\Column(type: 'integer')]
    public int $elapsedDays;

    #[ORM\Column(type: 'integer')]
    public int $scheduledDays;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $reviewedAt;

    public function __construct(
        Flashcard $flashcard,
        FlashcardRating $rating,
        FlashcardState $stateBefore,
        float $stabilityBefore,
        float $difficultyBefore,
        int $elapsedDays,
        int $scheduledDays,
        \DateTimeImmutable $reviewedAt,
    ) {
        $this->id = Uuid::v7();
        $this->flashcard = $flashcard;
        $this->rating = $rating;
        $this->stateBefore = $stateBefore;
        $this->stabilityBefore = $stabilityBefore;
        $this->difficultyBefore = $difficultyBefore;
        $this->elapsedDays = $elapsedDays;
        $this->scheduledDays = $scheduledDays;
        $this->reviewedAt = $reviewedAt;
    }
}
