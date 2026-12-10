<?php

namespace App\Mcp\Tool;

use App\Dto\Project\CreateProjectDto;
use App\Dto\Project\UpdateProjectDto;
use App\Exception\VersionConflictException;
use App\Factory\Project\ProjectResponseDtoFactory;
use App\Service\Project\ProjectManager;
use App\Service\VersionedUpdater;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\RequestContext;
use Symfony\Component\Uid\Uuid;

class ProjectTool extends AbstractTool
{
    public function __construct(
        private readonly ProjectManager $projectManager,
        private readonly ProjectResponseDtoFactory $factory,
        private readonly VersionedUpdater $updater,
    ) {
    }

    #[McpTool(
        name: 'get_project',
        description: '[Query Tool] Get a project by UUID with its task-writing rules (`instructions`). Call it before you create or update a task in the project, and follow the rules.',
        annotations: new ToolAnnotations(
            readOnlyHint: true,
            destructiveHint: false,
            idempotentHint: true,
        ),
    )]
    public function get(
        RequestContext $context,
        #[Schema(description: 'UUID of the project', format: 'uuid')]
        string $projectId,
    ): CallToolResult {
        return $this->handle($context, fn (): object => $this->factory->createDetails(
            $this->projectManager->get(Uuid::fromString($projectId)),
        ));
    }

    #[McpTool(
        name: 'create_project',
        description: '[Create Tool] Create a new project.',
        annotations: new ToolAnnotations(
            readOnlyHint: false,
            destructiveHint: false,
            idempotentHint: false,
        ),
    )]
    #[Schema(type: 'object', properties: [
        'name' => [
            'type' => 'string',
            'description' => 'Human-readable project name (1-255 characters). Examples: "Backend API", "Mobile App", "Website Redesign"',
            'minLength' => 1,
            'maxLength' => 255,
            'example' => 'Backend API',
        ],
        'prefix' => [
            'type' => 'string',
            'description' => 'Unique 3-character uppercase prefix (A-Z only). Used to auto-generate task codes: prefix + number (e.g., PRJ-1, PRJ-2). Must be unique across all projects.',
            'minLength' => 3,
            'maxLength' => 3,
            'pattern' => '^[A-Z]{3}$',
            'example' => 'PRJ',
        ],
        'aliases' => [
            'type' => 'array',
            'description' => 'Optional list of alternative names or aliases for searching (e.g. ["backend", "api", "rest"]). Help find the project by other names.',
            'items' => ['type' => 'string'],
            'example' => ['backend', 'api'],
        ],
        'remotes' => [
            'type' => 'array',
            'description' => 'Optional git remote URLs of the project\'s repositories, in SSH, HTTPS or scp-like form. Stored in normalized form "host/namespace/name".',
            'items' => ['type' => 'string'],
            'example' => ['git@github.com:acme/backend.git', 'https://github.com/acme/frontend'],
        ],
        'instructions' => [
            'type' => ['string', 'null'],
            'description' => 'Optional Markdown rules for writing the project\'s tasks: structure, formatting and amount of detail of task names and notes.',
            'example' => 'Write notes as business logic only. Do not name classes or files.',
        ],
    ], required: ['name', 'prefix'])]
    public function create(RequestContext $context): CallToolResult
    {
        return $this->handle($context, function (CreateProjectDto $dto): object {
            $project = $this->projectManager->create($dto);

            return $this->factory->createDetails($project);
        });
    }

    /**
     * @param list<array{field: string, oldText: string, newText: string}>|null $edits
     */
    #[McpTool(
        name: 'update_project',
        description: '[Update Tool] Update one or more fields of an existing project.',
        annotations: new ToolAnnotations(
            readOnlyHint: false,
            destructiveHint: true,
            idempotentHint: true,
        ),
    )]
    #[Schema(type: 'object', properties: [
        'name' => [
            'type' => ['string', 'null'],
            'description' => 'New project name (1-255 characters). Omit to keep the current value.',
            'minLength' => 1,
            'maxLength' => 255,
            'example' => 'Updated Backend API',
        ],
        'prefix' => [
            'type' => ['string', 'null'],
            'description' => 'New 3-character uppercase prefix (A-Z only). Must be unique. Changing prefix affects future task codes but not existing ones. Omit to keep the current value.',
            'minLength' => 3,
            'maxLength' => 3,
            'pattern' => '^[A-Z]{3}$',
            'example' => 'BAK',
        ],
        'aliases' => [
            'type' => ['array', 'null'],
            'description' => 'New list of aliases. Replaces the entire existing list. Pass empty array to clear aliases. Omit to keep the current value.',
            'items' => ['type' => 'string'],
            'example' => ['backend', 'rest-api', 'server'],
        ],
        'remotes' => [
            'type' => ['array', 'null'],
            'description' => 'New list of git remote URLs. Replaces the entire existing list. Pass empty array to clear remotes. Omit to keep the current value.',
            'items' => ['type' => 'string'],
            'example' => ['git@github.com:acme/backend.git'],
        ],
        'instructions' => [
            'type' => ['string', 'null'],
            'description' => 'New Markdown rules for writing the project\'s tasks. Replaces the entire text and requires `version`. To change part of the rules, pass edits instead. Pass an empty string to clear the rules. Omit to keep the current value.',
            'example' => 'Write notes as business logic only. Do not name classes or files.',
        ],
    ])]
    public function update(
        RequestContext $context,
        #[Schema(description: 'UUID of the project to update', format: 'uuid')]
        string $projectId,
        #[Schema(description: 'The project version you read. Required when you replace the whole instructions. If the project changed since then, the tool refuses and returns the current project.')]
        ?int $version = null,
        #[Schema(
            description: 'Fragment edits of long text fields, applied in order. Each oldText must occur exactly once in the current text. Edits need no version. If any edit does not apply, nothing is saved.',
            items: [
                'type' => 'object',
                'properties' => [
                    'field' => ['type' => 'string', 'enum' => ['instructions']],
                    'oldText' => ['type' => 'string', 'minLength' => 1, 'description' => 'Exact text to replace. Include enough surrounding text to make it unique.'],
                    'newText' => ['type' => 'string', 'description' => 'Text to put in its place. An empty string deletes oldText.'],
                ],
                'required' => ['field', 'oldText', 'newText'],
            ],
            minItems: 1,
        )]
        ?array $edits = null,
    ): CallToolResult {
        return $this->handle($context, function (UpdateProjectDto $dto) use ($projectId, $version, $edits): object {
            $project = $this->projectManager->get(Uuid::fromString($projectId));
            $this->assertVersionGiven($dto, $version);

            try {
                $this->updater->update(
                    $project,
                    $version,
                    $dto,
                    $this->fieldEdits($edits),
                    fn (UpdateProjectDto $changes) => $this->projectManager->update($project, $changes),
                );
            } catch (VersionConflictException $e) {
                return $this->conflict($e, $this->factory->createDetails($project), []);
            }

            return $this->factory->createDetails($project);
        });
    }
}
