<?php

namespace App\Service\Flashcard;

use App\Component\Searcher\Dto\SearchCriteriaDecorator;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\Enum\FilterOperator;
use App\Component\Searcher\Enum\SortDirection;
use App\Component\Searcher\Model\FilterCondition;
use App\Component\Searcher\Model\PaginationDetails;
use App\Component\Searcher\Model\SortInstruction;
use App\Component\Searcher\SearcherInterface;
use App\Entity\Flashcard;
use App\Enum\FlashcardState;
use App\Repository\FlashcardReviewLogRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the study queue: learning/relearning due now, then review due by the
 * end of the study day, then new cards — all capped by a daily study limit
 * (cards already reviewed today count against it).
 */
final readonly class ReviewQueueBuilder
{
    /** @param SearcherInterface<Flashcard> $searcher */
    public function __construct(
        private SearcherInterface $searcher,
        private FlashcardReviewLogRepository $reviewLogRepository,
        #[Autowire('%app.flashcard.daily_limit%')]
        private int $dailyLimit,
        #[Autowire('%app.flashcard.day_cutoff_hour%')]
        private int $dayCutoffHour,
    ) {
    }

    /**
     * @return Flashcard[]
     */
    public function build(SearchQuery $base): array
    {
        $now = new \DateTimeImmutable();
        $dayStart = $this->studyDayStart($now);
        $dayEnd = $dayStart->modify('+1 day');

        $remaining = $this->dailyRemaining($dayStart);
        if ($remaining <= 0) {
            return [];
        }

        $queue = $this->slice(
            $base,
            [FlashcardState::Learning, FlashcardState::Relearning],
            $now,
            $remaining,
        );

        $remaining -= count($queue);

        if ($remaining > 0) {
            $review = $this->slice($base, [FlashcardState::Review], $dayEnd, $remaining);
            $queue = array_merge($queue, $review);
            $remaining -= count($review);
        }

        if ($remaining > 0) {
            $queue = array_merge($queue, $this->slice($base, [FlashcardState::New], $dayEnd, $remaining));
        }

        return $queue;
    }

    /**
     * @param FlashcardState[] $states
     *
     * @return Flashcard[]
     */
    private function slice(
        SearchQuery $base,
        array $states,
        \DateTimeImmutable $until,
        int $limit,
    ): array {
        $query = SearchCriteriaDecorator::wrap($base)
            ->withFilter(new FilterCondition('approved', FilterOperator::Eq, true))
            ->withFilter(new FilterCondition('state', FilterOperator::In, $states))
            ->withFilter(new FilterCondition('due', FilterOperator::Lte, $until))
            ->withSorting(new SortInstruction('due', SortDirection::ASC))
            ->withPagination(new PaginationDetails($limit));

        return $this->searcher->search($query)->getData();
    }

    /** A study day rolls over at the cutoff hour, so 2 AM still counts as yesterday. */
    private function studyDayStart(\DateTimeImmutable $now): \DateTimeImmutable
    {
        $start = $now->setTime($this->dayCutoffHour, 0);

        return $now < $start ? $start->modify('-1 day') : $start;
    }

    private function dailyRemaining(\DateTimeImmutable $dayStart): int
    {
        return max(0, $this->dailyLimit - $this->reviewLogRepository->countReviewedSince($dayStart));
    }
}
