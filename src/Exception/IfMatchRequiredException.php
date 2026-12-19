<?php

namespace App\Exception;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class IfMatchRequiredException extends \DomainException implements HttpExceptionInterface
{
    public function __construct(string $field)
    {
        parent::__construct(sprintf('Pass the version you read in the If-Match header to replace the whole %s.', $field));
    }

    public function getStatusCode(): int
    {
        return Response::HTTP_PRECONDITION_REQUIRED;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return [];
    }
}
