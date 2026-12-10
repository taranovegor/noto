<?php

namespace App\Tests\Integration\Mcp\Tool;

use App\Entity\Note;
use App\Entity\Notebook;
use App\Entity\Task;
use App\Mcp\Tool\NotebookTool;
use App\Mcp\Tool\NoteTool;
use App\Mcp\Tool\TaskTool;
use Doctrine\ORM\EntityManager;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\RequestContext;
use Mcp\Server\Session\SessionInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class TextChangeToolsTest extends KernelTestCase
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

    public function testGetTaskReturnsNoteAndVersion(): void
    {
        $task = $this->task('Current note');

        $result = $this->taskTool->get($this->context('get_task', []), (string) $task->id);

        $this->assertFalse($result->isError);
        $this->assertStringContainsString("note: 'Current note'", $this->text($result));
        $this->assertStringContainsString('version: 1', $this->text($result));
    }

    public function testUpdateRefusesWholeNoteWithoutVersion(): void
    {
        $task = $this->task('Current note');

        $result = $this->taskTool->update($this->context('update_task', ['note' => 'New note']), (string) $task->id);

        $this->assertTrue($result->isError);
        $this->assertStringContainsString('Pass the version you read to replace the whole note.', $this->text($result));
        $this->assertSame('Current note', $this->reload($task)->note);
    }

    public function testUpdateRefusesStaleVersionAndReturnsCurrentTask(): void
    {
        $task = $this->task('Current note');
        $task->note = 'Changed by someone else';
        $this->em->flush();

        $result = $this->taskTool->update($this->context('update_task', ['note' => 'New note']), (string) $task->id, 1);

        $this->assertTrue($result->isError);
        $this->assertStringContainsString('currentVersion: 2', $this->text($result));
        $this->assertStringContainsString("note: 'Changed by someone else'", $this->text($result));
        $this->assertSame('Changed by someone else', $this->reload($task)->note);
    }

    public function testUpdateReplacesWholeNoteWithCurrentVersion(): void
    {
        $task = $this->task('Current note');

        $result = $this->taskTool->update($this->context('update_task', ['note' => 'New note']), (string) $task->id, 1);

        $this->assertFalse($result->isError);
        $saved = $this->reload($task);
        $this->assertSame('New note', $saved->note);
        $this->assertSame(2, $saved->version);
    }

    public function testUpdateChangesShortFieldsWithoutVersion(): void
    {
        $task = $this->task('Current note');

        $result = $this->taskTool->update($this->context('update_task', ['name' => 'Renamed']), (string) $task->id);

        $this->assertFalse($result->isError);
        $this->assertSame('Renamed', $this->reload($task)->name);
    }

    public function testUpdateAppliesEditsWithoutVersion(): void
    {
        $task = $this->task("Context\n\n### Open\n\n- First");
        $edits = [['field' => 'note', 'oldText' => '- First', 'newText' => "- First\n- Second"]];

        $result = $this->taskTool->update(
            $this->context('update_task', ['name' => 'Renamed', 'edits' => $edits]),
            (string) $task->id,
            edits: $edits,
        );

        $this->assertFalse($result->isError);
        $saved = $this->reload($task);
        $this->assertSame("Context\n\n### Open\n\n- First\n- Second", $saved->note);
        $this->assertSame('Renamed', $saved->name);
        $this->assertSame(2, $saved->version);
    }

    public function testUpdateSavesNothingWhenEditDoesNotApply(): void
    {
        $task = $this->task('Current note');
        $edits = [['field' => 'note', 'oldText' => 'Missing', 'newText' => 'New']];

        $result = $this->taskTool->update(
            $this->context('update_task', ['name' => 'Renamed', 'edits' => $edits]),
            (string) $task->id,
            edits: $edits,
        );

        $this->assertTrue($result->isError);
        $this->assertStringContainsString('Edit 1 of note: oldText does not occur in the text.', $this->text($result));
        $this->assertTrue($this->em->isOpen());
        $saved = $this->reload($task);
        $this->assertSame('Text change task', $saved->name);
        $this->assertSame(1, $saved->version);
    }

    public function testUpdateRefusesFieldThatIsReplacedAndEdited(): void
    {
        $task = $this->task('Current note');
        $edits = [['field' => 'note', 'oldText' => 'Current', 'newText' => 'Old']];

        $result = $this->taskTool->update(
            $this->context('update_task', ['note' => 'Whole', 'edits' => $edits]),
            (string) $task->id,
            1,
            $edits,
        );

        $this->assertTrue($result->isError);
        $this->assertStringContainsString('note is both replaced and edited.', $this->text($result));
    }

    public function testNotebookDescriptionEdits(): void
    {
        $notebook = new Notebook('Edits', 'Old description');
        $this->em->persist($notebook);
        $this->em->flush();
        $edits = [['field' => 'description', 'oldText' => 'Old', 'newText' => 'New']];

        /** @var NotebookTool $tool */
        $tool = self::getContainer()->get(NotebookTool::class);
        $result = $tool->update($this->context('update_notebook', ['edits' => $edits]), (string) $notebook->id, edits: $edits);

        $this->assertFalse($result->isError);
        $this->em->clear();
        $this->assertSame('New description', $this->em->find(Notebook::class, $notebook->id)?->description);
    }

    public function testNotebookExtractionInstructionsEdits(): void
    {
        $notebook = new Notebook('Edits', 'Description', 'Extract old facts');
        $this->em->persist($notebook);
        $this->em->flush();
        $edits = [['field' => 'extractionInstructions', 'oldText' => 'old', 'newText' => 'new']];

        /** @var NotebookTool $tool */
        $tool = self::getContainer()->get(NotebookTool::class);
        $result = $tool->update($this->context('update_notebook', ['edits' => $edits]), (string) $notebook->id, edits: $edits);

        $this->assertFalse($result->isError);
        $this->em->clear();
        $this->assertSame('Extract new facts', $this->em->find(Notebook::class, $notebook->id)?->extractionInstructions);
    }

    public function testSearchNotesOmitsContentAndVersion(): void
    {
        $notebook = new Notebook('Search', 'Notebook');
        $this->em->persist($notebook);
        $this->em->persist(new Note($notebook, 'Searchable note', 'Long content'));
        $this->em->flush();

        /** @var NoteTool $tool */
        $tool = self::getContainer()->get(NoteTool::class);
        $result = $tool->search($this->context('search_notes', []), (string) $notebook->id);

        $this->assertFalse($result->isError);
        $this->assertStringContainsString('Searchable note', $this->text($result));
        $this->assertStringNotContainsString('Long content', $this->text($result));
        $this->assertStringNotContainsString('version', $this->text($result));
    }

    private function task(string $note): Task
    {
        $task = new Task('Text change task');
        $task->note = $note;
        $this->em->persist($task);
        $this->em->flush();

        return $task;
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
