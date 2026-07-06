<?php

namespace App\Dto\Flashcard;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateFlashcardDto
{
    public function __construct(
        #[Assert\Length(max: 10000)]
        public ?string $front = null,

        #[Assert\Length(max: 10000)]
        public ?string $back = null,

        public ?bool $approved = null,
    ) {
    }
}
