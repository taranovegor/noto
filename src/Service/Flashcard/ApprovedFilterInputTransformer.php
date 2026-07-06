<?php

namespace App\Service\Flashcard;

use App\Component\Searcher\Definition\FilterInputTransformerInterface;
use App\Component\Searcher\Enum\OperatorInterface;

/** Coerces "true"/"false"/"1"/"0" to a real bool before binding to the boolean column. */
final readonly class ApprovedFilterInputTransformer implements FilterInputTransformerInterface
{
    public function __invoke(OperatorInterface $operator, mixed $value): mixed
    {
        return filter_var($value, \FILTER_VALIDATE_BOOLEAN);
    }
}
