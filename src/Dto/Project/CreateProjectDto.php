<?php

namespace App\Dto\Project;

use App\Component\Git\Constraint\RemoteUrl;
use App\Component\Validator\Constraint\EntityExists;
use App\Entity\Project;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateProjectDto
{
    /**
     * @param array<string> $aliases
     * @param array<string> $remotes git remote URLs of the project's repositories
     */
    public function __construct(
        #[Assert\NotBlank]
        public string $name,
        #[EntityExists(entityClass: Project::class, field: 'prefix')]
        #[Assert\NotBlank]
        public string $prefix,
        public array $aliases = [],
        #[Assert\All([new RemoteUrl()])]
        public array $remotes = [],
        public ?string $instructions = null,
    ) {
    }
}
