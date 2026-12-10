<?php

namespace App\Tests\Unit\Component\TextEdit;

use App\Component\TextEdit\Exception\TextEditException;
use App\Component\TextEdit\FragmentReplacer;
use PHPUnit\Framework\TestCase;

class FragmentReplacerTest extends TestCase
{
    private FragmentReplacer $replacer;

    protected function setUp(): void
    {
        $this->replacer = new FragmentReplacer();
    }

    public function testReplacesUniqueFragment(): void
    {
        $text = $this->replacer->replace("Intro\n\n### Open\n\n- First", [['- First', "- First\n- Second"]], 'note');

        $this->assertSame("Intro\n\n### Open\n\n- First\n- Second", $text);
    }

    public function testAppliesReplacementsInOrder(): void
    {
        $text = $this->replacer->replace('alpha beta', [['alpha', 'gamma'], ['gamma beta', 'delta']], 'note');

        $this->assertSame('delta', $text);
    }

    public function testEmptyNewTextDeletesFragment(): void
    {
        $this->assertSame('keep', $this->replacer->replace('keep drop', [[' drop', '']], 'note'));
    }

    public function testThrowsWhenFragmentIsMissing(): void
    {
        $this->expectException(TextEditException::class);
        $this->expectExceptionMessage('Edit 2 of note: oldText does not occur in the text.');

        $this->replacer->replace('alpha', [['alpha', 'beta'], ['alpha', 'gamma']], 'note');
    }

    public function testThrowsWhenFragmentIsNotUnique(): void
    {
        $this->expectException(TextEditException::class);
        $this->expectExceptionMessage('Edit 1 of note: oldText occurs 2 times.');

        $this->replacer->replace("- item\n- item", [['- item', '- other']], 'note');
    }

    public function testThrowsWhenOldTextIsEmpty(): void
    {
        $this->expectException(TextEditException::class);
        $this->expectExceptionMessage('Edit 1 of note: oldText is empty.');

        $this->replacer->replace('text', [['', 'other']], 'note');
    }
}
