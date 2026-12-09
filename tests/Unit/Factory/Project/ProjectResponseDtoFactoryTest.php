<?php

namespace App\Tests\Unit\Factory\Project;

use App\Entity\Project;
use App\Factory\Project\ProjectResponseDtoFactory;
use PHPUnit\Framework\TestCase;

class ProjectResponseDtoFactoryTest extends TestCase
{
    public function testCreateLeavesOutInstructions(): void
    {
        $project = new Project('Test', 'TST');
        $project->instructions = 'Rules.';

        $dto = new ProjectResponseDtoFactory()->create($project);

        $this->assertObjectNotHasProperty('instructions', $dto);
    }

    public function testCreateDetailsIncludesInstructions(): void
    {
        $project = new Project('Test', 'TST');
        $project->aliases = ['test'];
        $project->remotes = ['github.com/acme/test'];
        $project->instructions = 'Rules.';

        $dto = new ProjectResponseDtoFactory()->createDetails($project);

        $this->assertSame($project->id, $dto->id);
        $this->assertSame('TST', $dto->prefix);
        $this->assertSame(['test'], $dto->aliases);
        $this->assertSame(['github.com/acme/test'], $dto->remotes);
        $this->assertSame('Rules.', $dto->instructions);
    }
}
