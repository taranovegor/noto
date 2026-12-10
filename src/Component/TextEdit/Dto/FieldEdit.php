<?php

namespace App\Component\TextEdit\Dto;

/**
 * Replaces one fragment of a text field.
 */
final readonly class FieldEdit
{
    public function __construct(
        public string $field,
        public string $oldText,
        public string $newText,
    ) {
    }
}
