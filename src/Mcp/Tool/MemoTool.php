<?php

namespace App\Mcp\Tool;

use App\Component\Searcher\Attribute\MapSearch;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\SearcherInterface;
use App\Dto\Memo\CreateMemoDto;
use App\Dto\Memo\UpdateMemoDto;
use App\Entity\Memo;
use App\Exception\VersionConflictException;
use App\Factory\Memo\MemoResponseDtoFactory;
use App\Service\Memo\MemoManager;
use App\Service\Memo\MemoSearchDefinition;
use App\Service\VersionedUpdater;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\RequestContext;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Uid\Uuid;

class MemoTool extends AbstractTool
{
    /**
     * @param SearcherInterface<Memo> $searcher
     */
    public function __construct(
        private readonly MemoManager $memoManager,
        private readonly MemoResponseDtoFactory $factory,
        private readonly SearcherInterface $searcher,
        private readonly VersionedUpdater $updater,
    ) {
    }

    #[McpTool(
        name: 'search_memos',
        description: '[Query Tool] Search and filter memos with optional sorting and pagination.',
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
                    'description' => 'Search query text (full-text search)',
                    'example' => 'I left my keys at',
                ],
            ],
        ],
        'sort' => [
            'type' => ['string', 'null'],
            'description' => 'Sort fields separated by semicolon. Prefix with - for DESC, omit or use no prefix for ASC. Examples: "-updatedAt" (newest first), "createdAt" (oldest first)',
            'example' => '-updatedAt',
            'default' => '',
        ],
        'limit' => [
            'type' => ['integer', 'null'],
            'description' => 'Maximum number of results to return (pagination page size)',
            'example' => 20,
            'default' => 20,
            'minimum' => 1,
        ],
        'offset' => [
            'type' => ['integer', 'null'],
            'description' => 'Number of results to skip, for pagination. Use with limit to paginate through results.',
            'example' => 0,
            'default' => 0,
            'minimum' => 0,
        ],
    ])]
    public function search(
        RequestContext $context,
    ): CallToolResult {
        return $this->handle($context, function (#[MapSearch(MemoSearchDefinition::class)] SearchQuery $query): CallToolResult {
            return $this->success(
                $this->searcher->search($query)->map($this->factory->create(...))->getData(),
                [AbstractNormalizer::GROUPS => ['memo:list'], AbstractNormalizer::IGNORED_ATTRIBUTES => ['version']],
            );
        });
    }

    #[McpTool(
        name: 'get_memo',
        description: '[Query Tool] Get a memo by UUID with all its fields and its version. Call it before you change the memo.',
        annotations: new ToolAnnotations(
            readOnlyHint: true,
            destructiveHint: false,
            idempotentHint: true,
        ),
    )]
    public function get(
        RequestContext $context,
        #[Schema(description: 'UUID of the memo', format: 'uuid')]
        string $memoId,
    ): CallToolResult {
        return $this->handle($context, fn (): CallToolResult => $this->success(
            $this->factory->create($this->memoManager->get(Uuid::fromString($memoId))),
            [AbstractNormalizer::GROUPS => ['memo:read']],
        ));
    }

    #[McpTool(
        name: 'create_memo',
        description: '[Create Tool] Create a new memo.',
        annotations: new ToolAnnotations(
            readOnlyHint: false,
            destructiveHint: false,
            idempotentHint: false,
        ),
    )]
    #[Schema(type: 'object', properties: [
        'content' => [
            'type' => 'string',
            'description' => 'Memo content/body. First line starting with # is used as the title.',
            'minLength' => 1,
            'example' => '# My Memo\n\nThis is the content...',
        ],
    ], required: ['content'])]
    public function create(RequestContext $context): CallToolResult
    {
        return $this->handle($context, function (CreateMemoDto $dto): object {
            $memo = $this->memoManager->create($dto);

            return $this->success($this->factory->create($memo), [
                AbstractNormalizer::GROUPS => ['memo:read'],
            ]);
        });
    }

    /**
     * @param list<array{field: string, oldText: string, newText: string}>|null $edits
     */
    #[McpTool(
        name: 'update_memo',
        description: '[Update Tool] Update one or more fields of an existing memo.',
        annotations: new ToolAnnotations(
            readOnlyHint: false,
            destructiveHint: true,
            idempotentHint: true,
        ),
    )]
    #[Schema(type: 'object', properties: [
        'content' => [
            'type' => ['string', 'null'],
            'description' => 'New memo content. First line starting with # is used as the title. Replaces the whole content and requires `version`. To change part of the content, pass edits instead. Omit to keep the current value.',
            'minLength' => 1,
            'example' => '# Updated Title\n\nUpdated content...',
        ],
    ])]
    public function update(
        RequestContext $context,
        #[Schema(description: 'UUID of the memo to update', format: 'uuid')]
        string $memoId,
        #[Schema(description: 'The memo version you read. Required when you replace the whole content. If the memo changed since then, the tool refuses and returns the current memo.')]
        ?int $version = null,
        #[Schema(
            description: 'Fragment edits of long text fields, applied in order. Each oldText must occur exactly once in the current text. Edits need no version. If any edit does not apply, nothing is saved.',
            items: [
                'type' => 'object',
                'properties' => [
                    'field' => ['type' => 'string', 'enum' => ['content']],
                    'oldText' => ['type' => 'string', 'minLength' => 1, 'description' => 'Exact text to replace. Include enough surrounding text to make it unique.'],
                    'newText' => ['type' => 'string', 'description' => 'Text to put in its place. An empty string deletes oldText.'],
                ],
                'required' => ['field', 'oldText', 'newText'],
            ],
            minItems: 1,
        )]
        ?array $edits = null,
    ): CallToolResult {
        return $this->handle($context, function (UpdateMemoDto $dto) use ($memoId, $version, $edits): object {
            $memo = $this->memoManager->get(Uuid::fromString($memoId));
            $this->assertVersionGiven($dto, $version);

            try {
                $this->updater->update(
                    $memo,
                    $version,
                    $dto,
                    $this->fieldEdits($edits),
                    fn (UpdateMemoDto $changes) => $this->memoManager->update($memo, $changes),
                );
            } catch (VersionConflictException $e) {
                return $this->conflict($e, $this->factory->create($memo), [AbstractNormalizer::GROUPS => ['memo:read']]);
            }

            return $this->success($this->factory->create($memo), [
                AbstractNormalizer::GROUPS => ['memo:read'],
            ]);
        });
    }
}
