<?php

namespace App\Exception;

use App\Entity\Flashcard;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class FlashcardNotApprovedException extends \DomainException implements HttpExceptionInterface
{
    public function __construct(Flashcard $flashcard)
    {
        parent::__construct(sprintf('Flashcard "%s" is not approved for review.', $flashcard->id));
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
