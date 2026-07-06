<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Flashcard;
use App\Enum\FlashcardState;
use App\Enum\RefType;
use PHPUnit\Framework\TestCase;

class FlashcardTest extends TestCase
{
    public function testConstructorInitializesDefaults(): void
    {
        $flashcard = new Flashcard('front', 'back');

        $this->assertSame('front', $flashcard->front);
        $this->assertSame('back', $flashcard->back);
        $this->assertFalse($flashcard->approved);
        $this->assertSame(FlashcardState::New, $flashcard->state);
        $this->assertSame(0.0, $flashcard->stability);
        $this->assertSame(0.0, $flashcard->difficulty);
        $this->assertSame(0, $flashcard->reps);
        $this->assertSame(0, $flashcard->lapses);
        $this->assertSame(0, $flashcard->step);
        $this->assertNull($flashcard->lastReview);
        $this->assertNull($flashcard->retrievability);
        $this->assertInstanceOf(\DateTimeImmutable::class, $flashcard->due);
        $this->assertInstanceOf(\DateTimeImmutable::class, $flashcard->createdAt);
    }

    public function testSharesItsIdWithTheRef(): void
    {
        $flashcard = new Flashcard('front', 'back');

        $this->assertTrue($flashcard->id->equals($flashcard->getRef()->id));
        $this->assertSame(RefType::Flashcard, $flashcard->getRef()->type);
        $this->assertSame(RefType::Flashcard, Flashcard::getRefType());
    }
}
