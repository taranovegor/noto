<?php

namespace App\Tests\Unit\Service\Task;

use App\Component\Searcher\Context\DoctrineSortContext;
use App\Component\Searcher\Context\SortContextInterface;
use App\Component\Searcher\Enum\SortDirection;
use App\Service\Task\TaskDoneSortHandler;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

class TaskDoneSortHandlerTest extends TestCase
{
    private TaskDoneSortHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new TaskDoneSortHandler();
    }

    public function testOrdersByDoneCaseExpressionAscending(): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $qb->expects($this->once())
            ->method('addOrderBy')
            ->with("CASE e.status WHEN 'done' THEN 1 ELSE 0 END", 'ASC');

        $context = new DoctrineSortContext('e', $qb);

        ($this->handler)($context, SortDirection::ASC);
    }

    public function testOrdersByDoneCaseExpressionDescending(): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $qb->expects($this->once())
            ->method('addOrderBy')
            ->with("CASE e.status WHEN 'done' THEN 1 ELSE 0 END", 'DESC');

        $context = new DoctrineSortContext('e', $qb);

        ($this->handler)($context, SortDirection::DESC);
    }

    public function testUsesGivenRootAlias(): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $qb->expects($this->once())
            ->method('addOrderBy')
            ->with("CASE t.status WHEN 'done' THEN 1 ELSE 0 END", 'ASC');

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
