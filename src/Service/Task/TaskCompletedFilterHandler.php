<?php

namespace App\Service\Task;

use App\Component\Searcher\Context\DoctrineFilterContext;
use App\Component\Searcher\Context\FilterContextInterface;
use App\Component\Searcher\Definition\FilterHandlerInterface;
use App\Component\Searcher\Enum\OperatorInterface;

/**
 * Filters tasks by whether they have a completion time.
 */
final readonly class TaskCompletedFilterHandler implements FilterHandlerInterface
{
    public function __invoke(FilterContextInterface $context, OperatorInterface $operator, mixed $value): void
    {
        if (!$context instanceof DoctrineFilterContext) {
            throw new \InvalidArgumentException(sprintf('Filter context must be %s.', DoctrineFilterContext::class));
        }

        if (!is_bool($value)) {
            throw new \InvalidArgumentException('Completed filter value must be a boolean.');
        }

        $field = sprintf('%s.completedAt', $context->getRootAlias());

        $context->andWhere($value ? $context->expr()->isNotNull($field) : $context->expr()->isNull($field));
    }
}
