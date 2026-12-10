<?php

namespace App\Tests\Integration\Mcp\Tool;

use App\Entity\Project;
use App\Entity\Task;
use App\Mcp\Tool\TaskTool;
use Doctrine\ORM\EntityManager;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\RequestContext;
use Mcp\Server\Session\SessionInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class TaskCompletionToolTest extends KernelTestCase
{
    private EntityManager $em;
    private TaskTool $taskTool;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->taskTool = self::getContainer()->get(TaskTool::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->em->close();
    }

    public function testCreateWithoutCompletedCreatesOpenTask(): void
    {
        $result = $this->taskTool->create($this->context('create_task', ['name' => 'Open by default']));

        $this->assertFalse($result->isError, $this->text($result));
        $this->assertStringContainsString('completedAt: null', $this->text($result));
    }

    public function testCreateCompletedTaskSetsCompletionTime(): void
    {
        $result = $this->taskTool->create($this->context('create_task', ['name' => 'Done at once', 'completed' => true]));

        $this->assertFalse($result->isError, $this->text($result));
        $this->assertStringNotContainsString('completedAt: null', $this->text($result));
    }

    public function testUpdateCompletesAndReopensTask(): void
    {
        $task = new Task('Toggle me');
        $this->em->persist($task);
        $this->em->flush();

        $result = $this->taskTool->update($this->context('update_task', ['completed' => true]), (string) $task->id);
        $this->assertFalse($result->isError, $this->text($result));
        $this->assertNotNull($this->reload($task)->completedAt);

        $result = $this->taskTool->update($this->context('update_task', ['completed' => false]), (string) $task->id);
        $this->assertFalse($result->isError, $this->text($result));
        $this->assertNull($this->reload($task)->completedAt);
    }

    public function testSearchFiltersByBooleanCompleted(): void
    {
        $project = new Project('Completion', 'CMP');
        $open = new Task('Still open');
        $open->setProject($project, 'CMP-1');
        $done = new Task('Already done');
        $done->setProject($project, 'CMP-2');
        $done->setCompleted(true);
        $this->em->persist($project);
        $this->em->persist($open);
        $this->em->persist($done);
        $this->em->flush();

        $result = $this->taskTool->search($this->context('search_tasks', [
            'filter' => ['projectId' => (string) $project->id, 'completed' => false],
        ]));

        $this->assertFalse($result->isError, $this->text($result));
        $this->assertStringContainsString('Still open', $this->text($result));
        $this->assertStringNotContainsString('Already done', $this->text($result));
    }

    private function reload(Task $task): Task
    {
        $this->em->clear();

        return $this->em->find(Task::class, $task->id) ?? throw new \LogicException('Task is gone.');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function context(string $tool, array $arguments): RequestContext
    {
        return new RequestContext($this->createStub(SessionInterface::class), new CallToolRequest($tool, $arguments));
    }

    private function text(CallToolResult $result): string
    {
        return implode("\n", array_map(
            static fn (mixed $content): string => $content instanceof TextContent ? (string) $content->text : '',
            $result->content,
        ));
    }
}
