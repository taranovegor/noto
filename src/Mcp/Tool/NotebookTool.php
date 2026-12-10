<?php

namespace App\Mcp\Tool;

use App\Component\Searcher\Attribute\MapSearch;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\SearcherInterface;
use App\Dto\Notebook\CreateNotebookDto;
use App\Dto\Notebook\UpdateNotebookDto;
use App\Entity\Notebook;
use App\Exception\VersionConflictException;
use App\Factory\Notebook\NotebookResponseDtoFactory;
use App\Service\Notebook\NotebookManager;
use App\Service\Notebook\NotebookSearchDefinition;
use App\Service\VersionedUpdater;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\RequestContext;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Uid\Uuid;

class NotebookTool extends AbstractTool
{
    /**
     * @param SearcherInterface<Notebook> $searcher
     */
    public function __construct(
        private readonly NotebookManager $notebookManager,
        private readonly NotebookResponseDtoFactory $factory,
        private readonly SearcherInterface $searcher,
        private readonly VersionedUpdater $updater,
    ) {
    }

    #[McpTool(
        name: 'search_notebooks',
        description: '[Query Tool] Search and filter notebooks with optional sorting and pagination.',
        annotations: new ToolAnnotations(
            readOnlyHint: true,
            destructiveHint: false,
            idempotentHint: true,
        ),
    )]
    #[Schema(type: 'object', properties: [
        'filter' => [
            'type' => ['object', 'null'],
            'description' => 'Filter conditions object with field-value pairs.',
            'properties' => [
                'query' => [
                    'type' => ['string', 'null'],
                    'description' => 'Search query text (full-text search across title and description)',
                    'example' => 'project planning',
                ],
            ],
        ],
        'sort' => [
            'type' => ['string', 'null'],
            'description' => 'Sort fields separated by semicolon. Prefix with - for DESC. Available: createdAt, updatedAt.',
            'example' => '-updatedAt',
        ],
        'limit' => [
            'type' => ['integer', 'null'],
            'description' => 'Maximum number of results to return',
            'example' => 20,
            'default' => 20,
            'minimum' => 1,
        ],
        'offset' => [
            'type' => ['integer', 'null'],
            'description' => 'Number of results to skip for pagination',
            'example' => 0,
            'default' => 0,
            'minimum' => 0,
        ],
    ])]
    public function search(RequestContext $context): CallToolResult
    {
        return $this->handle($context, function (#[MapSearch(NotebookSearchDefinition::class)] SearchQuery $query): CallToolResult {
            return $this->success(
                $this->searcher->search($query)->map($this->factory->create(...))->getData(),
                [AbstractNormalizer::GROUPS => ['notebook:list'], AbstractNormalizer::IGNORED_ATTRIBUTES => ['extractionInstructions', 'version']],
            );
        });
    }

    #[McpTool(
        name: 'get_notebook',
        description: '[Query Tool] Get a notebook by UUID with all its fields and its version. Call it before you change the notebook.',
        annotations: new ToolAnnotations(
            readOnlyHint: true,
            destructiveHint: false,
            idempotentHint: true,
        ),
    )]
    public function get(
        RequestContext $context,
        #[Schema(description: 'UUID of the notebook', format: 'uuid')]
        string $notebookId,
    ): CallToolResult {
        return $this->handle($context, fn (): CallToolResult => $this->success(
            $this->factory->create($this->notebookManager->get(Uuid::fromString($notebookId))),
            [AbstractNormalizer::GROUPS => ['notebook:read']],
        ));
    }

    #[McpTool(
        name: 'create_notebook',
        description: '[Create Tool] Create a new notebook.',
        annotations: new ToolAnnotations(
            readOnlyHint: false,
            destructiveHint: false,
            idempotentHint: false,
        ),
    )]
    #[Schema(type: 'object', properties: [
        'title' => [
            'type' => 'string',
            'description' => 'Notebook title',
            'minLength' => 1,
            'maxLength' => 255,
            'example' => 'Project Alpha',
        ],
        'description' => [
            'type' => 'string',
            'description' => 'Notebook description',
            'minLength' => 1,
            'example' => 'All notes related to Project Alpha',
        ],
    ], required: ['title', 'description'])]
    public function create(RequestContext $context): CallToolResult
    {
        return $this->handle($context, function (CreateNotebookDto $dto): CallToolResult {
            $notebook = $this->notebookManager->create($dto);

            return $this->success($this->factory->create($notebook), [
                AbstractNormalizer::GROUPS => ['notebook:read'],
            ]);
        });
    }

    /**
     * @param list<array{field: string, oldText: string, newText: string}>|null $edits
     */
    #[McpTool(
        name: 'update_notebook',
        description: '[Update Tool] Update one or more fields of an existing notebook.',
        annotations: new ToolAnnotations(
            readOnlyHint: false,
            destructiveHint: true,
            idempotentHint: true,
        ),
    )]
    #[Schema(type: 'object', properties: [
        'title' => [
            'type' => ['string', 'null'],
            'description' => 'New notebook title. Omit to keep current value.',
            'maxLength' => 255,
        ],
        'description' => [
            'type' => ['string', 'null'],
            'description' => 'New notebook description. Replaces the whole description and requires `version`. To change part of the description, pass edits instead. Omit to keep current value.',
        ],
        'extractionInstructions' => [
            'type' => ['string', 'null'],
            'description' => 'New instructions for extracting content into this notebook. Replaces the whole instructions and requires `version`. To change part of them, pass edits instead. Omit to keep current value.',
        ],
    ])]
    public function update(
        RequestContext $context,
        #[Schema(description: 'UUID of the notebook to update', format: 'uuid')]
        string $notebookId,
        #[Schema(description: 'The notebook version you read. Required when you replace the whole description or extractionInstructions. If the notebook changed since then, the tool refuses and returns the current notebook.')]
        ?int $version = null,
        #[Schema(
            description: 'Fragment edits of long text fields, applied in order. Each oldText must occur exactly once in the current text. Edits need no version. If any edit does not apply, nothing is saved.',
            items: [
                'type' => 'object',
                'properties' => [
                    'field' => ['type' => 'string', 'enum' => ['description', 'extractionInstructions']],
                    'oldText' => ['type' => 'string', 'minLength' => 1, 'description' => 'Exact text to replace. Include enough surrounding text to make it unique.'],
                    'newText' => ['type' => 'string', 'description' => 'Text to put in its place. An empty string deletes oldText.'],
                ],
                'required' => ['field', 'oldText', 'newText'],
            ],
            minItems: 1,
        )]
        ?array $edits = null,
    ): CallToolResult {
        return $this->handle($context, function (UpdateNotebookDto $dto) use ($notebookId, $version, $edits): CallToolResult {
            $notebook = $this->notebookManager->get(Uuid::fromString($notebookId));
            $this->assertVersionGiven($dto, $version);

            try {
                $this->updater->update(
                    $notebook,
                    $version,
                    $dto,
                    $this->fieldEdits($edits),
                    fn (UpdateNotebookDto $changes) => $this->notebookManager->update($notebook, $changes),
                );
            } catch (VersionConflictException $e) {
                return $this->conflict($e, $this->factory->create($notebook), [AbstractNormalizer::GROUPS => ['notebook:read']]);
            }

            return $this->success($this->factory->create($notebook), [
                AbstractNormalizer::GROUPS => ['notebook:read'],
            ]);
        });
    }
}
