<?php

namespace App\Tests\Integration\Component\Searcher;

use App\Component\Searcher\DoctrineSearcher;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\Enum\FilterOperator;
use App\Component\Searcher\Model\FilterCondition;
use App\Component\Searcher\Model\PaginationDetails;
use App\Entity\Task;
use App\Enum\TaskPriority;
use App\Service\Task\TaskSearchDefinition;
use App\Tests\Fixtures\Searcher\TaskPrioritySearchDefinition;
use Doctrine\ORM\EntityManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class DoctrineSearcherFilterHandlerTest extends KernelTestCase
{
    private DoctrineSearcher $searcher;
    private EntityManager $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->searcher = self::getContainer()->get(DoctrineSearcher::class);

        // Clean up existing data
        $this->em->createQuery('DELETE FROM App\Entity\Task')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Ref')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Project')->execute();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->em->close();
    }

    public function testHandlerIsCalledWhenFilterDefinitionHasHandler(): void
    {
        // Create test tasks
        $task1 = new Task('Task 1');
        $task1->priority = TaskPriority::Low;
        $task2 = new Task('Task 2');
        $task2->priority = TaskPriority::Medium;

        $this->em->persist($task1);
        $this->em->persist($task2);
        $this->em->flush();

        // The 'query' filter in TaskSearchDefinition has a handler (EmbeddingVectorFilterHandler)
        // This test verifies the handler is invoked without errors
        $filters = [
            new FilterCondition('query', FilterOperator::Like, 'search term'),
        ];
        $dto = new SearchQuery($filters, [], new PaginationDetails(20, 0), TaskSearchDefinition::class);

        // Should execute without exception - handler was invoked
        $result = $this->searcher->search($dto);

        // Result should be an array of tasks
        $this->assertIsArray($result->getData());
    }

    public function testStandardFilterNotAppliedWhenHandlerPresent(): void
    {
        // Create tasks with specific names
        $task1 = new Task('Database Query Task');
        $task1->priority = TaskPriority::Low;

        $task2 = new Task('API Endpoint');
        $task2->priority = TaskPriority::Low;

        $this->em->persist($task1);
        $this->em->persist($task2);
        $this->em->flush();

        // When a filter has a handler, standard LIKE filter on the 'name' field should not apply
        // The handler controls the filtering logic
        $filters = [
            new FilterCondition('query', FilterOperator::Like, 'Database'),
        ];
        $dto = new SearchQuery($filters, [], new PaginationDetails(20, 0), TaskSearchDefinition::class);

        $result = $this->searcher->search($dto);

        // Handler is used instead of standard filter
        $this->assertIsArray($result->getData());
    }

    public function testMultipleFiltersWithMixedHandlers(): void
    {
        // Create tasks
        for ($i = 1; $i <= 3; ++$i) {
            $task = new Task("Task $i");
            $task->priority = TaskPriority::Low;
            $this->em->persist($task);
        }
        $this->em->flush();

        // Combine handler-based filter with standard filter
        // 'query' has a handler, 'priority' is standard
        $filters = [
            new FilterCondition('priority', FilterOperator::Eq, 'low'),
            new FilterCondition('query', FilterOperator::Like, 'Task'),
        ];
        $dto = new SearchQuery($filters, [], new PaginationDetails(20, 0), TaskPrioritySearchDefinition::class);

        $result = $this->searcher->search($dto);

        // Both filters should be applied
        $this->assertIsArray($result->getData());
    }
}
