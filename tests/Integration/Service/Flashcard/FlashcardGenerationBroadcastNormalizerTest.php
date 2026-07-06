<?php

namespace App\Tests\Integration\Service\Flashcard;

use App\Component\Broadcaster\Config\BroadcastableConfig;
use App\Component\Broadcaster\Enum\BroadcastEvent;
use App\Entity\FlashcardGeneration;
use App\Entity\Ref;
use App\Enum\RefType;
use App\Service\Flashcard\FlashcardGenerationBroadcastNormalizer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class FlashcardGenerationBroadcastNormalizerTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testGenerationIsRegisteredAsBroadcastable(): void
    {
        $config = self::getContainer()->get(BroadcastableConfig::class);

        $this->assertSame('flashcard_generations', $config->getNamespace(FlashcardGeneration::class));
    }

    public function testNormalizesGenerationToResponsePayload(): void
    {
        $normalizer = self::getContainer()->get(FlashcardGenerationBroadcastNormalizer::class);
        $generation = new FlashcardGeneration(new Ref(RefType::Note));

        $this->assertTrue($normalizer->supports(BroadcastEvent::Created, $generation));
        $this->assertFalse($normalizer->supports(BroadcastEvent::Created, new \stdClass()));

        $data = $normalizer->normalize(BroadcastEvent::Created, $generation);

        $this->assertSame($generation->id->toRfc4122(), $data['id']);
        $this->assertSame('pending', $data['status']);
    }
}
