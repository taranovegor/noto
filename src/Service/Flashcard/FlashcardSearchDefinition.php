<?php

namespace App\Service\Flashcard;

use App\Component\Searcher\Configurator\SearchConfigurator;
use App\Component\Searcher\Definition\SearchableDefinitionInterface;
use App\Component\Searcher\Enum\FilterOperator;
use App\Entity\Flashcard;
use Symfony\Component\Validator\Constraints as Assert;

final class FlashcardSearchDefinition implements SearchableDefinitionInterface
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

        $config->addSortable('createdAt');
        $config->addSortable('due');
        $config->addSortable('id');

        $config->paginable();
    }
}
