<?php

namespace App\Tests\Unit\Service\Task;

use App\Component\Searcher\Configurator\SearchConfigurator;
use App\Component\Searcher\Enum\FilterOperator;
use App\Entity\Task;
use App\Service\Task\TaskCompletedFilterHandler;
use App\Service\Task\TaskCompletedSortHandler;
use App\Service\Task\TaskSearchDefinition;
use PHPUnit\Framework\TestCase;

class TaskSearchDefinitionTest extends TestCase
{
    private TaskSearchDefinition $definition;

    protected function setUp(): void
    {
        $this->definition = new TaskSearchDefinition();
    }

    public function testGetEntityClassReturnsTaskClass(): void
    {
        $this->assertEquals(Task::class, $this->definition->getEntityClass());
    }

    public function testConfigureAddsCompletedFilterWithHandler(): void
    {
        $configurator = new SearchConfigurator();
        $this->definition->configure($configurator);

        $this->assertTrue($configurator->isFilterAllowed('completed'));
        $definition = $configurator->getFilterDefinition('completed');
        $this->assertNotNull($definition);
        $this->assertSame([FilterOperator::Eq], $definition->getOperators());
        $this->assertSame(TaskCompletedFilterHandler::class, $definition->getHandler());
    }

    public function testConfigureDisallowsStatusFilter(): void
    {
        $configurator = new SearchConfigurator();
        $this->definition->configure($configurator);

        $this->assertFalse($configurator->isFilterAllowed('status'));
    }

    public function testConfigureAddsSortableCreatedAtField(): void
    {
        $configurator = new SearchConfigurator();
        $this->definition->configure($configurator);

        $this->assertTrue($configurator->isSortAllowed('createdAt'));
        $definition = $configurator->getSortDefinition('createdAt');
        $this->assertNotNull($definition);
    }

    public function testConfigureAddsSortableId(): void
    {
        $configurator = new SearchConfigurator();
        $this->definition->configure($configurator);

        $this->assertTrue($configurator->isSortAllowed('id'));
    }

    public function testConfigureAddsSortableCompletedFieldWithHandler(): void
    {
        $configurator = new SearchConfigurator();
        $this->definition->configure($configurator);

        $this->assertTrue($configurator->isSortAllowed('completed'));
        $definition = $configurator->getSortDefinition('completed');
        $this->assertNotNull($definition);
        $this->assertSame(TaskCompletedSortHandler::class, $definition->getHandler());
    }

    public function testConfigureDisallowsUnknownFilters(): void
    {
        $configurator = new SearchConfigurator();
        $this->definition->configure($configurator);

        $this->assertFalse($configurator->isFilterAllowed('priority'));
        $this->assertFalse($configurator->isFilterAllowed('deadline'));
        $this->assertFalse($configurator->isFilterAllowed('name'));
    }

    public function testConfigureDisallowsUnknownSortFields(): void
    {
        $configurator = new SearchConfigurator();
        $this->definition->configure($configurator);

        $this->assertFalse($configurator->isSortAllowed('priority'));
        $this->assertFalse($configurator->isSortAllowed('updated_at'));
        $this->assertFalse($configurator->isSortAllowed('unknown_field'));
    }

    public function testConfigureMultipleTimes(): void
    {
        $configurator1 = new SearchConfigurator();
        $configurator2 = new SearchConfigurator();

        $this->definition->configure($configurator1);
        $this->definition->configure($configurator2);

        $this->assertTrue($configurator1->isFilterAllowed('completed'));
        $this->assertTrue($configurator2->isFilterAllowed('completed'));
    }
}
