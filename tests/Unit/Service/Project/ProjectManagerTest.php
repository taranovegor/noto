<?php

namespace App\Tests\Unit\Service\Project;

use App\Component\Git\RemoteUrlNormalizer;
use App\Dto\Project\CreateProjectDto;
use App\Dto\Project\UpdateProjectDto;
use App\Entity\Project;
use App\Exception\EntityNotFoundException;
use App\Exception\InvalidRemoteUrlException;
use App\Repository\ProjectRepository;
use App\Service\Flusher;
use App\Service\Project\ProjectManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

class ProjectManagerTest extends TestCase
{
    private ProjectRepository&MockObject $projectRepository;
    private ProjectManager $projectManager;

    protected function setUp(): void
    {
        $this->projectRepository = $this->createMock(ProjectRepository::class);
        $flusher = $this->createStub(Flusher::class);
        $this->projectManager = new ProjectManager($this->projectRepository, new RemoteUrlNormalizer(), $flusher);
    }

    public function testGetProjectReturnsProject(): void
    {
        $id = Uuid::v7();
        $project = new Project('Test Project', 'TST');

        $this->projectRepository->expects($this->once())
            ->method('find')
            ->with($id)
            ->willReturn($project);

        $result = $this->projectManager->get($id);

        $this->assertEquals($project, $result);
    }

    public function testGetProjectThrowsEntityNotFoundExceptionWhenNotFound(): void
    {
        $id = Uuid::v7();

        $this->projectRepository->expects($this->once())
            ->method('find')
            ->with($id)
            ->willReturn(null);

        $this->expectException(EntityNotFoundException::class);

        $this->projectManager->get($id);
    }

    public function testCreateStoresNormalizedUniqueRemotes(): void
    {
        $this->projectRepository->expects($this->once())->method('add');

        $project = $this->projectManager->create(new CreateProjectDto(
            name: 'Test',
            prefix: 'TST',
            remotes: ['git@github.com:acme/backend.git', 'https://github.com/acme/backend', 'https://github.com/acme/frontend'],
        ));

        $this->assertSame(['github.com/acme/backend', 'github.com/acme/frontend'], $project->remotes);
    }

    public function testUpdateReplacesRemotes(): void
    {
        $this->projectRepository->expects($this->never())->method('add');

        $project = new Project('Test', 'TST');
        $project->remotes = ['github.com/acme/old'];

        $this->projectManager->update($project, new UpdateProjectDto(remotes: ['git@github.com:acme/new.git']));

        $this->assertSame(['github.com/acme/new'], $project->remotes);
    }

    public function testUpdateKeepsRemotesWhenNull(): void
    {
        $this->projectRepository->expects($this->never())->method('add');

        $project = new Project('Test', 'TST');
        $project->remotes = ['github.com/acme/backend'];

        $this->projectManager->update($project, new UpdateProjectDto(name: 'Renamed'));

        $this->assertSame(['github.com/acme/backend'], $project->remotes);
    }

    public function testUpdateThrowsOnInvalidRemote(): void
    {
        $this->projectRepository->expects($this->never())->method('add');
        $project = new Project('Test', 'TST');
        $project->remotes = ['github.com/acme/backend'];

        $this->expectException(InvalidRemoteUrlException::class);

        try {
            $this->projectManager->update($project, new UpdateProjectDto(remotes: ['backend']));
        } finally {
            $this->assertSame(['github.com/acme/backend'], $project->remotes);
        }
    }

    public function testCreateStoresTrimmedInstructions(): void
    {
        $this->projectRepository->expects($this->once())->method('add');

        $project = $this->projectManager->create(new CreateProjectDto(
            name: 'Test',
            prefix: 'TST',
            instructions: "  Business logic only.\n",
        ));

        $this->assertSame('Business logic only.', $project->instructions);
    }

    public function testCreateStoresNullForBlankInstructions(): void
    {
        $this->projectRepository->expects($this->once())->method('add');

        $project = $this->projectManager->create(new CreateProjectDto(name: 'Test', prefix: 'TST', instructions: '  '));

        $this->assertNull($project->instructions);
    }

    public function testUpdateReplacesInstructions(): void
    {
        $this->projectRepository->expects($this->never())->method('add');

        $project = new Project('Test', 'TST');
        $project->instructions = 'Old rules.';

        $this->projectManager->update($project, new UpdateProjectDto(instructions: 'New rules.'));

        $this->assertSame('New rules.', $project->instructions);
    }

    public function testUpdateKeepsInstructionsWhenNull(): void
    {
        $this->projectRepository->expects($this->never())->method('add');

        $project = new Project('Test', 'TST');
        $project->instructions = 'Rules.';

        $this->projectManager->update($project, new UpdateProjectDto(name: 'Renamed'));

        $this->assertSame('Rules.', $project->instructions);
    }

    public function testUpdateClearsInstructionsWhenBlank(): void
    {
        $this->projectRepository->expects($this->never())->method('add');

        $project = new Project('Test', 'TST');
        $project->instructions = 'Rules.';

        $this->projectManager->update($project, new UpdateProjectDto(instructions: ''));

        $this->assertNull($project->instructions);
    }
}
