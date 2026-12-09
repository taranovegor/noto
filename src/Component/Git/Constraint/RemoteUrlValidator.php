<?php

namespace App\Component\Git\Constraint;

use App\Component\Git\RemoteUrlNormalizer;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class RemoteUrlValidator extends ConstraintValidator
{
    public function __construct(
        private readonly RemoteUrlNormalizer $normalizer,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof RemoteUrl) {
            throw new UnexpectedTypeException($constraint, RemoteUrl::class);
        }

        if (null === $value) {
            return;
        }

        if (!is_string($value) || null === $this->normalizer->normalize($value)) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ value }}', is_scalar($value) ? (string) $value : get_debug_type($value))
                ->addViolation();
        }
    }
}
