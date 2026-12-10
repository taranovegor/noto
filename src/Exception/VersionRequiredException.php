<?php

namespace App\Exception;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class VersionRequiredException extends \DomainException implements HttpExceptionInterface
{
    public function __construct(string $field)
    {
        parent::__construct(sprintf('Pass the version you read to replace the whole %s. Read the record first to get it, or change part of the text with edits.', $field));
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
