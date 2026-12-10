<?php

namespace App\Dto\Project;

use Symfony\Component\Uid\Uuid;

/**
 * Single project with the fields that are too large for project lists.
 */
readonly class ProjectDetailsResponseDto extends ProjectResponseDto
{
    /**
     * @param array<string> $aliases
     * @param list<string>  $remotes
     */
    public function __construct(
        Uuid $id,
        string $name,
        string $prefix,
        array $aliases,
        array $remotes,
        \DateTimeImmutable $createdAt,
        int $version,
        public ?string $instructions,
    ) {
        parent::__construct($id, $name, $prefix, $aliases, $remotes, $createdAt, $version);
    }
}
