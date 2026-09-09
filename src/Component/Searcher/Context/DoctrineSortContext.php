<?php

namespace App\Component\Searcher\Context;

use Doctrine\ORM\QueryBuilder as DoctrineQueryBuilder;

readonly class DoctrineSortContext implements SortContextInterface
{
    public function __construct(
        private string $rootAlias,
        private DoctrineQueryBuilder $qb,
    ) {
    }

    public function getRootAlias(): string
    {
        return $this->rootAlias;
    }

    public function addOrderBy(string $sort, ?string $order = null): self
    {
        $this->qb->addOrderBy($sort, $order);

        return $this;
    }
}
