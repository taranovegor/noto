<?php

namespace App\Controller\Api;

use App\Component\Searcher\Attribute\MapSearch;
use App\Component\Searcher\Dto\SearchQuery;
use App\Component\Searcher\Model\Pagination;
use App\Component\Searcher\SearcherInterface;
use App\Dto\Flashcard\CreateFlashcardDto;
use App\Dto\Flashcard\FlashcardGenerationResponseDto;
use App\Dto\Flashcard\FlashcardResponseDto;
use App\Dto\Flashcard\GenerateFlashcardsDto;
use App\Dto\Flashcard\ReviewFlashcardDto;
use App\Dto\Flashcard\UpdateFlashcardDto;
use App\Entity\Flashcard;
use App\Factory\Flashcard\FlashcardGenerationResponseDtoFactory;
use App\Factory\Flashcard\FlashcardResponseDtoFactory;
use App\Service\Flashcard\FlashcardDueSearchDefinition;
use App\Service\Flashcard\FlashcardGenerationManager;
use App\Service\Flashcard\FlashcardManager;
use App\Service\Flashcard\FlashcardSearchDefinition;
use App\Service\Flashcard\ReviewQueueBuilder;
use App\Service\Ref\RefManager;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;

#[Route('/flashcards', name: 'flashcard_')]
#[OA\Tag(name: 'Flashcards')]
final class FlashcardController extends AbstractController
{
    public function __construct(
        private readonly FlashcardManager $flashcardManager,
        private readonly FlashcardGenerationManager $generationManager,
        private readonly ReviewQueueBuilder $queueBuilder,
        /** @var SearcherInterface<Flashcard> */
        private readonly SearcherInterface $searcher,
        private readonly FlashcardResponseDtoFactory $responseDtoFactory,
        private readonly FlashcardGenerationResponseDtoFactory $generationResponseDtoFactory,
        private readonly RefManager $refManager,
    ) {
    }

