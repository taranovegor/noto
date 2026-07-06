<?php

namespace App\Dto\Flashcard;

use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class GenerateFlashcardsDto
{
    public function __construct(
        public Uuid $sourceId,

        #[Assert\Length(max: 1000)]
        public ?string $instructions = null,
    ) {
    }
}
