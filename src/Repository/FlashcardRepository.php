<?php

namespace App\Repository;

use App\Entity\Flashcard;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Flashcard>
 */
class FlashcardRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Flashcard::class);
    }

    public function add(Flashcard $flashcard): void
    {
        $this->getEntityManager()->persist($flashcard);
    }

    public function remove(Flashcard $flashcard): void
    {
        $this->getEntityManager()->remove($flashcard);
    }
}
