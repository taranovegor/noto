<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

trait HasVersionTrait
{
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    public private(set) int $version = 1;

    public function getVersion(): int
    {
        return $this->version;
    }
}
