<?php

namespace App\Component\TextEdit;

use App\Component\TextEdit\Exception\TextEditException;

final readonly class FragmentReplacer
{
    /**
     * Applies the replacements in order. Each old text must occur exactly once
     * in the text as it stands when its replacement is applied.
     *
     * @param list<array{string, string}> $replacements pairs of old text and new text
     * @param string                      $field        the field name for error messages
     *
     * @throws TextEditException if an old text is empty, missing or occurs more than once
     */
    public function replace(string $text, array $replacements, string $field): string
    {
        foreach ($replacements as $index => [$oldText, $newText]) {
            if ('' === $oldText) {
                throw TextEditException::emptyOldText($field, $index + 1);
            }

            $count = substr_count($text, $oldText);
            if (0 === $count) {
                throw TextEditException::fragmentNotFound($field, $index + 1);
            }
            if ($count > 1) {
                throw TextEditException::fragmentNotUnique($field, $index + 1, $count);
            }

            $position = (int) strpos($text, $oldText);
            $text = substr_replace($text, $newText, $position, strlen($oldText));
        }

        return $text;
    }
}
