<?php

namespace App\Entity;

use App\Enum\FlashcardState;
use App\Enum\RefType;
use App\Repository\FlashcardRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FlashcardRepository::class)]
#[ORM\Table(name: 'flashcards')]
#[ORM\Index(columns: ['due'], options: ['where' => '(approved = true)'])]
class Flashcard implements ReferenceableInterface
{
    use ReferenceableTrait;
    use HasCreatedAtTrait;

    #[ORM\Column(type: 'text')]
    public string $front;

    #[ORM\Column(type: 'text')]
    public string $back;

    #[ORM\Column(type: 'boolean')]
    public bool $approved = false;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $due;

    #[ORM\Column(type: 'float')]
    public float $stability = 0.0;

    #[ORM\Column(type: 'float')]
    public float $difficulty = 0.0;

    #[ORM\Column(type: 'integer')]
    public int $elapsedDays = 0;

    #[ORM\Column(type: 'integer')]
    public int $scheduledDays = 0;

    #[ORM\Column(type: 'integer')]
    public int $reps = 0;

    #[ORM\Column(type: 'integer')]
    public int $lapses = 0;

    #[ORM\Column(type: 'integer', enumType: FlashcardState::class)]
    public FlashcardState $state = FlashcardState::New;

    #[ORM\Column(type: 'integer')]
    public int $step = 0;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $lastReview = null;

    #[ORM\Column(type: 'float', nullable: true)]
    public ?float $retrievability = null;

    public function __construct(string $front, string $back)
    {
        $this->initRef();
        $this->front = $front;
        $this->back = $back;
        $this->due = new \DateTimeImmutable();
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function getRefType(): RefType
    {
        return RefType::Flashcard;
    }
}
