<?php

namespace App\Service\Flashcard;

use App\Component\Searcher\Context\DoctrineFilterContext;
use App\Component\Searcher\Context\FilterContextInterface;
use App\Component\Searcher\Definition\FilterHandlerInterface;
use App\Component\Searcher\Enum\FilterOperator;
use App\Component\Searcher\Enum\OperatorInterface;
use App\Entity\Flashcard;
use App\Enum\FlashcardState;

/**
 * Maps "new"/"learning"/"review"/"relearning" (or FlashcardState instances) to
 * the int-backed enum; the standard filter would bind raw strings.
 *
 * @see Flashcard::$state
 */
final readonly class FlashcardStateFilterHandler implements FilterHandlerInterface
{
    private const string PARAMETER = 'flashcardState';

    public function __invoke(FilterContextInterface $context, OperatorInterface $operator, mixed $value): void
    {
        if (!$context instanceof DoctrineFilterContext) {
            throw new \InvalidArgumentException(sprintf('Filter context must be %s.', DoctrineFilterContext::class));
        }

        $states = array_map(
            static fn (mixed $state): int => $state instanceof FlashcardState
                ? $state->value
                : FlashcardState::fromName((string) $state)->value,
            is_array($value) ? $value : [$value],
        );

        $rootAlias = $context->getRootAlias();

        if (FilterOperator::In === $operator) {
            $context->andWhere(sprintf('%s.state IN (:%s)', $rootAlias, self::PARAMETER))
                ->setParameter(self::PARAMETER, $states);

            return;
        }

        $context->andWhere(sprintf('%s.state = :%s', $rootAlias, self::PARAMETER))
            ->setParameter(self::PARAMETER, $states[0]);
    }
}
