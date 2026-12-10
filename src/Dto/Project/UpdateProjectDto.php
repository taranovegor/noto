<?php

namespace App\Dto\Project;

use App\Component\Git\Constraint\RemoteUrl;
use App\Component\TextEdit\Attribute\EditableText;
use App\Component\Validator\Constraint\EntityExists;
use App\Entity\Project;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateProjectDto
{
    /**
     * @param array<string>|null $aliases
     * @param array<string>|null $remotes      git remote URLs; null keeps the current list
     * @param string|null        $instructions null keeps the current text, a blank string clears it
     */
    public function __construct(
        public ?string $name = null,
        #[EntityExists(entityClass: Project::class, field: 'prefix')]
        public ?string $prefix = null,
        public ?array $aliases = null,
        #[Assert\All([new RemoteUrl()])]
        public ?array $remotes = null,
        #[EditableText]
        public ?string $instructions = null,
    ) {
    }
}
