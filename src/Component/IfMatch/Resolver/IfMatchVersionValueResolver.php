<?php

namespace App\Component\IfMatch\Resolver;

use App\Component\IfMatch\Attribute\MapIfMatchVersion;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Resolves an argument marked with #[MapIfMatchVersion] from the If-Match header.
 *
 * The header holds one strong entity tag with the record version: `"3"`. No header and
 * `*` (any current record) both give null: they name no version. A weak tag never
 * matches under If-Match, and a list of tags names no single version: both are refused.
 */
final class IfMatchVersionValueResolver implements ValueResolverInterface
{
    /** @return iterable<?int> */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ([] === $argument->getAttributesOfType(MapIfMatchVersion::class)) {
            return [];
        }

        $header = trim($request->headers->get('If-Match') ?? '');
        if ('' === $header || '*' === $header) {
            return [null];
        }

        if (1 !== preg_match('/^"(\d+)"$/', $header, $matches)) {
            throw new BadRequestHttpException('If-Match must hold one quoted record version, for example "3".');
        }

        return [(int) $matches[1]];
    }
}
