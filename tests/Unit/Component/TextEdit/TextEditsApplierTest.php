<?php

namespace App\Tests\Unit\Component\TextEdit;

use App\Component\TextEdit\Attribute\EditableText;
use App\Component\TextEdit\Dto\FieldEdit;
use App\Component\TextEdit\Exception\TextEditException;
use App\Component\TextEdit\FragmentReplacer;
use App\Component\TextEdit\TextEditsApplier;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyAccess\PropertyAccess;

final readonly class TextEditsApplierTestChanges
{
    public function __construct(
        public ?string $title = null,
        #[EditableText]
        public ?string $body = null,
        #[EditableText]
        public ?string $summary = null,
    ) {
    }
}

class TextEditsApplierTest extends TestCase
{
    private TextEditsApplier $applier;
    private object $target;

    protected function setUp(): void
    {
        $this->applier = new TextEditsApplier(new FragmentReplacer(), PropertyAccess::createPropertyAccessor());
        $this->target = new class {
            public string $title = 'Title';
            public string $body = "Body\n- one";
            public ?string $summary = null;
        };
    }

    public function testListsEditableFields(): void
    {
        $this->assertSame(['body', 'summary'], $this->applier->editableFields(TextEditsApplierTestChanges::class));
    }

    public function testReturnsSameChangesWithoutEdits(): void
    {
        $changes = new TextEditsApplierTestChanges(title: 'New');

        $this->assertSame($changes, $this->applier->apply($this->target, $changes, []));
    }

    public function testBuildsWholeValueFromCurrentText(): void
    {
        $changes = $this->applier->apply($this->target, new TextEditsApplierTestChanges(title: 'New'), [
            new FieldEdit('body', '- one', "- one\n- two"),
        ]);

        $this->assertSame('New', $changes->title);
        $this->assertSame("Body\n- one\n- two", $changes->body);
        $this->assertNull($changes->summary);
    }

    public function testRejectsFieldWithoutAttribute(): void
    {
        $this->expectException(TextEditException::class);
        $this->expectExceptionMessage('title cannot be changed by edits. Editable fields: body, summary.');

        $this->applier->apply($this->target, new TextEditsApplierTestChanges(), [new FieldEdit('title', 'Title', 'Other')]);
    }

    public function testRejectsFieldThatIsAlsoReplaced(): void
    {
        $this->expectException(TextEditException::class);
        $this->expectExceptionMessage('body is both replaced and edited.');

        $this->applier->apply($this->target, new TextEditsApplierTestChanges(body: 'Whole'), [new FieldEdit('body', 'Body', 'Other')]);
    }

    public function testRejectsEmptyResult(): void
    {
        $this->expectException(TextEditException::class);
        $this->expectExceptionMessage('The edits leave body empty.');

        $this->applier->apply($this->target, new TextEditsApplierTestChanges(), [new FieldEdit('body', "Body\n- one", '')]);
    }

    public function testTreatsNullTextAsEmpty(): void
    {
        $this->expectException(TextEditException::class);
        $this->expectExceptionMessage('Edit 1 of summary: oldText does not occur in the text.');

        $this->applier->apply($this->target, new TextEditsApplierTestChanges(), [new FieldEdit('summary', 'x', 'y')]);
    }
}
