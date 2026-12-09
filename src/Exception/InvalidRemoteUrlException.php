<?php

namespace App\Exception;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class InvalidRemoteUrlException extends \DomainException implements HttpExceptionInterface
{
    public function __construct(string $url)
    {
        parent::__construct(sprintf('The value "%s" is not a git remote URL.', $url));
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
