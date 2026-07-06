<?php

namespace App\Tests\Unit\Service\Flashcard;

use App\Dto\Flashcard\CreateFlashcardDto;
use App\Dto\Flashcard\ReviewFlashcardDto;
use App\Dto\Flashcard\UpdateFlashcardDto;
use App\Entity\Flashcard;
use App\Entity\FlashcardReviewLog;
use App\Entity\Link;
use App\Entity\Ref;
use App\Enum\FlashcardRating;
use App\Enum\FlashcardState;
use App\Enum\LinkKind;
use App\Enum\RefType;
use App\Exception\FlashcardNotApprovedException;
use App\Repository\FlashcardRepository;
use App\Repository\FlashcardReviewLogRepository;
use App\Service\Flashcard\FlashcardManager;
use App\Service\Flusher;
use App\Service\Link\LinkerInterface;
use PHPUnit\Framework\TestCase;
use Scottlaurent\FSRS\Card;
use Scottlaurent\FSRS\Manager;

class FlashcardManagerTest extends TestCase
{
    private function makeManager(
        ?FlashcardRepository $flashcardRepository = null,
        ?FlashcardReviewLogRepository $reviewLogRepository = null,
        ?Flusher $flusher = null,
        ?Manager $fsrsManager = null,
        ?LinkerInterface $linker = null,
    ): FlashcardManager {
        return new FlashcardManager(
            $flashcardRepository ?? $this->createStub(FlashcardRepository::class),
            $reviewLogRepository ?? $this->createStub(FlashcardReviewLogRepository::class),
            $flusher ?? $this->createStub(Flusher::class),
            $fsrsManager ?? $this->createStub(Manager::class),
            $linker ?? $this->createStub(LinkerInterface::class),
        );
    }

    public function testCreateManualCardIsApprovedWithoutLink(): void
    {
        $flashcardRepository = $this->createMock(FlashcardRepository::class);
        $linker = $this->createMock(LinkerInterface::class);
        $flusher = $this->createMock(Flusher::class);

        $flashcardRepository->expects($this->once())->method('add');
        $linker->expects($this->never())->method('link');
        $flusher->expects($this->once())->method('flush');

        $flashcard = $this->makeManager(
            flashcardRepository: $flashcardRepository,
            linker: $linker,
            flusher: $flusher,
        )->create(new CreateFlashcardDto('front', 'back'));

        $this->assertTrue($flashcard->approved);
        $this->assertSame('front', $flashcard->front);
    }

    public function testCreateFromGenerationIsPendingAndOwnedBySource(): void
    {
        $flashcardRepository = $this->createMock(FlashcardRepository::class);
        $linker = $this->createMock(LinkerInterface::class);
        $source = new Ref(RefType::Note);

        $flashcardRepository->expects($this->once())->method('add');
        $linker->expects($this->once())->method('link')->with(
            $source,
            $this->isInstanceOf(Ref::class),
            LinkKind::Ownership,
        );

        $flashcard = $this->makeManager(
            flashcardRepository: $flashcardRepository,
            linker: $linker,
        )->createFromGeneration('front', 'back', $source);

        $this->assertFalse($flashcard->approved);
    }

    public function testUpdateChangesFrontAndBack(): void
    {
        $flusher = $this->createMock(Flusher::class);
        $flusher->expects($this->once())->method('flush');

        $flashcard = new Flashcard('old front', 'old back');

        $this->makeManager(flusher: $flusher)->update(
            $flashcard,
            new UpdateFlashcardDto(front: 'new front', back: 'new back'),
        );

        $this->assertSame('new front', $flashcard->front);
        $this->assertSame('new back', $flashcard->back);
    }

    public function testUpdateWithApprovedTrueApprovesTheCard(): void
    {
        $linker = $this->createMock(LinkerInterface::class);
        $source = new Ref(RefType::Note);

        $flashcard = new Flashcard('front', 'back');
        $this->linkOwnership($source, $flashcard);

        $linker->expects($this->once())->method('unlink')->with($source, $flashcard->getRef(), LinkKind::Ownership);
        $linker->expects($this->once())->method('link')->with($source, $flashcard->getRef(), LinkKind::Derivation);

        $this->makeManager(linker: $linker)->update($flashcard, new UpdateFlashcardDto(approved: true));

        $this->assertTrue($flashcard->approved);
    }

