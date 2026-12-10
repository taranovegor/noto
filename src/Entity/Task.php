<?php

namespace App\Entity;

use App\Component\Ai\Store\Attribute\Indexable;
use App\Contract\HasUpdatedAtInterface;
use App\Contract\LinkSourceInterface;
use App\Contract\VersionableInterface;
use App\Enum\RefType;
use App\Enum\TaskPriority;
use App\Service\Task\TaskCodeGenerator;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tasks')]
#[Indexable('id', fields: ['name', 'note'])]
#[ORM\HasLifecycleCallbacks]
class Task implements ReferenceableInterface, HasUpdatedAtInterface, VersionableInterface, LinkSourceInterface
{
    use ReferenceableTrait;
    use HasCreatedAtTrait;
    use HasUpdatedAtTrait;
    use HasVersionTrait;

    #[ORM\ManyToOne(targetEntity: Project::class, inversedBy: 'tasks')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public private(set) ?Project $project = null;

    #[ORM\Column(unique: true, nullable: true)]
    public private(set) ?string $code = null;

    #[ORM\Column(length: 255)]
    public string $name;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(length: 20, nullable: true, enumType: TaskPriority::class)]
    public ?TaskPriority $priority = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $deadline = null;

    #[ORM\Column(type: 'text')]
    public string $note = '';

    public function __construct(string $name)
    {
        $this->initRef();
        $this->name = $name;
        $this->createdAt = new \DateTimeImmutable();
        $this->touchUpdatedAt();
    }

    public function isCompleted(): bool
    {
        return null !== $this->completedAt;
    }

    /**
     * Completing an already completed task keeps its original completion time.
     */
    public function setCompleted(bool $completed): void
    {
        if (!$completed) {
            $this->completedAt = null;

            return;
        }

        $this->completedAt ??= new \DateTimeImmutable();
    }

    public static function getRefType(): RefType
    {
        return RefType::Task;
    }

    public function getContent(): string
    {
        return $this->note;
    }

    /**
     * @param string $code MUST be unique per each project. Please, use TaskCodeGenerator
     *
     * @see TaskCodeGenerator::generate()
     */
    public function setProject(Project $project, string $code): void
    {
        $this->project = $project;
        $this->code = $code;
    }
}
