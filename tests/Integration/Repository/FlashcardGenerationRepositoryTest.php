<?php

namespace App\Tests\Integration\Repository;

use App\Entity\FlashcardGeneration;
use App\Entity\Ref;
use App\Enum\FlashcardGenerationStatus;
use App\Enum\RefType;
use App\Repository\FlashcardGenerationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class FlashcardGenerationRepositoryTest extends KernelTestCase
{
    private FlashcardGenerationRepository $repository;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->repository = self::getContainer()->get(FlashcardGenerationRepository::class);
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');

        $this->em->createQuery('DELETE FROM App\Entity\FlashcardGeneration')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Ref')->execute();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->em->close();
    }

    public function testFindStaleReturnsStuckPendingAndProcessingOnly(): void
    {
        $threshold = new \DateTimeImmutable('-10 minutes');

        $staleProcessing = $this->generation(FlashcardGenerationStatus::Processing, startedAt: new \DateTimeImmutable('-1 hour'));
        $freshProcessing = $this->generation(FlashcardGenerationStatus::Processing, startedAt: new \DateTimeImmutable('-1 minute'));
        $stalePending = $this->generation(FlashcardGenerationStatus::Pending, createdAt: new \DateTimeImmutable('-1 hour'));
        $freshPending = $this->generation(FlashcardGenerationStatus::Pending, createdAt: new \DateTimeImmutable('-1 minute'));
        $staleDone = $this->generation(FlashcardGenerationStatus::Done, startedAt: new \DateTimeImmutable('-1 hour'));
        $this->em->flush();

        $ids = array_map(
            static fn (FlashcardGeneration $generation): string => $generation->id->toRfc4122(),
            $this->repository->findStale($threshold),
        );

        $this->assertCount(2, $ids);
        $this->assertContains($staleProcessing->id->toRfc4122(), $ids);
        $this->assertContains($stalePending->id->toRfc4122(), $ids);
        $this->assertNotContains($freshProcessing->id->toRfc4122(), $ids);
        $this->assertNotContains($freshPending->id->toRfc4122(), $ids);
        $this->assertNotContains($staleDone->id->toRfc4122(), $ids);
    }

    private function generation(
        FlashcardGenerationStatus $status,
        ?\DateTimeImmutable $startedAt = null,
        ?\DateTimeImmutable $createdAt = null,
    ): FlashcardGeneration {
        $source = new Ref(RefType::Note);
        $this->em->persist($source);

        $generation = new FlashcardGeneration($source);
        $generation->status = $status;
        $generation->startedAt = $startedAt;

        if (null !== $createdAt) {
            $property = new \ReflectionProperty(FlashcardGeneration::class, 'createdAt');
            $property->setAccessible(true);
            $property->setValue($generation, $createdAt);
        }

        $this->em->persist($generation);

        return $generation;
    }
}