    #[Route('', 'list', methods: ['GET'])]
    #[OA\Get(
        description: 'Supports filter[approved], filter[source] (ref id), filter[notebook], sort=field, limit/offset. See the Search & Filtering guide.',
        summary: 'List flashcards with filtering, sorting, and pagination',
        responses: [
            new OA\Response(
                response: Response::HTTP_OK,
                description: 'Flashcards retrieved',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(ref: new Model(type: FlashcardResponseDto::class, groups: ['pagination', 'flashcard:list']))
                        ),
                        new OA\Property(
                            property: 'pagination',
                            ref: new Model(type: Pagination::class),
                            type: 'object',
                        ),
                    ]
                )
            ),
        ]
    )]
    public function list(#[MapSearch(FlashcardSearchDefinition::class)] SearchQuery $criteria): JsonResponse
    {
        $result = $this->searcher->search($criteria)
            ->map(fn (Flashcard $flashcard) => $this->responseDtoFactory->create($flashcard));

        return $this->json($result, context: [
            AbstractNormalizer::GROUPS => ['pagination', 'flashcard:list'],
        ]);
    }

    #[Route('/due', 'due', methods: ['GET'])]
    #[OA\Get(
        description: 'Returns approved cards ordered as learning/relearning first, then review due by the end of the study day, then new cards, all capped by the daily study limit. Scope with filter[source] (ref id) or filter[notebook].',
        summary: 'Build the study queue',
        responses: [
            new OA\Response(
                response: Response::HTTP_OK,
                description: 'Due flashcards retrieved',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(ref: new Model(type: FlashcardResponseDto::class, groups: ['flashcard:list']))
                )
            ),
        ]
    )]
    public function due(
        #[MapSearch(FlashcardDueSearchDefinition::class)] SearchQuery $criteria,
    ): JsonResponse {
        $flashcards = $this->queueBuilder->build($criteria);
        $data = array_map($this->responseDtoFactory->create(...), $flashcards);

        return $this->json($data, context: [
            AbstractNormalizer::GROUPS => ['flashcard:list'],
        ]);
    }

    #[Route('', 'create', methods: ['POST'])]
    #[OA\Post(
        summary: 'Create a flashcard manually',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: new Model(type: CreateFlashcardDto::class))
        ),
        responses: [
            new OA\Response(
                response: Response::HTTP_CREATED,
                description: 'Flashcard created',
                content: new OA\JsonContent(ref: new Model(type: FlashcardResponseDto::class, groups: ['flashcard:read']))
            ),
            new OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, description: 'Validation failed'),
        ]
    )]
    public function create(
        #[MapRequestPayload] CreateFlashcardDto $dto,
    ): JsonResponse {
        $flashcard = $this->flashcardManager->create($dto);

        return $this->json($this->responseDtoFactory->create($flashcard), Response::HTTP_CREATED, context: [
            AbstractNormalizer::GROUPS => ['flashcard:read'],
        ]);
    }

    #[Route('/generate', 'generate', methods: ['POST'])]
    #[OA\Post(
        description: 'Asynchronously generates flashcards from the entity identified by sourceId. If a generation is already active (Pending or Processing), returns 409 Conflict. Generated cards will have approved=false until reviewed.',
        summary: 'Generate flashcards from a source entity via AI',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: new Model(type: GenerateFlashcardsDto::class))
        ),
        responses: [
            new OA\Response(
                response: Response::HTTP_ACCEPTED,
                description: 'Generation queued',
                content: new OA\JsonContent(ref: new Model(type: FlashcardGenerationResponseDto::class))
            ),
            new OA\Response(response: Response::HTTP_CONFLICT, description: 'Active generation already exists'),
            new OA\Response(response: Response::HTTP_NOT_FOUND, description: 'Source entity not found'),
            new OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, description: 'Unsupported source type or validation failed'),
        ]
    )]
    public function generate(
        #[MapRequestPayload] GenerateFlashcardsDto $dto,
    ): JsonResponse {
        $source = $this->refManager->get($dto->sourceId);
        $generation = $this->generationManager->startGeneration($source, $dto->instructions);

        return $this->json(
            $this->generationResponseDtoFactory->create($generation),
            Response::HTTP_ACCEPTED,
            context: [AbstractNormalizer::GROUPS => ['flashcard_generation:read']],
        );
    }

    #[Route('/{id}', 'read', methods: ['GET'])]
    #[OA\Get(
        summary: 'Get a flashcard',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: Response::HTTP_OK,
                description: 'Flashcard retrieved',
                content: new OA\JsonContent(ref: new Model(type: FlashcardResponseDto::class, groups: ['flashcard:read']))
            ),
            new OA\Response(response: Response::HTTP_NOT_FOUND, description: 'Not found'),
        ]
    )]
    public function read(
        #[MapEntity(id: 'id')] Flashcard $flashcard,
    ): JsonResponse {
        return $this->json($this->responseDtoFactory->create($flashcard), context: [
            AbstractNormalizer::GROUPS => ['flashcard:read'],
        ]);
    }

    #[Route('/{id}', 'update', methods: ['PATCH'])]
    #[OA\Patch(
        description: 'Updates front/back and/or approves the card. Setting approved=true resets the due date to now.',
        summary: 'Update a flashcard',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: new Model(type: UpdateFlashcardDto::class))
        ),
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: Response::HTTP_OK,
                description: 'Flashcard updated',
                content: new OA\JsonContent(ref: new Model(type: FlashcardResponseDto::class, groups: ['flashcard:read']))
            ),
            new OA\Response(response: Response::HTTP_NOT_FOUND, description: 'Not found'),
            new OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, description: 'Validation failed'),
        ]
    )]
    public function update(
        #[MapEntity(id: 'id')] Flashcard $flashcard,
        #[MapRequestPayload] UpdateFlashcardDto $dto,
    ): JsonResponse {
        $this->flashcardManager->update($flashcard, $dto);

        return $this->json($this->responseDtoFactory->create($flashcard), context: [
            AbstractNormalizer::GROUPS => ['flashcard:read'],
        ]);
    }

    #[Route('/{id}', 'delete', methods: ['DELETE'])]
    #[OA\Delete(
        summary: 'Delete a flashcard',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Flashcard deleted'),
            new OA\Response(response: Response::HTTP_NOT_FOUND, description: 'Not found'),
        ]
    )]
    public function delete(
        #[MapEntity(id: 'id')] Flashcard $flashcard,
    ): JsonResponse {
        $this->flashcardManager->delete($flashcard);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}/review', 'review', methods: ['POST'])]
    #[OA\Post(
        description: 'Applies the FSRS algorithm to reschedule the card. Rating: 1=Again, 2=Hard, 3=Good, 4=Easy.',
        summary: 'Submit a review for a flashcard',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: new Model(type: ReviewFlashcardDto::class))
        ),
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: Response::HTTP_OK,
                description: 'Review applied, updated flashcard returned',
                content: new OA\JsonContent(ref: new Model(type: FlashcardResponseDto::class, groups: ['flashcard:read']))
            ),
            new OA\Response(response: Response::HTTP_NOT_FOUND, description: 'Not found'),
            new OA\Response(response: Response::HTTP_UNPROCESSABLE_ENTITY, description: 'Validation failed'),
        ]
    )]
    public function review(
        #[MapEntity(id: 'id')] Flashcard $flashcard,
        #[MapRequestPayload] ReviewFlashcardDto $dto,
    ): JsonResponse {
        $this->flashcardManager->review($flashcard, $dto);

        return $this->json($this->responseDtoFactory->create($flashcard), context: [
            AbstractNormalizer::GROUPS => ['flashcard:read'],
        ]);
    }

    #[Route('/{id}/approve', 'approve', methods: ['POST'])]
    #[OA\Post(
        description: 'Sets approved=true, resets due to now, and converts Ownership link to Derivation.',
        summary: 'Approve a flashcard for study',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: Response::HTTP_OK,
                description: 'Flashcard approved',
                content: new OA\JsonContent(ref: new Model(type: FlashcardResponseDto::class, groups: ['flashcard:read']))
            ),
            new OA\Response(response: Response::HTTP_NOT_FOUND, description: 'Not found'),
        ]
    )]
    public function approve(
        #[MapEntity(id: 'id')] Flashcard $flashcard,
    ): JsonResponse {
        $this->flashcardManager->approve($flashcard);

        return $this->json($this->responseDtoFactory->create($flashcard), context: [
            AbstractNormalizer::GROUPS => ['flashcard:read'],
        ]);
    }

    #[Route('/{id}/reject', 'reject', methods: ['POST'])]
    #[OA\Post(
        summary: 'Reject and delete a flashcard',
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: Response::HTTP_NO_CONTENT, description: 'Flashcard deleted'),
            new OA\Response(response: Response::HTTP_NOT_FOUND, description: 'Not found'),
        ]
    )]
    public function reject(
        #[MapEntity(id: 'id')] Flashcard $flashcard,
    ): JsonResponse {
        $this->flashcardManager->reject($flashcard);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}
