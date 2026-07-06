<?php

namespace App\Repository;

use App\Entity\FlashcardGeneration;
use App\Entity\Ref;
use App\Enum\FlashcardGenerationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FlashcardGeneration>
 */
class FlashcardGenerationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FlashcardGeneration::class);
    }

    public function add(FlashcardGeneration $generation): void
    {
        $this->getEntityManager()->persist($generation);
    }

    public function remove(FlashcardGeneration $generation): void
    {
        $this->getEntityManager()->remove($generation);
    }

    public function findActiveBySource(Ref $source): ?FlashcardGeneration
    {
        return $this->findOneBy([
            'source' => $source,
            'status' => [FlashcardGenerationStatus::Pending, FlashcardGenerationStatus::Processing],
        ]);
    }

    /**
     * Pending rows whose message was never picked up, plus processing rows that
     * exceeded the timeout — both otherwise block retries forever.
     *
     * @return FlashcardGeneration[]
     */
    public function findStale(\DateTimeImmutable $threshold): array
    {
        return $this->createQueryBuilder('g')
            ->where('g.status = :processing AND g.startedAt < :threshold')
            ->orWhere('g.status = :pending AND g.createdAt < :threshold')
            ->setParameter('processing', FlashcardGenerationStatus::Processing)
            ->setParameter('pending', FlashcardGenerationStatus::Pending)
            ->setParameter('threshold', $threshold)
            ->getQuery()
            ->getResult();
    }
}
