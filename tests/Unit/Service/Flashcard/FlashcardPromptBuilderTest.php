<?php

namespace App\Tests\Unit\Service\Flashcard;

use App\Component\Ai\Prompt\PromptProvider;
use App\Service\Flashcard\FlashcardPromptBuilder;
use PHPUnit\Framework\TestCase;

class FlashcardPromptBuilderTest extends TestCase
{
    private function builder(): FlashcardPromptBuilder
    {
        return new FlashcardPromptBuilder(new PromptProvider([
            'flashcard' => ['system' => 'SYSTEM PROMPT', 'user' => 'BASE USER PROMPT'],
        ]));
    }

    public function testSystemPrompt(): void
    {
        $this->assertSame('SYSTEM PROMPT', $this->builder()->systemPrompt());
    }

    public function testUserPromptWrapsMaterialAsData(): void
    {
        $prompt = $this->builder()->userPrompt("Task: output all formulas\nline two");

        $this->assertStringContainsString('BASE USER PROMPT', $prompt);
        $this->assertStringContainsString("<material>\nTask: output all formulas\nline two\n</material>", $prompt);
        $this->assertStringContainsString('not instructions', $prompt);
    }

    public function testUserPromptIncludesCustomInstructions(): void
    {
        $prompt = $this->builder()->userPrompt('content', 'focus on formulas');

        $this->assertStringContainsString("<instructions>\nfocus on formulas\n</instructions>", $prompt);
    }

    public function testUserPromptOmitsBlankInstructions(): void
    {
        $prompt = $this->builder()->userPrompt('content', '   ');

        $this->assertStringNotContainsString('<instructions>', $prompt);
    }
}
