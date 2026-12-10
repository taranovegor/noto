<?php

namespace App\Factory\Project;

use App\Dto\Project\ProjectDetailsResponseDto;
use App\Dto\Project\ProjectResponseDto;
use App\Entity\Project;

class ProjectResponseDtoFactory
{
    public function create(Project $project): ProjectResponseDto
    {
        return new ProjectResponseDto(
            $project->id,
            $project->name,
            $project->prefix,
            $project->aliases,
            $project->remotes,
            $project->createdAt,
            $project->version,
        );
    }

    public function createDetails(Project $project): ProjectDetailsResponseDto
    {
        return new ProjectDetailsResponseDto(
            $project->id,
            $project->name,
            $project->prefix,
            $project->aliases,
            $project->remotes,
            $project->createdAt,
            $project->version,
            $project->instructions,
        );
    }
}
