<?php

namespace App\Service\Flashcard;

use App\Component\Searcher\Configurator\SearchConfigurator;
use App\Component\Searcher\Definition\SearchableDefinitionInterface;
use App\Component\Searcher\Enum\FilterOperator;
use App\Entity\Flashcard;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Study-queue search: request-scoped (source/notebook), decorated by
 * ReviewQueueBuilder with per-phase state/due filters and daily-budget limits.
 */
final class FlashcardDueSearchDefinition implements SearchableDefinitionInterface
{
    public function getEntityClass(): string
    {
        return Flashcard::class;
    }

    public function configure(SearchConfigurator $config): void
    {
        $config->addFilter('approved', [FilterOperator::Eq])
            ->setInputTransformer(ApprovedFilterInputTransformer::class);

        $config->addFilter('source', [FilterOperator::Eq])
            ->addConstraint(new Assert\Uuid())
            ->setHandler(FlashcardSourceFilterHandler::class);

        $config->addFilter('notebook', [FilterOperator::Eq])
            ->addConstraint(new Assert\Uuid())
            ->setHandler(FlashcardNotebookFilterHandler::class);

        $config->addFilter('state', [FilterOperator::Eq, FilterOperator::In])
            ->addConstraint(new Assert\Choice(choices: ['new', 'learning', 'review', 'relearning']))
            ->setHandler(FlashcardStateFilterHandler::class);

        $config->addFilter('due', [FilterOperator::Lte, FilterOperator::Gte])
            ->addConstraint(new Assert\DateTime());

        $config->addSortable('due');

        // Server-driven pagination: ReviewQueueBuilder overrides the client's limit/offset
        // with its own per-phase budget, so this cap is only a safety net.
        $config->limitable();
    }
}
