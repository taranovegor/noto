<?php

namespace App\Component\Searcher\Configurator;

use App\Component\Searcher\Definition\FilterDefinition;
use App\Component\Searcher\Definition\SortDefinition;
use App\Component\Searcher\Enum\OperatorInterface;

/**
 * Declares the filters, sorts, and pagination a SearchDefinition allows.
 * Field names follow AbstractDefinition: `name` (API) vs `property` (DB).
 */
class SearchConfigurator
{
    /** @var array<string, FilterDefinition> */
    private array $filterDefinitions = [];

    /** @var array<string, SortDefinition> */
    private array $sortDefinitions = [];

    private bool $paginable = false;

    private bool $limitable = false;

    /** Maximum records per request (0 = unlimited). */
    private int $maxLimit = 100;

    private int $defaultLimit = 20;

    /**
     * @param array<OperatorInterface> $operators
     */
    public function addFilter(string $name, array $operators = []): FilterDefinition
    {
        $definition = new FilterDefinition($name, $operators);
        $this->filterDefinitions[$name] = $definition;

        return $definition;
    }

    public function addSortable(string $name): SortDefinition
    {
        $definition = new SortDefinition($name);
        $this->sortDefinitions[$name] = $definition;

        return $definition;
    }

    /**
     * Pagination is opt-in: without it the search returns a plain list, no COUNT.
     */
    public function paginable(int $maxLimit = 100, int $defaultLimit = 20): self
    {
        $this->paginable = true;
        $this->maxLimit = $maxLimit;
        $this->defaultLimit = $defaultLimit;

        return $this;
    }

    /**
     * Like paginable(), but bounded without a COUNT and without pagination metadata.
     * Intended for server-driven slicing: the client's limit/offset are not advertised
     * in OpenAPI and are typically overridden by the caller (see ReviewQueueBuilder).
     */
    public function limitable(int $maxLimit = 100, int $defaultLimit = 20): self
    {
        $this->limitable = true;
        $this->maxLimit = $maxLimit;
        $this->defaultLimit = $defaultLimit;

        return $this;
    }

    public function isPaginable(): bool
    {
        return $this->paginable;
    }

    public function isLimitable(): bool
    {
        return $this->limitable;
    }

    public function isFilterAllowed(string $name): bool
    {
        return isset($this->filterDefinitions[$name]);
    }

    public function isSortAllowed(string $name): bool
    {
        return isset($this->sortDefinitions[$name]);
    }

    public function getFilterDefinition(string $name): ?FilterDefinition
    {
        return $this->filterDefinitions[$name] ?? null;
    }

    public function getSortDefinition(string $name): ?SortDefinition
    {
        return $this->sortDefinitions[$name] ?? null;
    }

    /** @return array<string, FilterDefinition> */
    public function getFilterDefinitions(): array
    {
        return $this->filterDefinitions;
    }

    /** @return array<string, SortDefinition> */
    public function getSortDefinitions(): array
    {
        return $this->sortDefinitions;
    }

    public function getMaxLimit(): int
    {
        return $this->maxLimit;
    }

    public function getDefaultLimit(): int
    {
        return $this->defaultLimit;
    }
}
