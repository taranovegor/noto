<?php

namespace App\Component\Searcher;

use App\Component\Searcher\Configurator\SearchConfigurator;
use App\Component\Searcher\Context\DoctrineFilterContext;
use App\Component\Searcher\Context\DoctrineSortContext;
use App\Component\Searcher\Definition\FilterHandlerInterface;
use App\Component\Searcher\Definition\SearchableDefinitionInterface;
use App\Component\Searcher\Definition\SortHandlerInterface;
use App\Component\Searcher\Dto\SearchableInterface;
use App\Component\Searcher\Enum\FilterOperator;
use App\Component\Searcher\Loader\SearchDefinitionLoader;
use App\Component\Searcher\Model\Pagination;
use App\Component\Searcher\Model\SearchCriteria;
use App\Component\Searcher\Model\SearchResult;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Doctrine ORM implementation of the search interface.
 *
 * Parses SearchableInterface DTOs, loads their SearchDefinition from the container,
 * and builds/executes DQL queries based on SearchCriteria.
 *
 * @template T
 *
 * @implements SearcherInterface<T>
 */
final readonly class DoctrineSearcher implements SearcherInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SearchDefinitionLoader $searchDefinitionLoader,
        #[AutowireLocator(FilterHandlerInterface::class)]
        private ContainerInterface $filterHandlers,
        #[AutowireLocator(SortHandlerInterface::class)]
        private ContainerInterface $sortHandlers,
    ) {
    }

    /**
     * @return SearchResult<T>
     */
    public function search(SearchableInterface $searchable): SearchResult
    {
        $definition = $this->searchDefinitionLoader->load($searchable->getSearchDefinitionClass());
        $configurator = new SearchConfigurator();
        $definition->configure($configurator);

        $qb = $this->entityManager
            ->getRepository($definition->getEntityClass())
            ->createQueryBuilder('e');

        $criteria = $this->buildCriteria($searchable, $definition, $configurator);

        if ($criteria->hasFilters()) {
            $this->applyFilters($qb, $criteria, $configurator);
        }

        if ($criteria->hasSorting()) {
            $this->applySorting($qb, $criteria, $configurator);
        }

        if (!$criteria->hasPagination()) {
            return new SearchResult($qb->getQuery()->getResult(), null);
        }

        $countQb = clone $qb;
        $this->removeOrderByParameters($countQb);
        $total = (int) $countQb
            ->select('COUNT(e)')
            ->resetDQLPart('orderBy')
            ->getQuery()
            ->getSingleScalarResult();

        $qb->setMaxResults($criteria->getLimit());
        $qb->setFirstResult($criteria->getOffset());

        return new SearchResult(
            $qb->getQuery()->getResult(),
            new Pagination($criteria->getLimit(), $criteria->getOffset(), $total),
        );
    }

    /**
     * Build SearchCriteria from DTO using SearchDefinition configuration.
     * Only includes fields explicitly allowed by the definition.
     */
    private function buildCriteria(SearchableInterface $searchable, SearchableDefinitionInterface $definition, SearchConfigurator $configurator): SearchCriteria
    {
        $filters = [];
        $sorting = [];
        $limit = null;
        $offset = 0;

        foreach ($searchable->getFilters() as $filterCondition) {
            $name = $filterCondition->name;

            if (!$configurator->isFilterAllowed($name)) {
                continue;
            }

            $propertyName = $configurator->getFilterDefinition($name)?->getProperty() ?? $name;
            $filters[$propertyName] = $filterCondition;
        }

        foreach ($searchable->getSorting() as $sortInstruction) {
            $name = $sortInstruction->name;

            if (!$configurator->isSortAllowed($name)) {
                continue;
            }

            $propertyName = $configurator->getSortDefinition($name)?->getProperty() ?? $name;
            $sorting[$propertyName] = $sortInstruction->direction;
        }

        if ($configurator->isPaginable()) {
            $paginationDetails = $searchable->getPagination();
            $limit = $paginationDetails->limit;
            $offset = $paginationDetails->offset;

            if (null !== $limit && $configurator->getMaxLimit() > 0 && $limit > $configurator->getMaxLimit()) {
                $limit = $configurator->getMaxLimit();
            }
        }

        return new SearchCriteria(
            $definition->getEntityClass(),
            $filters,
            $sorting,
            $limit,
            $offset,
        );
    }

    /**
     * Apply filter conditions to the query builder.
     */
    private function applyFilters(QueryBuilder $qb, SearchCriteria $criteria, SearchConfigurator $configurator): void
    {
        $parameterIndex = 0;
        $context = new DoctrineFilterContext('e', $qb);

        foreach ($criteria->getFilters() as $field => $filterCondition) {
            $paramName = 'filter_'.(++$parameterIndex);

            $filterDefinition = $configurator->getFilterDefinition($field);

            if ($filterDefinition?->getHandler()) {
                $handler = $this->resolveFilterHandler($filterDefinition->getHandler());
                $handler($context, $filterCondition->operator, $filterCondition->value);
            } else {
                $this->applyStandardFilter($qb, $field, $filterCondition->operator, $filterCondition->value, $paramName);
            }
        }
    }

    private function applyStandardFilter(QueryBuilder $qb, string $field, FilterOperator $operator, mixed $value, string $paramName): void
    {
        $expr = $qb->expr();

        if (FilterOperator::Eq === $operator) {
            $qb->andWhere($expr->eq("e.$field", ":$paramName"))->setParameter($paramName, $value);
        } elseif (FilterOperator::Neq === $operator) {
            $qb->andWhere($expr->neq("e.$field", ":$paramName"))->setParameter($paramName, $value);
        } elseif (FilterOperator::Gt === $operator) {
            $qb->andWhere($expr->gt("e.$field", ":$paramName"))->setParameter($paramName, $value);
        } elseif (FilterOperator::Gte === $operator) {
            $qb->andWhere($expr->gte("e.$field", ":$paramName"))->setParameter($paramName, $value);
        } elseif (FilterOperator::Lt === $operator) {
            $qb->andWhere($expr->lt("e.$field", ":$paramName"))->setParameter($paramName, $value);
        } elseif (FilterOperator::Lte === $operator) {
            $qb->andWhere($expr->lte("e.$field", ":$paramName"))->setParameter($paramName, $value);
        } elseif (FilterOperator::In === $operator) {
            $qb->andWhere($expr->in("e.$field", ":$paramName"))->setParameter($paramName, (array) $value);
        } elseif (FilterOperator::NotIn === $operator) {
            $qb->andWhere($expr->notIn("e.$field", ":$paramName"))->setParameter($paramName, (array) $value);
        } elseif (FilterOperator::Like === $operator) {
            $qb->andWhere($expr->like("e.$field", ":$paramName"))->setParameter($paramName, "%$value%");
        } else {
            throw new \LogicException(sprintf('Unsupported filter operator: %s', $operator->name));
        }
    }

    /**
     * Apply sorting to the query builder.
     */
    private function applySorting(QueryBuilder $qb, SearchCriteria $criteria, SearchConfigurator $configurator): void
    {
        foreach ($criteria->getSorting() as $field => $direction) {
            $sortDefinition = $configurator->getSortDefinition($field);

            if ($sortDefinition?->getHandler()) {
                $handler = $this->resolveSortHandler($sortDefinition->getHandler());
                $handler(new DoctrineSortContext('e', $qb), $direction);
                continue;
            }

            $qb->addOrderBy("e.$field", strtoupper($direction->value));
        }
    }

    /**
     * Remove parameters that are referenced in ORDER BY clause.
     * Call before resetDQLPart('orderBy') to avoid "Too many parameters" error.
     */
    private function removeOrderByParameters(QueryBuilder $qb): void
    {
        $orderByParts = $qb->getDQLPart('orderBy');
        if (empty($orderByParts)) {
            return;
        }

        $orderByString = implode(', ', array_map('strval', $orderByParts));

        foreach ($qb->getParameters() as $parameter) {
            if (str_contains($orderByString, ':'.$parameter->getName())) {
                $qb->getParameters()->removeElement($parameter);
            }
        }
    }

    /**
     * Resolve a filter handler (either a closure or a service from the filter handler locator).
     */
    private function resolveFilterHandler(string|callable $service): callable
    {
        if (is_callable($service) && !is_string($service)) {
            return $service;
        }

        return $this->filterHandlers->get($service);
    }

    /**
     * Resolve a sort handler (either a closure or a service from the sort handler locator).
     */
    private function resolveSortHandler(string|callable $service): callable
    {
        if (is_callable($service) && !is_string($service)) {
            return $service;
        }

        return $this->sortHandlers->get($service);
    }
}
