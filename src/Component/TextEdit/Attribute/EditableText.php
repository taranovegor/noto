<?php

namespace App\Component\TextEdit\Attribute;

/**
 * Marks a string property of a change DTO whose value can be built by fragment edits
 * of the target's current text. The target must have a readable property of the same name.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class EditableText
{
}
