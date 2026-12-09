<?php

namespace App\Service\Project;

use App\Component\Git\RemoteUrlNormalizer;
use App\Dto\Project\CreateProjectDto;
use App\Dto\Project\UpdateProjectDto;
use App\Entity\Project;
use App\Exception\EntityNotFoundException;
use App\Exception\InvalidRemoteUrlException;
use App\Repository\ProjectRepository;
use App\Service\Flusher;
use Symfony\Component\Uid\Uuid;

final readonly class ProjectManager
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private RemoteUrlNormalizer $remoteUrlNormalizer,
        private Flusher $flusher,
    ) {
    }

    /**
     * @throws InvalidRemoteUrlException
     */
    public function create(CreateProjectDto $dto): Project
    {
        $project = new Project($dto->name, $dto->prefix);
        $project->aliases = $dto->aliases;
        $project->remotes = $this->normalizeRemotes($dto->remotes);

        $this->projectRepository->add($project);

        $this->flusher->flush();

        return $project;
    }

    public function get(Uuid $id): Project
    {
        return $this->projectRepository->find($id) ?? throw new EntityNotFoundException(Project::class, $id);
    }

    /**
     * @throws InvalidRemoteUrlException
     */
    public function update(Project $project, UpdateProjectDto $dto): void
    {
        if (null !== $dto->name) {
            $project->name = $dto->name;
        }

        if (null !== $dto->prefix) {
            $project->prefix = $dto->prefix;
        }

        if (null !== $dto->aliases) {
            $project->aliases = $dto->aliases;
        }

        if (null !== $dto->remotes) {
            $project->remotes = $this->normalizeRemotes($dto->remotes);
        }

        $this->flusher->flush();
    }

    /**
     * @param array<string> $remotes
     *
     * @return list<string> unique normalized URLs
     *
     * @throws InvalidRemoteUrlException
     */
    private function normalizeRemotes(array $remotes): array
    {
        $urls = array_map(
            fn (string $remote) => $this->remoteUrlNormalizer->normalize($remote) ?? throw new InvalidRemoteUrlException($remote),
            $remotes,
        );

        return array_values(array_unique($urls));
    }
}
