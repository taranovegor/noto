<?php

namespace App\Exception;

use App\Enum\RefType;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class UnsupportedFlashcardSourceException extends \DomainException implements HttpExceptionInterface
{
    public function __construct(RefType $type)
    {
        parent::__construct(sprintf('RefType "%s" is not supported for flashcard generation.', $type->value));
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
