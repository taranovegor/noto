<?php

namespace App\Tests\Unit\Component\IfMatch;

use App\Component\IfMatch\Attribute\MapIfMatchVersion;
use App\Component\IfMatch\Resolver\IfMatchVersionValueResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class IfMatchVersionValueResolverTest extends TestCase
{
    private function resolve(?string $header, bool $marked = true): array
    {
        $request = new Request();
        if (null !== $header) {
            $request->headers->set('If-Match', $header);
        }
        $argument = new ArgumentMetadata('version', 'int', false, false, null, true, $marked ? [new MapIfMatchVersion()] : []);

        return [...(new IfMatchVersionValueResolver())->resolve($request, $argument)];
    }

    public function testReadsQuotedVersion(): void
    {
        $this->assertSame([3], $this->resolve('"3"'));
        $this->assertSame([12], $this->resolve(' "12" '));
    }

    public function testNoHeaderOrAnyRecordGivesNoVersion(): void
    {
        $this->assertSame([null], $this->resolve(null));
        $this->assertSame([null], $this->resolve(''));
        $this->assertSame([null], $this->resolve('*'));
    }

    public function testSkipsArgumentsWithoutTheAttribute(): void
    {
        $this->assertSame([], $this->resolve('"3"', false));
    }

    /** @return iterable<string, array{string}> */
    public static function refusedHeaders(): iterable
    {
        yield 'bare number' => ['3'];
        yield 'weak tag' => ['W/"3"'];
        yield 'open quote' => ['"3'];
        yield 'close quote' => ['3"'];
        yield 'list' => ['"3", "4"'];
        yield 'not a number' => ['"abc"'];
    }

    #[DataProvider('refusedHeaders')]
    public function testRefusesOtherValues(string $header): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->resolve($header);
    }
}
