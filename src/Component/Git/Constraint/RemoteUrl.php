<?php

namespace App\Component\Git\Constraint;

use Symfony\Component\Validator\Constraint;

/**
 * Validates that a string is a git remote URL in SSH, HTTPS or scp-like form.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class RemoteUrl extends Constraint
{
    public string $message = 'The value "{{ value }}" is not a git remote URL.';

    public function validatedBy(): string
    {
        return RemoteUrlValidator::class;
    }

    public function getTargets(): string
    {
        return self::PROPERTY_CONSTRAINT;
    }
}
