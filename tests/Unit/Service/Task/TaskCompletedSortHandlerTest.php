<?php

namespace App\Tests\Unit\Service\Task;

use App\Component\Searcher\Context\DoctrineSortContext;
use App\Component\Searcher\Context\SortContextInterface;
use App\Component\Searcher\Enum\SortDirection;
use App\Service\Task\TaskCompletedSortHandler;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

class TaskCompletedSortHandlerTest extends TestCase
{
    private TaskCompletedSortHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new TaskCompletedSortHandler();
    }

    public function testOrdersByCompletedCaseExpressionAscending(): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $qb->expects($this->once())
            ->method('addOrderBy')
            ->with('CASE WHEN e.completedAt IS NULL THEN 0 ELSE 1 END', 'ASC');

        $context = new DoctrineSortContext('e', $qb);

        ($this->handler)($context, SortDirection::ASC);
    }

    public function testOrdersByCompletedCaseExpressionDescending(): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $qb->expects($this->once())
            ->method('addOrderBy')
            ->with('CASE WHEN e.completedAt IS NULL THEN 0 ELSE 1 END', 'DESC');

        $context = new DoctrineSortContext('e', $qb);

        ($this->handler)($context, SortDirection::DESC);
    }

    public function testUsesGivenRootAlias(): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $qb->expects($this->once())
            ->method('addOrderBy')
            ->with('CASE WHEN t.completedAt IS NULL THEN 0 ELSE 1 END', 'ASC');

        $context = new DoctrineSortContext('t', $qb);

        ($this->handler)($context, SortDirection::ASC);
    }

    public function testThrowsWhenContextIsNotDoctrineSortContext(): void
    {
        $context = $this->createStub(SortContextInterface::class);

        $this->expectException(\InvalidArgumentException::class);

        ($this->handler)($context, SortDirection::ASC);
    }
}
