<?php

namespace App\Tests\Integration\Controller\Api;

use App\Entity\Project;
use App\Entity\Task;
use App\Enum\TaskPriority;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

class TaskControllerTest extends AuthenticatedApiTestCase
{
    // --- Create Tests ---

    public function testCreateTaskWithoutProject(): void
    {
        $client = $this->getAuthenticatedClient();

        $data = [
            'projectId' => null,
            'name' => 'New Task',
            'priority' => 'high',
            'deadline' => null,
            'note' => 'Test note',
        ];

        $client->request('POST', '/api/tasks', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertEquals('New Task', $response['name']);
        $this->assertNull($response['completedAt']);
        $this->assertEquals('high', $response['priority']);
        $this->assertEquals('Test note', $response['note']);
        $this->assertNull($response['projectId']);
        $this->assertNull($response['code']);
    }

    public function testCreateTaskValidationError(): void
    {
        $client = $this->getAuthenticatedClient();

        $data = [
            'projectId' => null,
            'name' => '',  // Invalid: empty name
            'priority' => null,
            'deadline' => null,
            'note' => '',
        ];

        $client->request('POST', '/api/tasks', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertEquals('Validation Failed', $response['title']);
        $this->assertEquals(422, $response['status']);
        $this->assertIsArray($response['violations']);
    }

    public function testCreateTaskWithNonExistentProject(): void
    {
        $client = $this->getAuthenticatedClient();

        $data = [
            'projectId' => Uuid::v7()->toRfc4122(),  // Non-existent project
            'name' => 'Task with invalid project',
            'priority' => 'high',
            'deadline' => null,
            'note' => 'Test',
        ];

        $client->request('POST', '/api/tasks', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertEquals('Validation Failed', $response['title']);
        $this->assertIsArray($response['violations']);
        $violations = array_filter($response['violations'], fn ($v) => false !== strpos($v['propertyPath'], 'projectId'));
        $this->assertNotEmpty($violations, 'Expected EntityExists violation for projectId field');
    }

    // --- Get Tests ---

    public function testGetTaskReturnsTaskData(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        // Create a test task
        $task = new Task('Get Test Task');
        $task->setCompleted(true);
        $task->priority = TaskPriority::Medium;
        $em->persist($task);
        $em->flush();

        $client->request('GET', '/api/tasks/'.$task->id->toRfc4122());

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertEquals($task->id->toRfc4122(), $response['id']);
        $this->assertEquals('Get Test Task', $response['name']);
        $this->assertNotNull($response['completedAt']);
        $this->assertEquals('medium', $response['priority']);
    }

    public function testGetTaskNotFound(): void
    {
        $client = $this->getAuthenticatedClient();
        $nonExistentId = Uuid::v7()->toRfc4122();

        $client->request('GET', '/api/tasks/'.$nonExistentId);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testGetTaskInvalidUuid(): void
    {
        $client = $this->getAuthenticatedClient();

        $client->request('GET', '/api/tasks/invalid-uuid');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // --- Update Tests ---

    public function testUpdateTaskPartially(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Update Test Task');
        $task->priority = TaskPriority::Low;
        $em->persist($task);
        $em->flush();

        $project = new Project('Test Project', 'TST');
        $em->persist($project);
        $em->flush();

        $data = [
            'projectId' => $project->id->toRfc4122(),
            'name' => 'Updated Name',
            'priority' => 'high',
            'deadline' => null,
            'note' => null,
        ];

        $client->request('PATCH', '/api/tasks/'.$task->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertEquals('Updated Name', $response['name']);
        $this->assertEquals('high', $response['priority']);
        $this->assertNull($response['completedAt']);  // Should remain unchanged
    }

    public function testCreateCompletedTaskSetsCompletionTime(): void
    {
        $client = $this->getAuthenticatedClient();

        $client->request('POST', '/api/tasks', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'projectId' => null,
            'name' => 'Already done',
            'completed' => true,
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertNotNull($response['completedAt']);
    }

    public function testUpdateTaskCompletesAndReopens(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Toggle Task');
        $em->persist($task);
        $em->flush();

        $url = '/api/tasks/'.$task->id->toRfc4122();

        $client->request('PATCH', $url, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['completed' => true]));
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);
        $this->assertNotNull($response['completedAt']);

        $client->request('PATCH', $url, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['completed' => false]));
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);
        $this->assertNull($response['completedAt']);
    }

    public function testUpdateTaskIgnoresCompletedAtFromClient(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Open Task');
        $em->persist($task);
        $em->flush();

        $client->request('PATCH', '/api/tasks/'.$task->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'completedAt' => '2020-01-01T00:00:00+00:00',
        ]));

        $em->clear();
        $this->assertNull($em->find(Task::class, $task->id)->completedAt);
    }

    public function testUpdateNonExistentTask(): void
    {
        $client = $this->getAuthenticatedClient();
        $nonExistentId = Uuid::v7()->toRfc4122();

        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $project = new Project('Default Project', 'DEF');
        $em->persist($project);
        $em->flush();

        $data = [
            'projectId' => $project->id->toRfc4122(),
            'name' => 'Should not create',
            'priority' => null,
            'deadline' => null,
            'note' => null,
        ];

        $client->request('PATCH', '/api/tasks/'.$nonExistentId, [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testUpdateTaskWithNonExistentProject(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Update Test Task');
        $em->persist($task);
        $em->flush();

        $data = [
            'projectId' => Uuid::v7()->toRfc4122(),  // Non-existent project
            'name' => null,
            'priority' => null,
            'deadline' => null,
            'note' => null,
        ];

        $client->request('PATCH', '/api/tasks/'.$task->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertEquals('Validation Failed', $response['title']);
        $this->assertIsArray($response['violations']);
        $violations = array_filter($response['violations'], fn ($v) => false !== strpos($v['propertyPath'], 'projectId'));
        $this->assertNotEmpty($violations, 'Expected EntityExists violation for projectId field');
    }

    // --- List Tests ---

    public function testListTasksWithoutFilters(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task1 = new Task('Task 1');
        $task2 = new Task('Task 2');
        $em->persist($task1);
        $em->persist($task2);
        $em->flush();

        $client->request('GET', '/api/tasks');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('pagination', $response);
        $this->assertCount(2, $response['data']);
    }

    public function testListTasksWithCompletedFilter(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task1 = new Task('Open Task');
        $task2 = new Task('Completed Task');
        $task2->setCompleted(true);
        $task3 = new Task('Open Task 2');

        $em->persist($task1);
        $em->persist($task2);
        $em->persist($task3);
        $em->flush();

        $client->request('GET', '/api/tasks?filter[completed]=false&sort=id');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertCount(2, $response['data']);
        $this->assertEquals('Open Task', $response['data'][0]['name']);

        $client->request('GET', '/api/tasks?filter[completed]=true');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertCount(1, $response['data']);
        $this->assertEquals('Completed Task', $response['data'][0]['name']);
    }

    public function testListTasksRejectsNonBooleanCompletedFilter(): void
    {
        $client = $this->getAuthenticatedClient();

        $client->request('GET', '/api/tasks?filter[completed]=maybe');

        $this->assertTrue($client->getResponse()->isClientError());
    }

    public function testListTasksIgnoresRemovedStatusFilter(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Task');
        $task->setCompleted(true);
        $em->persist($task);
        $em->flush();

        $client->request('GET', '/api/tasks?filter[status]=backlog');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertCount(1, $response['data']);
    }

    public function testListTasksWithSorting(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task1 = new Task('First');
        $task2 = new Task('Second');
        $task3 = new Task('Third');

        $em->persist($task1);
        $em->persist($task2);
        $em->persist($task3);
        $em->flush();

        // Get in reverse creation order
        $client->request('GET', '/api/tasks?sort=-id');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertEquals('Third', $response['data'][0]['name']);
        $this->assertEquals('Second', $response['data'][1]['name']);
        $this->assertEquals('First', $response['data'][2]['name']);
    }

    public function testListTasksWithPagination(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        // Create 30 tasks
        for ($i = 1; $i <= 30; ++$i) {
            $task = new Task("Task $i");
            $em->persist($task);
        }
        $em->flush();

        $client->request('GET', '/api/tasks?limit=10&offset=0');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertCount(10, $response['data']);
        $this->assertEquals(30, $response['pagination']['total']);
        $this->assertEquals(10, $response['pagination']['limit']);
        $this->assertEquals(0, $response['pagination']['offset']);
    }

    public function testListTasksWithPaginationOffset(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        for ($i = 1; $i <= 30; ++$i) {
            $task = new Task("Task $i");
            $em->persist($task);
        }
        $em->flush();

        $client->request('GET', '/api/tasks?limit=10&offset=20');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertCount(10, $response['data']);
        $this->assertEquals(20, $response['pagination']['offset']);
    }

    public function testListTasksWithoutPagination(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        for ($i = 1; $i <= 30; ++$i) {
            $task = new Task("Task $i");
            $em->persist($task);
        }
        $em->flush();

        $client->request('GET', '/api/tasks');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertCount(20, $response['data']);
        $this->assertEquals(30, $response['pagination']['total']);
    }

    public function testListTasksWithFilterAndSorting(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task1 = new Task('Task A');
        $task2 = new Task('Task B');
        $task2->setCompleted(true);
        $task3 = new Task('Task C');

        $em->persist($task1);
        $em->persist($task2);
        $em->persist($task3);
        $em->flush();

        $client->request('GET', '/api/tasks?filter[completed]=false&sort=-id');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertCount(2, $response['data']);
        $this->assertEquals('Task C', $response['data'][0]['name']);
        $this->assertEquals('Task A', $response['data'][1]['name']);
    }

    public function testListTasksResponseStructure(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Test Task');
        $task->priority = TaskPriority::High;
        $em->persist($task);
        $em->flush();

        $client->request('GET', '/api/tasks');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        $this->assertIsArray($response['data']);
        $this->assertIsArray($response['pagination']);
        $this->assertArrayHasKey('id', $response['data'][0]);
        $this->assertArrayHasKey('name', $response['data'][0]);
        $this->assertArrayHasKey('completedAt', $response['data'][0]);
        $this->assertArrayNotHasKey('status', $response['data'][0]);
        $this->assertArrayHasKey('total', $response['pagination']);
        $this->assertArrayHasKey('limit', $response['pagination']);
        $this->assertArrayHasKey('offset', $response['pagination']);
    }

    public function testListTasksIgnoresUnknownFilters(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task1 = new Task('Task 1');
        $task2 = new Task('Task 2');
        $em->persist($task1);
        $em->persist($task2);
        $em->flush();

        // Try to filter by unknown field (should be ignored) with a valid completed filter
        $client->request('GET', '/api/tasks?filter[unknown_field]=value&filter[completed]=false');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        // Unknown filter is ignored, completed filter keeps both open tasks
        $this->assertCount(2, $response['data']);
    }

    public function testListTasksWithEmptyFilterValue(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Test');
        $em->persist($task);
        $em->flush();

        $client->request('GET', '/api/tasks?filter[completed]=');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);

        // Empty filter should be ignored
        $this->assertCount(1, $response['data']);
    }

    // --- If-Match ---

    public function testUpdateTaskNoteRequiresIfMatch(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Task');
        $task->note = 'Old note';
        $em->persist($task);
        $em->flush();

        $client->request('PATCH', '/api/tasks/'.$task->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['note' => 'New note']));

        $this->assertResponseStatusCodeSame(Response::HTTP_PRECONDITION_REQUIRED);
        $em->clear();
        $this->assertSame('Old note', $em->find(Task::class, $task->id)->note);
    }

    public function testUpdateTaskWithStaleIfMatchKeepsTheTask(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Old name');
        $em->persist($task);
        $em->flush();
        $staleVersion = $task->getVersion();

        $task->name = 'Name from MCP';
        $em->flush();

        // A short field alone needs no version, but a stale one is still refused.
        $client->request('PATCH', '/api/tasks/'.$task->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_IF_MATCH' => '"'.$staleVersion.'"'], json_encode(['name' => 'My name', 'priority' => 'high']));

        $this->assertResponseStatusCodeSame(Response::HTTP_PRECONDITION_FAILED);
        $response = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame('Name from MCP', $response['name']);
        $this->assertSame($staleVersion + 1, $response['version']);

        $em->clear();
        $stored = $em->find(Task::class, $task->id);
        $this->assertSame('Name from MCP', $stored->name);
        $this->assertNull($stored->priority);
    }

    public function testUpdateTaskWithCurrentIfMatchSavesNote(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Task');
        $em->persist($task);
        $em->flush();
        $version = $task->getVersion();

        $client->request('PATCH', '/api/tasks/'.$task->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_IF_MATCH' => '"'.$version.'"'], json_encode(['note' => 'New note']));

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame('New note', $response['note']);
        $this->assertSame($version + 1, $response['version']);
    }

    public function testUpdateTaskRejectsWeakIfMatch(): void
    {
        $client = $this->getAuthenticatedClient();
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $task = new Task('Task');
        $em->persist($task);
        $em->flush();

        $client->request('PATCH', '/api/tasks/'.$task->id->toRfc4122(), [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_IF_MATCH' => 'W/"'.$task->getVersion().'"'], json_encode(['name' => 'New name']));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }
}
