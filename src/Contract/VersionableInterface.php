<?php

namespace App\Contract;

/**
 * Entity with a version number that grows on every update.
 */
interface VersionableInterface
{
    public function getVersion(): int;
}
