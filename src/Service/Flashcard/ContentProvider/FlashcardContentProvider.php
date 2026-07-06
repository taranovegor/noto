<?php

namespace App\Service\Flashcard\ContentProvider;

use App\Entity\ReferenceableInterface;
use App\Enum\RefType;

interface FlashcardContentProvider
{
    public function supports(RefType $type): bool;

    public function getContent(ReferenceableInterface $entity): string;
}
