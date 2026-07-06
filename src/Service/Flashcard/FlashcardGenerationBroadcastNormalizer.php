<?php

namespace App\Service\Flashcard;

use App\Component\Broadcaster\Enum\BroadcastEvent;
use App\Component\Broadcaster\Normalizer\BroadcastNormalizerInterface;
use App\Entity\FlashcardGeneration;
use App\Factory\Flashcard\FlashcardGenerationResponseDtoFactory;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class FlashcardGenerationBroadcastNormalizer implements BroadcastNormalizerInterface
{
    public function __construct(
        private FlashcardGenerationResponseDtoFactory $factory,
        private NormalizerInterface $normalizer,
    ) {
    }

    public function supports(BroadcastEvent $event, object $entity): bool
    {
        return $entity instanceof FlashcardGeneration;
    }

    /**
     * @param object&FlashcardGeneration $entity
     */
    public function normalize(BroadcastEvent $event, object $entity): array
    {
        return (array) $this->normalizer->normalize($this->factory->create($entity));
    }
}
