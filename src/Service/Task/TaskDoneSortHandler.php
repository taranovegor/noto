<?php

namespace App\Service\Task;

use App\Component\Searcher\Context\DoctrineSortContext;
use App\Component\Searcher\Context\SortContextInterface;
use App\Component\Searcher\Definition\SortHandlerInterface;
use App\Component\Searcher\Enum\SortDirection;
use App\Enum\TaskStatus;

final readonly class TaskDoneSortHandler implements SortHandlerInterface
{
    public function __invoke(SortContextInterface $context, SortDirection $direction): void
    {
        if (!$context instanceof DoctrineSortContext) {
            throw new \InvalidArgumentException(sprintf('Sort context must be %s.', DoctrineSortContext::class));
        }

        $rootAlias = $context->getRootAlias();

        $context->addOrderBy(
            sprintf("CASE %s.status WHEN '%s' THEN 1 ELSE 0 END", $rootAlias, TaskStatus::Done->value),
            strtoupper($direction->value),
        );
    }
}
