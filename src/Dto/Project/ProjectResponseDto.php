<?php

namespace App\Dto\Project;

use Symfony\Component\Uid\Uuid;

readonly class ProjectResponseDto
{
    /**
     * @param array<string> $aliases
     * @param list<string>  $remotes normalized git remote URLs
     */
    public function __construct(
        public Uuid $id,
        public string $name,
        public string $prefix,
        public array $aliases,
        public array $remotes,
        public \DateTimeImmutable $createdAt,
        public int $version,
    ) {
    }
}
