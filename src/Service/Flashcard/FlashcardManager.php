<?php

namespace App\Service\Flashcard;

use App\Dto\Flashcard\CreateFlashcardDto;
use App\Dto\Flashcard\ReviewFlashcardDto;
use App\Dto\Flashcard\UpdateFlashcardDto;
use App\Entity\Flashcard;
use App\Entity\FlashcardReviewLog;
use App\Entity\Ref;
use App\Enum\FlashcardState;
use App\Enum\LinkKind;
use App\Exception\FlashcardNotApprovedException;
use App\Repository\FlashcardRepository;
use App\Repository\FlashcardReviewLogRepository;
use App\Service\Flusher;
use App\Service\Link\LinkerInterface;
use Scottlaurent\FSRS\Card;
use Scottlaurent\FSRS\Manager;

final readonly class FlashcardManager
{
    public function __construct(
        private FlashcardRepository $flashcardRepository,
        private FlashcardReviewLogRepository $reviewLogRepository,
        private Flusher $flusher,
        private Manager $fsrsManager,
        private LinkerInterface $linker,
    ) {
    }

    public function create(CreateFlashcardDto $dto): Flashcard
    {
        $flashcard = new Flashcard($dto->front, $dto->back);
        $flashcard->approved = true;

        $this->flashcardRepository->add($flashcard);
        $this->flusher->flush();

        return $flashcard;
    }

    public function createFromGeneration(string $front, string $back, Ref $sourceRef): Flashcard
    {
        $flashcard = new Flashcard($front, $back);
        $flashcard->approved = false;

        $this->flashcardRepository->add($flashcard);
        $this->linker->link($sourceRef, $flashcard->getRef(), LinkKind::Ownership);

        return $flashcard;
    }

    public function update(Flashcard $flashcard, UpdateFlashcardDto $dto): void
    {
        if (null !== $dto->front) {
            $flashcard->front = $dto->front;
        }

        if (null !== $dto->back) {
            $flashcard->back = $dto->back;
        }

        if (true === $dto->approved) {
            $this->approve($flashcard);

            return;
        }

        $this->flusher->flush();
    }

    public function approve(Flashcard $flashcard): void
    {
        $flashcard->approved = true;
        $flashcard->due = new \DateTimeImmutable();

        $ownershipLinks = [];
        foreach ($flashcard->getRef()->linksAsTarget as $link) {
            if (LinkKind::Ownership === $link->kind) {
                $ownershipLinks[] = $link;
            }
        }

        foreach ($ownershipLinks as $link) {
            $this->linker->unlink($link->source, $flashcard->getRef(), LinkKind::Ownership);
            $this->linker->link($link->source, $flashcard->getRef(), LinkKind::Derivation);
        }

        $this->flusher->flush();
    }

    public function reject(Flashcard $flashcard): void
    {
        $this->delete($flashcard);
    }

    public function delete(Flashcard $flashcard): void
    {
        $this->flashcardRepository->remove($flashcard);
        $this->flusher->flush();
    }

    public function review(Flashcard $flashcard, ReviewFlashcardDto $dto): void
    {
        if (!$flashcard->approved) {
            throw new FlashcardNotApprovedException($flashcard);
        }

        $card = $this->toFsrsCard($flashcard);
        $result = $this->fsrsManager->reviewCard($card, $dto->rating->value);

        // The *Before fields are read before rescheduling; elapsedDays is the actual
        // interval FSRS just computed for this review (the persisted value is stale).
        $log = new FlashcardReviewLog(
            $flashcard,
            $dto->rating,
            $flashcard->state,
            $flashcard->stability,
            $flashcard->difficulty,
            $result['card']->elapsedDays,
            $flashcard->scheduledDays,
            new \DateTimeImmutable(),
        );

        $this->applyFsrsCard($flashcard, $result['card']);

        $this->reviewLogRepository->add($log);
        $this->flusher->flush();
    }

    private function toFsrsCard(Flashcard $flashcard): Card
    {
        return new Card(
            due: \DateTime::createFromImmutable($flashcard->due),
            stability: $flashcard->stability,
            difficulty: $flashcard->difficulty,
            elapsedDays: $flashcard->elapsedDays,
            scheduledDays: $flashcard->scheduledDays,
            reps: $flashcard->reps,
            lapses: $flashcard->lapses,
            state: $flashcard->state->value,
            step: $flashcard->step,
            lastReview: $flashcard->lastReview ? \DateTime::createFromImmutable($flashcard->lastReview) : null,
            cardId: (string) $flashcard->id,
        );
    }

    private function applyFsrsCard(Flashcard $flashcard, Card $card): void
    {
        $flashcard->due = \DateTimeImmutable::createFromMutable($card->due);
        $flashcard->stability = $card->stability;
        $flashcard->difficulty = $card->difficulty;
        $flashcard->elapsedDays = $card->elapsedDays;
        $flashcard->scheduledDays = $card->scheduledDays;
        $flashcard->reps = $card->reps;
        $flashcard->lapses = $card->lapses;
        $flashcard->state = FlashcardState::from($card->state);
        $flashcard->step = $card->step;
        $flashcard->lastReview = $card->lastReview ? \DateTimeImmutable::createFromMutable($card->lastReview) : null;
        $flashcard->retrievability = $card->retrievability;
    }
}