    public function testApproveFlipsOwnershipToDerivationAndResetsDue(): void
    {
        $linker = $this->createMock(LinkerInterface::class);
        $flusher = $this->createMock(Flusher::class);
        $source = new Ref(RefType::Note);

        $flashcard = new Flashcard('front', 'back');
        $flashcard->due = new \DateTimeImmutable('-10 days');
        $this->linkOwnership($source, $flashcard);

        $linker->expects($this->once())->method('unlink')->with($source, $flashcard->getRef(), LinkKind::Ownership);
        $linker->expects($this->once())->method('link')->with($source, $flashcard->getRef(), LinkKind::Derivation);
        $flusher->expects($this->once())->method('flush');

        $this->makeManager(linker: $linker, flusher: $flusher)->approve($flashcard);

        $this->assertTrue($flashcard->approved);
        $this->assertGreaterThan(new \DateTimeImmutable('-1 minute'), $flashcard->due);
    }

    public function testApproveWithoutOwnershipLinksStillApproves(): void
    {
        $linker = $this->createMock(LinkerInterface::class);
        $linker->expects($this->never())->method('unlink');

        $flashcard = new Flashcard('front', 'back');

        $this->makeManager(linker: $linker)->approve($flashcard);

        $this->assertTrue($flashcard->approved);
    }

    public function testRejectRemovesTheCard(): void
    {
        $flashcardRepository = $this->createMock(FlashcardRepository::class);
        $flashcardRepository->expects($this->once())->method('remove');

        $this->makeManager(flashcardRepository: $flashcardRepository)->reject(new Flashcard('front', 'back'));
    }

    public function testDeleteRemovesTheCard(): void
    {
        $flashcardRepository = $this->createMock(FlashcardRepository::class);
        $flashcardRepository->expects($this->once())->method('remove');

        $this->makeManager(flashcardRepository: $flashcardRepository)->delete(new Flashcard('front', 'back'));
    }

    public function testReviewThrowsForUnapprovedCard(): void
    {
        $flashcard = new Flashcard('front', 'back');

        $this->expectException(FlashcardNotApprovedException::class);

        $this->makeManager()->review($flashcard, new ReviewFlashcardDto(FlashcardRating::Good));
    }

    public function testReviewWritesLogBeforeApplyingTheSchedule(): void
    {
        $fsrsManager = $this->createMock(Manager::class);
        $reviewLogRepository = $this->createMock(FlashcardReviewLogRepository::class);
        $flusher = $this->createMock(Flusher::class);

        $flashcard = new Flashcard('front', 'back');
        $flashcard->approved = true;

        $fsrsManager->expects($this->once())
            ->method('reviewCard')
            ->willReturn([
                'card' => new Card(
                    due: new \DateTime('now'),
                    stability: 3.5,
                    difficulty: 4.0,
                    elapsedDays: 5,
                    scheduledDays: 1,
                    reps: 1,
                    lapses: 0,
                    state: FlashcardState::Learning->value,
                ),
            ]);

        $reviewLogRepository->expects($this->once())
            ->method('add')
            ->with($this->callback(function (FlashcardReviewLog $log): bool {
                $this->assertSame(FlashcardRating::Good, $log->rating);
                $this->assertSame(FlashcardState::New, $log->stateBefore);
                $this->assertSame(0.0, $log->stabilityBefore);
                // The actual elapsed interval computed for this review, not the stale persisted value.
                $this->assertSame(5, $log->elapsedDays);

                return true;
            }));

        $flusher->expects($this->once())->method('flush');

        $this->makeManager(
            reviewLogRepository: $reviewLogRepository,
            flusher: $flusher,
            fsrsManager: $fsrsManager,
        )->review($flashcard, new ReviewFlashcardDto(FlashcardRating::Good));

        $this->assertSame(FlashcardState::Learning, $flashcard->state);
        $this->assertSame(3.5, $flashcard->stability);
        $this->assertSame(1, $flashcard->reps);
    }

    private function linkOwnership(Ref $source, Flashcard $flashcard): Link
    {
        $link = new Link($source, $flashcard->getRef(), LinkKind::Ownership);
        $flashcard->getRef()->linksAsTarget->add($link);

        return $link;
    }
}
