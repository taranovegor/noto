<?php

namespace App\Repository;

use App\Entity\FlashcardReviewLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FlashcardReviewLog>
 */
class FlashcardReviewLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FlashcardReviewLog::class);
    }

    public function add(FlashcardReviewLog $log): void
    {
        $this->getEntityManager()->persist($log);
    }

    /**
     * How many distinct cards were reviewed since the given moment — the basis
     * for the daily study limit.
     */
    public function countReviewedSince(\DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('l')
            ->select('COUNT(DISTINCT l.flashcard)')
            ->where('l.reviewedAt >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
