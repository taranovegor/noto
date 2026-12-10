<?php

namespace App\Tests\Fixtures\Searcher;

use App\Component\Searcher\Configurator\SearchConfigurator;
use App\Component\Searcher\Definition\SearchableDefinitionInterface;
use App\Component\Searcher\Enum\FilterOperator;
use App\Entity\Task;
use App\Service\Embedding\EmbeddingVectorFilterHandler;
use App\Service\Embedding\FilterInputVectorizer;
use App\Service\Task\TaskCompletedSortHandler;

/**
 * Test-only definition with a plain enum filter, so generic searcher tests do not depend on what the task API exposes.
 */
final class TaskPrioritySearchDefinition implements SearchableDefinitionInterface
{
    public function getEntityClass(): string
    {
        return Task::class;
    }

    public function configure(SearchConfigurator $config): void
    {
        $config->addFilter('query', [FilterOperator::Like])
            ->setInputTransformer(FilterInputVectorizer::class)
            ->setHandler(EmbeddingVectorFilterHandler::class);
        $config->addFilter('priority', [FilterOperator::Eq, FilterOperator::Neq, FilterOperator::In, FilterOperator::NotIn]);
        $config->addFilter('name', [FilterOperator::Like]);
        $config->addFilter('projectId', [FilterOperator::Eq])->setProperty('project');

        $config->addSortable('completed')->setHandler(TaskCompletedSortHandler::class);
        $config->addSortable('updatedAt');
        $config->addSortable('createdAt');
        $config->addSortable('id');

        $config->paginable();
    }
}
