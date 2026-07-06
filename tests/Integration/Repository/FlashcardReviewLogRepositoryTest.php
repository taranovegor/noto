<?php

namespace App\Tests\Integration\Repository;

use App\Entity\Flashcard;
use App\Entity\FlashcardReviewLog;
use App\Enum\FlashcardRating;
use App\Enum\FlashcardState;
use App\Repository\FlashcardReviewLogRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class FlashcardReviewLogRepositoryTest extends KernelTestCase
{
    private FlashcardReviewLogRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(FlashcardReviewLogRepository::class);
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');

        $this->em->createQuery('DELETE FROM App\Entity\Flashcard')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Ref')->execute();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->em->close();
    }

    public function testCountsDistinctCardsReviewedSinceCutoff(): void
    {
        $cardA = new Flashcard('a', 'a');
        $cardB = new Flashcard('b', 'b');
        $this->em->persist($cardA);
        $this->em->persist($cardB);

        $cutoff = new \DateTimeImmutable('-1 hour');
        $now = new \DateTimeImmutable();
        $beforeCutoff = new \DateTimeImmutable('-2 hours');

        $this->em->persist($this->log($cardA, $now));
        $this->em->persist($this->log($cardA, $now));
        $this->em->persist($this->log($cardB, $now));
        $this->em->persist($this->log($cardB, $beforeCutoff));
        $this->em->flush();

        $this->assertSame(2, $this->repository->countReviewedSince($cutoff));
    }

    private function log(Flashcard $flashcard, \DateTimeImmutable $reviewedAt): FlashcardReviewLog
    {
        return new FlashcardReviewLog(
            $flashcard,
            FlashcardRating::Good,
            FlashcardState::New,
            0.0,
            0.0,
            0,
            0,
            $reviewedAt,
        );
    }
}
