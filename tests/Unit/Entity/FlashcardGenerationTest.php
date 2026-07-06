<?php

namespace App\Tests\Unit\Entity;

use App\Entity\FlashcardGeneration;
use App\Entity\Ref;
use App\Enum\FlashcardGenerationStatus;
use App\Enum\RefType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FlashcardGenerationTest extends TestCase
{
    public function testConstructorInitializesDefaults(): void
    {
        $source = new Ref(RefType::Note);
        $generation = new FlashcardGeneration($source, 'focus on formulas');

        $this->assertSame($source, $generation->source);
        $this->assertSame(FlashcardGenerationStatus::Pending, $generation->status);
        $this->assertSame('focus on formulas', $generation->instructions);
        $this->assertSame(0, $generation->generatedCount);
        $this->assertNull($generation->startedAt);
        $this->assertNull($generation->finishedAt);
        $this->assertNull($generation->errorMessage);
        $this->assertInstanceOf(\DateTimeImmutable::class, $generation->createdAt);
        $this->assertInstanceOf(\DateTimeImmutable::class, $generation->updatedAt);
    }

    #[DataProvider('statusProvider')]
    public function testIsActiveOnlyForPendingAndProcessing(
        FlashcardGenerationStatus $status,
        bool $expected,
    ): void {
        $generation = new FlashcardGeneration(new Ref(RefType::Note));
        $generation->status = $status;

        $this->assertSame($expected, $generation->isActive());
    }

    /**
     * @return iterable<string, array{FlashcardGenerationStatus, bool}>
     */
    public static function statusProvider(): iterable
    {
        yield 'pending' => [FlashcardGenerationStatus::Pending, true];
        yield 'processing' => [FlashcardGenerationStatus::Processing, true];
        yield 'done' => [FlashcardGenerationStatus::Done, false];
        yield 'failed' => [FlashcardGenerationStatus::Failed, false];
    }
}
