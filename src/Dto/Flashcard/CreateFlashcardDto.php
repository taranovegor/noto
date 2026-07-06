<?php

namespace App\Dto\Flashcard;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateFlashcardDto
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 10000)]
        public string $front,

        #[Assert\NotBlank]
        #[Assert\Length(max: 10000)]
        public string $back,
    ) {
    }
}
