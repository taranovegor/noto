<?php

namespace App\Component\Searcher\Definition;

final class SortDefinition extends AbstractDefinition
{
    private \Closure|string|null $handler = null;

    public function getHandler(): \Closure|string|null
    {
        return $this->handler;
    }

    public function setHandler(string|\Closure $handler): self
    {
        $this->handler = $handler;

        return $this;
    }
}
