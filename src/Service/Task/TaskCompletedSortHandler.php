<?php

namespace App\Service\Task;

use App\Component\Searcher\Context\DoctrineSortContext;
use App\Component\Searcher\Context\SortContextInterface;
use App\Component\Searcher\Definition\SortHandlerInterface;
use App\Component\Searcher\Enum\SortDirection;

final readonly class TaskCompletedSortHandler implements SortHandlerInterface
{
    public function __invoke(SortContextInterface $context, SortDirection $direction): void
    {
        if (!$context instanceof DoctrineSortContext) {
            throw new \InvalidArgumentException(sprintf('Sort context must be %s.', DoctrineSortContext::class));
        }

        $context->addOrderBy(
            sprintf('CASE WHEN %s.completedAt IS NULL THEN 0 ELSE 1 END', $context->getRootAlias()),
            strtoupper($direction->value),
        );
    }
}
