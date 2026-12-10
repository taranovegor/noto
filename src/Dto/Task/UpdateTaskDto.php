<?php

namespace App\Dto\Task;

use App\Component\TextEdit\Attribute\EditableText;
use App\Component\Validator\Constraint\EntityExists;
use App\Entity\Project;
use App\Enum\TaskPriority;
use Symfony\Component\Uid\Uuid;

final readonly class UpdateTaskDto
{
    public function __construct(
        #[EntityExists(entityClass: Project::class, field: 'id')]
        public ?Uuid $projectId = null,
        public ?string $name = null,
        public ?TaskPriority $priority = null,
        public ?bool $completed = null,
        public ?\DateTimeImmutable $deadline = null,
        #[EditableText]
        public ?string $note = null,
    ) {
    }
}
