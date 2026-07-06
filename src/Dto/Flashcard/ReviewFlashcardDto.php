<?php

namespace App\Dto\Flashcard;

use App\Enum\FlashcardRating;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReviewFlashcardDto
{
    public function __construct(
        #[Assert\NotNull]
        public FlashcardRating $rating,
    ) {
    }
}
