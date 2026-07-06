<?php

namespace App\Tests\Unit\Enum;

use App\Enum\FlashcardState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FlashcardStateTest extends TestCase
{
    public function testBackingValues(): void
    {
        $this->assertSame(0, FlashcardState::New->value);
        $this->assertSame(1, FlashcardState::Learning->value);
        $this->assertSame(2, FlashcardState::Review->value);
        $this->assertSame(3, FlashcardState::Relearning->value);
    }

    #[DataProvider('nameProvider')]
    public function testFromNameIsCaseInsensitive(string $name, FlashcardState $expected): void
    {
        $this->assertSame($expected, FlashcardState::fromName($name));
    }

    /**
     * @return iterable<string, array{string, FlashcardState}>
     */
    public static function nameProvider(): iterable
    {
        yield 'new' => ['new', FlashcardState::New];
        yield 'learning' => ['learning', FlashcardState::Learning];
        yield 'review' => ['review', FlashcardState::Review];
        yield 'relearning' => ['Relearning', FlashcardState::Relearning];
    }

    public function testFromNameThrowsForUnknownName(): void
    {
        $this->expectException(\ValueError::class);

        FlashcardState::fromName('suspended');
    }
}
