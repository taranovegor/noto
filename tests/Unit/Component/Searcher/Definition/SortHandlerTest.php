<?php

namespace App\Tests\Unit\Component\Searcher\Definition;

use App\Component\Searcher\Context\DoctrineSortContext;
use App\Component\Searcher\Context\SortContextInterface;
use App\Component\Searcher\Definition\SortHandlerInterface;
use App\Component\Searcher\Enum\SortDirection;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

class SortHandlerTest extends TestCase
{
    public function testSortHandlerIsInvokableWithCorrectSignature(): void
    {
        $handler = new class implements SortHandlerInterface {
            public bool $invoked = false;
            public SortContextInterface $receivedContext;
            public SortDirection $receivedDirection;

            public function __invoke(SortContextInterface $context, SortDirection $direction): void
            {
                $this->invoked = true;
                $this->receivedContext = $context;
                $this->receivedDirection = $direction;
            }
        };

        $queryBuilderStub = $this->createStub(QueryBuilder::class);
        $context = new DoctrineSortContext('e', $queryBuilderStub);

        $handler($context, SortDirection::ASC);

        $this->assertTrue($handler->invoked);
        $this->assertSame($context, $handler->receivedContext);
        $this->assertSame(SortDirection::ASC, $handler->receivedDirection);
    }

    public function testSortHandlerReceivesBothDirections(): void
    {
        $receivedDirections = [];

        $handler = new class($receivedDirections) implements SortHandlerInterface {
            public function __construct(private array &$receivedDirections)
            {
            }

            public function __invoke(SortContextInterface $context, SortDirection $direction): void
            {
                $this->receivedDirections[] = $direction;
            }
        };

        $queryBuilderStub = $this->createStub(QueryBuilder::class);
        $context = new DoctrineSortContext('e', $queryBuilderStub);

        $handler($context, SortDirection::ASC);
        $handler($context, SortDirection::DESC);

        $this->assertCount(2, $receivedDirections);
        $this->assertSame(SortDirection::ASC, $receivedDirections[0]);
        $this->assertSame(SortDirection::DESC, $receivedDirections[1]);
    }
}
