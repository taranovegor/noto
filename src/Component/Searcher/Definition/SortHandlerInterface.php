<?php

namespace App\Component\Searcher\Definition;

use App\Component\Searcher\Context\SortContextInterface;
use App\Component\Searcher\Enum\SortDirection;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag]
interface SortHandlerInterface
{
    public function __invoke(SortContextInterface $context, SortDirection $direction): void;
}
