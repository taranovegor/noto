<?php

namespace App\Exception;

use App\Entity\Ref;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class FlashcardGenerationAlreadyActiveException extends \DomainException implements HttpExceptionInterface
{
    public function __construct(Ref $source)
    {
        parent::__construct(sprintf('A flashcard generation for ref "%s" is already active.', $source->id));
    }

    public function getStatusCode(): int
    {
        return Response::HTTP_CONFLICT;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return [];
    }
}
