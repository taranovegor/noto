<?php

namespace App\Component\IfMatch\Attribute;

/**
 * Binds a nullable int controller argument to the record version from the If-Match header.
 * The argument is null when the request has no If-Match header.
 *
 * Usage:
 *   public function update(#[MapIfMatchVersion] ?int $version): Response
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final readonly class MapIfMatchVersion
{
}
