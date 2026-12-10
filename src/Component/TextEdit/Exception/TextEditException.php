<?php

namespace App\Component\TextEdit\Exception;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class TextEditException extends \DomainException implements HttpExceptionInterface
{
    public static function fragmentNotFound(string $field, int $index): self
    {
        return new self(sprintf('Edit %d of %s: oldText does not occur in the text.', $index, $field));
    }

    public static function fragmentNotUnique(string $field, int $index, int $count): self
    {
        return new self(sprintf('Edit %d of %s: oldText occurs %d times. Add surrounding text to make it unique.', $index, $field, $count));
    }

    public static function emptyOldText(string $field, int $index): self
    {
        return new self(sprintf('Edit %d of %s: oldText is empty.', $index, $field));
    }

    public static function emptyResult(string $field): self
    {
        return new self(sprintf('The edits leave %s empty. Pass the whole new value instead.', $field));
    }

    /**
     * @param list<string> $editable
     */
    public static function notEditable(string $field, array $editable): self
    {
        return new self(sprintf('%s cannot be changed by edits. Editable fields: %s.', $field, implode(', ', $editable) ?: 'none'));
    }

    public static function replacedAndEdited(string $field): self
    {
        return new self(sprintf('%s is both replaced and edited. Pass either the whole value or edits.', $field));
    }

    public function getStatusCode(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return [];
    }
}
