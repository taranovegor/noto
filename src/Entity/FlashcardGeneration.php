<?php

namespace App\Entity;

use App\Component\Broadcaster\Attribute\Broadcastable;
use App\Contract\HasUpdatedAtInterface;
use App\Enum\FlashcardGenerationStatus;
use App\Repository\FlashcardGenerationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: FlashcardGenerationRepository::class)]
#[ORM\Table(name: 'flashcard_generations')]
#[ORM\UniqueConstraint(
    name: 'uniq_flashcard_generation_active',
    columns: ['source_id'],
    options: ['where' => '(finished_at IS NULL)'],
)]
#[Broadcastable(namespace: 'flashcard_generations')]
class FlashcardGeneration implements HasUpdatedAtInterface
{
    use UidTrait;
    use HasCreatedAtTrait;
    use HasUpdatedAtTrait;

    #[ORM\ManyToOne(targetEntity: Ref::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Ref $source;

    #[ORM\Column(enumType: FlashcardGenerationStatus::class)]
    public FlashcardGenerationStatus $status = FlashcardGenerationStatus::Pending;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $instructions = null;

    #[ORM\Column(type: 'integer')]
    public int $generatedCount = 0;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $errorMessage = null;

    public function __construct(Ref $source, ?string $instructions = null)
    {
        $this->id = Uuid::v7();
        $this->source = $source;
        $this->instructions = $instructions;
        $this->createdAt = new \DateTimeImmutable();
        $this->touchUpdatedAt();
    }

    public function isActive(): bool
    {
        return in_array($this->status, [FlashcardGenerationStatus::Pending, FlashcardGenerationStatus::Processing], true);
    }
}
