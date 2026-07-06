<?php

namespace App\Service\Flashcard;

use App\Component\Searcher\Context\DoctrineFilterContext;
use App\Component\Searcher\Context\FilterContextInterface;
use App\Component\Searcher\Definition\FilterHandlerInterface;
use App\Component\Searcher\Enum\OperatorInterface;
use App\Entity\Flashcard;
use App\Entity\Link;
use App\Service\Ref\RefManager;
use Symfony\Component\Uid\Uuid;

/**
 * Filters flashcards linked to the given source ref (any link kind).
 *
 * @see Flashcard::$ref
 * @see Link::$target
 * @see Link::$source
 */
final readonly class FlashcardSourceFilterHandler implements FilterHandlerInterface
{
    public function __construct(
        private RefManager $refManager,
    ) {
    }

    public function __invoke(FilterContextInterface $context, OperatorInterface $operator, mixed $value): void
    {
        if (!$context instanceof DoctrineFilterContext) {
            throw new \InvalidArgumentException(sprintf('Filter context must be %s.', DoctrineFilterContext::class));
        }

        $source = $this->refManager->get(Uuid::fromString($value));
        $rootAlias = $context->getRootAlias();

        $context->join(
            Link::class,
            'source_link',
            'WITH',
            sprintf('source_link.target = %s.ref AND source_link.source = :sourceRef', $rootAlias),
        )->setParameter('sourceRef', $source);
    }
}
