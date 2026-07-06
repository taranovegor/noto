<?php

namespace App\Service\Flashcard;

use App\Component\Searcher\Context\DoctrineFilterContext;
use App\Component\Searcher\Context\FilterContextInterface;
use App\Component\Searcher\Definition\FilterHandlerInterface;
use App\Component\Searcher\Enum\OperatorInterface;
use App\Entity\Flashcard;
use App\Entity\Link;
use App\Entity\Note;
use App\Entity\Ref;
use Symfony\Component\Uid\Uuid;

/**
 * Filters flashcards whose source note belongs to the given notebook.
 *
 * @see Flashcard::$ref
 * @see Link::$target
 * @see Link::$source
 * @see Note::$ref
 * @see Note::$notebook
 */
final readonly class FlashcardNotebookFilterHandler implements FilterHandlerInterface
{
    public function __invoke(FilterContextInterface $context, OperatorInterface $operator, mixed $value): void
    {
        if (!$context instanceof DoctrineFilterContext) {
            throw new \InvalidArgumentException(sprintf('Filter context must be %s.', DoctrineFilterContext::class));
        }

        $rootAlias = $context->getRootAlias();

        $context->join(Link::class, 'notebook_link', 'WITH', sprintf('notebook_link.target = %s.ref', $rootAlias))
            ->join(Ref::class, 'notebook_source_ref', 'WITH', 'notebook_source_ref = notebook_link.source')
            ->join(Note::class, 'notebook_note', 'WITH', 'notebook_note.ref = notebook_source_ref')
            ->andWhere('notebook_note.notebook = :notebookId')
            ->setParameter('notebookId', Uuid::fromString($value));
    }
}
