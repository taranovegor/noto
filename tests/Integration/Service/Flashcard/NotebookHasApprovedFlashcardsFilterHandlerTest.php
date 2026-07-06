<?php

namespace App\Tests\Integration\Service\Flashcard;

use App\Component\Searcher\DoctrineSearcher;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\Enum\FilterOperator;
use App\Component\Searcher\Model\FilterCondition;
use App\Component\Searcher\Model\PaginationDetails;
use App\Entity\Flashcard;
use App\Entity\Link;
use App\Entity\Note;
use App\Entity\Notebook;
use App\Enum\LinkKind;
use App\Service\Notebook\NotebookSearchDefinition;
use Doctrine\ORM\EntityManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class NotebookHasApprovedFlashcardsFilterHandlerTest extends KernelTestCase
{
    private DoctrineSearcher $searcher;
    private EntityManager $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->searcher = self::getContainer()->get(DoctrineSearcher::class);

        $this->em->createQuery('DELETE FROM App\Entity\Link')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Flashcard')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Note')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Notebook')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Ref')->execute();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->em->close();
    }

    private function notebookWithCard(bool $approved, bool $withCard = true): Notebook
    {
        $notebook = new Notebook('Notebook', 'description');
        $note = new Note($notebook, 'Note', 'content');
        $this->em->persist($notebook);
        $this->em->persist($note);

        if ($withCard) {
            $flashcard = new Flashcard('front', 'back');
            $flashcard->approved = $approved;
            $this->em->persist($flashcard);
            $this->em->persist(new Link(
                $note->getRef(),
                $flashcard->getRef(),
                $approved ? LinkKind::Derivation : LinkKind::Ownership,
            ));
        }

        return $notebook;
    }

    public function testReturnsOnlyNotebooksWithApprovedCards(): void
    {
        $withApproved = $this->notebookWithCard(true);
        $withPendingOnly = $this->notebookWithCard(false);
        $withoutCards = $this->notebookWithCard(false, withCard: false);
        $this->em->flush();

        $query = new SearchQuery(
            [new FilterCondition('hasApprovedFlashcards', FilterOperator::Eq, true)],
            [],
            new PaginationDetails(50),
            NotebookSearchDefinition::class,
        );

        $result = $this->searcher->search($query);

        $this->assertCount(1, $result->getData());
        $this->assertTrue($withApproved->id->equals($result->getData()[0]->id));
        $this->assertNotNull($withPendingOnly->id);
        $this->assertNotNull($withoutCards->id);
    }

    public function testReturnsOnlyNotebooksWithoutApprovedCardsWhenFalse(): void
    {
        $withApproved = $this->notebookWithCard(true);
        $withoutApproved = $this->notebookWithCard(false);
        $withoutCards = $this->notebookWithCard(false, withCard: false);
        $this->em->flush();

        $query = new SearchQuery(
            [new FilterCondition('hasApprovedFlashcards', FilterOperator::Eq, false)],
            [],
            new PaginationDetails(50),
            NotebookSearchDefinition::class,
        );

        $ids = array_map(
            static fn (Notebook $notebook): string => $notebook->id->toRfc4122(),
            $this->searcher->search($query)->getData(),
        );

        $this->assertCount(2, $ids);
        $this->assertContains($withoutApproved->id->toRfc4122(), $ids);
        $this->assertContains($withoutCards->id->toRfc4122(), $ids);
        $this->assertNotContains($withApproved->id->toRfc4122(), $ids);
    }
}
