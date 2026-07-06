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

/**
 * Notebooks with (or, when false, without) at least one approved studyable card.
 * EXISTS avoids the duplication a Note/Link join would cause.
 *
 * @see Flashcard::$ref
 * @see Flashcard::$approved
 * @see Link::$target
 * @see Link::$source
 * @see Note::$ref
 * @see Note::$notebook
 */
final readonly class NotebookHasApprovedFlashcardsFilterHandler implements FilterHandlerInterface
{
    public function __invoke(FilterContextInterface $context, OperatorInterface $operator, mixed $value): void
    {
        if (!$context instanceof DoctrineFilterContext) {
            throw new \InvalidArgumentException(sprintf('Filter context must be %s.', DoctrineFilterContext::class));
        }

        $hasApproved = filter_var($value, \FILTER_VALIDATE_BOOLEAN);
        $rootAlias = $context->getRootAlias();

        $exists = sprintf(
            'EXISTS (SELECT 1 FROM %s hf_flashcard JOIN %s hf_link WITH hf_link.target = hf_flashcard.ref '
            .'JOIN %s hf_ref WITH hf_ref = hf_link.source JOIN %s hf_note WITH hf_note.ref = hf_ref '
            .'WHERE hf_note.notebook = %s AND hf_flashcard.approved = true)',
            Flashcard::class,
            Link::class,
            Ref::class,
            Note::class,
            $rootAlias,
        );

        $context->andWhere($hasApproved ? $exists : 'NOT '.$exists);
    }
}
