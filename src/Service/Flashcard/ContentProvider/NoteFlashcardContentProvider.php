<?php

namespace App\Service\Flashcard\ContentProvider;

use App\Entity\Note;
use App\Entity\ReferenceableInterface;
use App\Enum\RefType;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.flashcard.content_provider')]
final readonly class NoteFlashcardContentProvider implements FlashcardContentProvider
{
    public function supports(RefType $type): bool
    {
        return RefType::Note === $type;
    }

    public function getContent(ReferenceableInterface $entity): string
    {
        \assert($entity instanceof Note);

        return sprintf("# %s\n\n%s", $entity->title, $entity->content);
    }
}
