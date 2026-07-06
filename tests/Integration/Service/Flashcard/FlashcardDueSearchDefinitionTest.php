<?php

namespace App\Tests\Integration\Service\Flashcard;

use App\Component\Searcher\DoctrineSearcher;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\Enum\FilterOperator;
use App\Component\Searcher\Enum\SortDirection;
use App\Component\Searcher\Model\FilterCondition;
use App\Component\Searcher\Model\PaginationDetails;
use App\Component\Searcher\Model\SearchResult;
use App\Component\Searcher\Model\SortInstruction;
use App\Entity\Flashcard;
use App\Enum\FlashcardState;
use App\Service\Flashcard\FlashcardDueSearchDefinition;
use Doctrine\ORM\EntityManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class FlashcardDueSearchDefinitionTest extends KernelTestCase
{
    private DoctrineSearcher $searcher;
    private EntityManager $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->searcher = self::getContainer()->get(DoctrineSearcher::class);

        $this->em->createQuery('DELETE FROM App\Entity\Flashcard')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Ref')->execute();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->em->close();
    }

    /**
     * @param FilterCondition[] $filters
     * @param SortInstruction[] $sorting
     *
     * @return SearchResult<Flashcard>
     */
    private function search(array $filters, int $limit, array $sorting = []): SearchResult
    {
        $query = new SearchQuery(
            $filters,
            $sorting,
            new PaginationDetails($limit),
            FlashcardDueSearchDefinition::class,
        );

        return $this->searcher->search($query);
    }

    private function flashcard(
        FlashcardState $state,
        \DateTimeImmutable $due,
        bool $approved = true,
    ): Flashcard {
        $flashcard = new Flashcard('front', 'back');
        $flashcard->state = $state;
        $flashcard->due = $due;
        $flashcard->approved = $approved;

        $this->em->persist($flashcard);

        return $flashcard;
    }

    public function testBoundedResultHasNoPaginationMetadata(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        for ($i = 0; $i < 5; ++$i) {
            $this->flashcard(FlashcardState::Review, $now->modify(sprintf('+%d minutes', $i)));
        }
        $this->em->flush();

        $result = $this->search([], 3, [new SortInstruction('due', SortDirection::ASC)]);

        $this->assertCount(3, $result->getData());
        $this->assertNull($result->getPagination());
    }

    public function testFiltersByApprovalStateAndDue(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');

        $dueReview = $this->flashcard(FlashcardState::Review, $now->modify('-1 hour'));
        $this->flashcard(FlashcardState::Review, $now->modify('+2 days'));
        $this->flashcard(FlashcardState::New, $now->modify('-1 hour'));
        $this->flashcard(FlashcardState::Review, $now->modify('-1 hour'), approved: false);
        $this->em->flush();

        $filters = [
            new FilterCondition('approved', FilterOperator::Eq, true),
            new FilterCondition('state', FilterOperator::In, [FlashcardState::Review]),
            new FilterCondition('due', FilterOperator::Lte, $now),
        ];

        $result = $this->search($filters, 20);

        $this->assertCount(1, $result->getData());
        $this->assertSame($dueReview->id->toRfc4122(), $result->getData()[0]->id->toRfc4122());
    }

    public function testSortsByDueAscending(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:00');
        $later = $this->flashcard(FlashcardState::Review, $now->modify('+1 hour'));
        $earlier = $this->flashcard(FlashcardState::Review, $now->modify('-1 hour'));
        $this->em->flush();

        $result = $this->search([], 20, [new SortInstruction('due', SortDirection::ASC)]);

        $this->assertSame(
            [$earlier->id->toRfc4122(), $later->id->toRfc4122()],
            array_map(static fn (Flashcard $flashcard) => $flashcard->id->toRfc4122(), $result->getData()),
        );
    }
}
