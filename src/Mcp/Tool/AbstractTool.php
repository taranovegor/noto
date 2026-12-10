<?php

namespace App\Mcp\Tool;

use App\Component\Searcher\Attribute\MapSearch;
use App\Component\Searcher\Dto\SearchableInterface;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\Resolver\McpSearchDtoResolver;
use App\Component\TextEdit\Dto\FieldEdit;
use App\Component\TextEdit\Exception\TextEditException;
use App\Component\TextEdit\TextEditsApplier;
use App\Exception\VersionConflictException;
use App\Exception\VersionRequiredException;
use App\Mcp\AbstractMcpComponent;
use Doctrine\ORM\OptimisticLockException;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\RequestContext;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

class AbstractTool extends AbstractMcpComponent
{
    public static function getSubscribedServices(): array
    {
        return array_merge(parent::getSubscribedServices(), [
            'search_dto_validator' => McpSearchDtoResolver::class,
            'text_edits_applier' => TextEditsApplier::class,
        ]);
    }

    /**
     * @param array<string, mixed>|list<array<string, mixed>>|object $data
     * @param array<string, mixed>                                   $context
     */
    protected function success(array|object $data, array $context = []): CallToolResult
    {
        return $this->result($data, false, $context);
    }

    /**
     * @param array<string, mixed>|list<array<string, mixed>>|object $data
     * @param array<string, mixed>                                   $context
     */
    protected function error(array|object $data, array $context = []): CallToolResult
    {
        return $this->result($data, true, $context);
    }

    /**
     * @param array<string, mixed>|list<array<string, mixed>>|object $data
     * @param array<string, mixed>                                   $context
     */
    protected function result(array|object $data, bool $isError, array $context = []): CallToolResult
    {
        $items = is_iterable($data) ? $data : [$data];
        $content = [];
        foreach ($items as $item) {
            $content[] = new TextContent($this->yaml($item, $context));
        }

        return new CallToolResult($content, $isError);
    }

    protected function validationError(ConstraintViolationListInterface $violations): CallToolResult
    {
        $structuredContent = [];
        foreach ($violations as $violation) {
            $structuredContent[] = [
                'field' => $violation->getPropertyPath(),
                'message' => $violation->getMessage(),
                'invalid_value' => $violation->getInvalidValue(),
            ];
        }

        return $this->error($structuredContent);
    }

    /**
     * Handles MCP tool invocation with optional validation and business logic execution.
     *
     * If the handler's first parameter is a class type, denormalizes request into it and validates.
     * Otherwise, calls the handler without arguments.
     *
     * @param RequestContext $context Request context containing tool parameters
     * @param callable       $handler Business logic handler. Can be called with denormalized object or no args. Returns CallToolResult for custom formatting or any value to wrap in success response.
     *
     * @return CallToolResult Execution result (validation errors, text edit errors, version conflicts or operation result)
     */
    protected function handle(
        RequestContext $context,
        callable $handler,
    ): CallToolResult {
        try {
            return $this->invoke($context, $handler);
        } catch (VersionConflictException $e) {
            return $this->error([[
                'error' => $e->getMessage(),
                'expectedVersion' => $e->expectedVersion,
                'currentVersion' => $e->currentVersion,
            ]]);
        } catch (OptimisticLockException) {
            return $this->error([['error' => 'The record changed during this update. Read it again and apply the change again.']]);
        } catch (TextEditException|VersionRequiredException $e) {
            return $this->error([['error' => $e->getMessage()]]);
        }
    }

    /**
     * Requires the version the caller read when the change DTO replaces a whole editable text field.
     *
     * @param ?int $version the version the caller read, or null if the caller did not pass one
     *
     * @throws VersionRequiredException if an editable text field is replaced without a version
     */
    protected function assertVersionGiven(object $changes, ?int $version): void
    {
        if (null !== $version) {
            return;
        }

        /** @var TextEditsApplier $applier */
        $applier = $this->container->get('text_edits_applier');
        foreach ($applier->editableFields($changes::class) as $field) {
            if (null !== get_object_vars($changes)[$field]) {
                throw new VersionRequiredException($field);
            }
        }
    }

    /**
     * @param list<array{field: string, oldText: string, newText: string}>|null $edits edits as the tool received them
     *
     * @return list<FieldEdit>
     */
    protected function fieldEdits(?array $edits): array
    {
        return array_map(
            static fn (array $edit): FieldEdit => new FieldEdit($edit['field'], $edit['oldText'], $edit['newText']),
            $edits ?? [],
        );
    }

    /**
     * Builds the version conflict error with the current record, so the caller can apply its change without another read.
     *
     * @param object               $current the current record as the read tool returns it
     * @param array<string, mixed> $context serializer context for the record
     */
    protected function conflict(VersionConflictException $e, object $current, array $context = []): CallToolResult
    {
        return $this->error([[
            'error' => $e->getMessage(),
            'expectedVersion' => $e->expectedVersion,
            'currentVersion' => $e->currentVersion,
            'current' => $current,
        ]], $context);
    }

    private function invoke(RequestContext $context, callable $handler): CallToolResult
    {
        $handlerReflection = new \ReflectionFunction($handler);
        $parameters = $handlerReflection->getParameters();

        if (empty($parameters)) {
            $result = $handler();
        } else {
            $param = $parameters[0];
            $paramType = $param->getType();

            if ($paramType instanceof \ReflectionNamedType && class_exists($paramType->getName())) {
                $dtoFqcn = $paramType->getName();
                $mapSearch = ($param->getAttributes(MapSearch::class)[0] ?? null)?->newInstance();

                if ($mapSearch instanceof MapSearch && is_a($dtoFqcn, SearchableInterface::class, true)) {
                    /** @var McpSearchDtoResolver $resolver */
                    $resolver = $this->container->get('search_dto_validator');
                    try {
                        /** @var object $dto */
                        $dto = $resolver->resolve($context->getRequest(), SearchQuery::class, $mapSearch->definition);
                    } catch (ValidationFailedException $e) {
                        return $this->validationError($e->getViolations());
                    }
                } else {
                    $dto = $this->denormalize($dtoFqcn, $context);
                }

                $violations = $this->validate($dto);
                if ($violations->count() > 0) {
                    return $this->validationError($violations);
                }

                $result = $handler($dto);
            } else {
                $result = $handler();
            }
        }

        if ($result instanceof CallToolResult) {
            return $result;
        }

        return $this->success($result);
    }
}
