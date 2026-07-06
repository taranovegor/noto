<?php

namespace App\Tests\Unit\Service\Flashcard;

use App\Component\Searcher\Dto\SearchableInterface;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\Enum\FilterOperator;
use App\Component\Searcher\Enum\SortDirection;
use App\Component\Searcher\Model\PaginationDetails;
use App\Component\Searcher\Model\SearchResult;
use App\Component\Searcher\SearcherInterface;
use App\Entity\Flashcard;
use App\Enum\FlashcardState;
use App\Repository\FlashcardReviewLogRepository;
use App\Service\Flashcard\FlashcardDueSearchDefinition;
use App\Service\Flashcard\ReviewQueueBuilder;
use PHPUnit\Framework\TestCase;

class ReviewQueueBuilderTest extends TestCase
{
    public function testBuildsPhasesInOrderBoundedByDailyBudget(): void
    {
        $learning1 = new Flashcard('front', 'back');
        $learning2 = new Flashcard('front', 'back');
        $review = new Flashcard('front', 'back');
        $new = new Flashcard('front', 'back');

        $searcher = $this->recordingSearcher([[$learning1, $learning2], [$review], [$new]]);
        $builder = $this->builder($searcher, reviewedToday: 0, dailyLimit: 5);

        $this->assertSame([$learning1, $learning2, $review, $new], $builder->build($this->baseQuery()));
        $this->assertCount(3, $searcher->searches);
        $this->assertSame(5, $searcher->searches[0]->getPagination()->limit);
        $this->assertSame(3, $searcher->searches[1]->getPagination()->limit);
        $this->assertSame(2, $searcher->searches[2]->getPagination()->limit);
    }

    public function testReturnsEmptyWhenDailyBudgetExhausted(): void
    {
        $searcher = $this->recordingSearcher([[]]);
        $builder = $this->builder($searcher, reviewedToday: 15, dailyLimit: 15);

        $this->assertSame([], $builder->build($this->baseQuery()));
        $this->assertCount(0, $searcher->searches);
    }

    public function testFirstSliceCarriesPhaseFiltersAndDueOrdering(): void
    {
        $searcher = $this->recordingSearcher([[]]);
        $this->builder($searcher, reviewedToday: 0)->build($this->baseQuery());

        $query = $searcher->searches[0];
        $filters = [];
        foreach ($query->getFilters() as $filter) {
            $filters[$filter->name] = $filter;
        }

        $this->assertSame(FilterOperator::Eq, $filters['approved']->operator);
        $this->assertTrue($filters['approved']->value);

        $this->assertSame(FilterOperator::In, $filters['state']->operator);
        $this->assertSame([FlashcardState::Learning, FlashcardState::Relearning], $filters['state']->value);

        $this->assertSame(FilterOperator::Lte, $filters['due']->operator);

        $sorting = $query->getSorting();
        $this->assertCount(1, $sorting);
        $this->assertSame('due', $sorting[0]->name);
        $this->assertSame(SortDirection::ASC, $sorting[0]->direction);
    }

    private function baseQuery(): SearchQuery
    {
        return new SearchQuery([], [], PaginationDetails::unlimited(), FlashcardDueSearchDefinition::class);
    }

    private function builder(SearcherInterface $searcher, int $reviewedToday, int $dailyLimit = 15): ReviewQueueBuilder
    {
        $reviewLogRepository = $this->createStub(FlashcardReviewLogRepository::class);
        $reviewLogRepository->method('countReviewedSince')->willReturn($reviewedToday);

        return new ReviewQueueBuilder($searcher, $reviewLogRepository, $dailyLimit, 4);
    }

    /**
     * @param array<array<Flashcard>> $batches
     */
    private function recordingSearcher(array $batches): SearcherInterface
    {
        return new class($batches) implements SearcherInterface {
            /** @var SearchableInterface[] */
            public array $searches = [];

            /** @param array<array<Flashcard>> $batches */
            public function __construct(private array $batches)
            {
            }

            public function search(SearchableInterface $searchable): SearchResult
            {
                $this->searches[] = $searchable;

                return new SearchResult(array_shift($this->batches) ?? [], null);
            }
        };
    }
}
