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
use App\Entity\Link;
use App\Entity\Note;
use App\Entity\Notebook;
use App\Entity\Ref;
use App\Enum\LinkKind;
use App\Service\Flashcard\FlashcardSearchDefinition;
use Doctrine\ORM\EntityManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class FlashcardSearchDefinitionTest extends KernelTestCase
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
    private function search(array $filters, ?PaginationDetails $pagination = null, array $sorting = []): SearchResult
    {
        $query = new SearchQuery(
            $filters,
            $sorting,
            $pagination ?? new PaginationDetails(50),
            FlashcardSearchDefinition::class,
        );

        return $this->searcher->search($query);
    }

    private function flashcard(bool $approved): Flashcard
    {
        $flashcard = new Flashcard('front', 'back');
        $flashcard->approved = $approved;
        $this->em->persist($flashcard);

        return $flashcard;
    }

    /**
     * @return array{Notebook, Note}
     */
    private function notebookWithNote(): array
    {
        $notebook = new Notebook('Notebook', 'description');
        $note = new Note($notebook, 'Note', 'content');
        $this->em->persist($notebook);
        $this->em->persist($note);

        return [$notebook, $note];
    }

    private function flashcardFromSource(Ref $source, bool $approved): Flashcard
    {
        $flashcard = $this->flashcard($approved);
        $this->em->persist(new Link(
            $source,
            $flashcard->getRef(),
            $approved ? LinkKind::Derivation : LinkKind::Ownership,
        ));

        return $flashcard;
    }

    public function testFiltersByApproved(): void
    {
        $approved = $this->flashcard(true);
        $pending = $this->flashcard(false);
        $this->em->flush();

        $result = $this->search([new FilterCondition('approved', FilterOperator::Eq, true)]);

        $this->assertCount(1, $result->getData());
        $this->assertTrue($approved->id->equals($result->getData()[0]->id));
        $this->assertNotNull($pending->id);
    }

    public function testFiltersBySource(): void
    {
        [$notebook, $note] = $this->notebookWithNote();
        $card = $this->flashcardFromSource($note->getRef(), false);
        $other = $this->flashcard(false);
        $this->em->flush();

        $result = $this->search([new FilterCondition('source', FilterOperator::Eq, $note->getRef()->id->toRfc4122())]);

        $this->assertCount(1, $result->getData());
        $this->assertTrue($card->id->equals($result->getData()[0]->id));
        $this->assertNotNull($notebook->id);
        $this->assertNotNull($other->id);
    }

    public function testFiltersByNotebook(): void
    {
        [$notebook, $note] = $this->notebookWithNote();
        $card = $this->flashcardFromSource($note->getRef(), false);
        $this->flashcard(false);
        $this->em->flush();

        $result = $this->search([new FilterCondition('notebook', FilterOperator::Eq, $notebook->id->toRfc4122())]);

        $this->assertCount(1, $result->getData());
        $this->assertTrue($card->id->equals($result->getData()[0]->id));
    }

    public function testSortsByIdDescendingWithPagination(): void
    {
        $first = $this->flashcard(true);
        $this->em->flush();
        $second = $this->flashcard(true);
        $this->em->flush();

        $result = $this->search(
            [],
            new PaginationDetails(1, 0),
            [new SortInstruction('id', SortDirection::DESC)],
        );

        $this->assertCount(1, $result->getData());
        $this->assertTrue($second->id->equals($result->getData()[0]->id));
        $this->assertSame(2, $result->getPagination()?->getTotal());
        $this->assertNotNull($first->id);
    }
}
