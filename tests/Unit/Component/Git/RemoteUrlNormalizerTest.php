<?php

namespace App\Tests\Unit\Component\Git;

use App\Component\Git\RemoteUrlNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RemoteUrlNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validUrls(): iterable
    {
        yield 'scp-like with .git' => ['git@github.com:acme/backend.git', 'github.com/acme/backend'];
        yield 'scp-like without .git' => ['git@github.com:acme/backend', 'github.com/acme/backend'];
        yield 'scp-like without user' => ['github.com:acme/backend.git', 'github.com/acme/backend'];
        yield 'https' => ['https://github.com/acme/backend', 'github.com/acme/backend'];
        yield 'https with .git and slash' => ['https://github.com/acme/backend.git/', 'github.com/acme/backend'];
        yield 'https with user' => ['https://user@github.com/acme/backend.git', 'github.com/acme/backend'];
        yield 'ssh with port' => ['ssh://git@gitlab.example.com:2222/group/sub/repo.git', 'gitlab.example.com/group/sub/repo'];
        yield 'mixed case' => ['git@GitHub.com:Acme/Backend.GIT', 'github.com/acme/backend'];
        yield 'surrounding spaces' => ['  https://github.com/acme/backend  ', 'github.com/acme/backend'];
    }

    #[DataProvider('validUrls')]
    public function testNormalizeReturnsHostAndPath(string $url, string $expected): void
    {
        $this->assertSame($expected, new RemoteUrlNormalizer()->normalize($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUrls(): iterable
    {
        yield 'empty' => [''];
        yield 'plain word' => ['backend'];
        yield 'host without path' => ['https://github.com'];
        yield 'only .git path' => ['git@github.com:.git'];
        yield 'path with space' => ['git@github.com:acme/back end.git'];
    }

    #[DataProvider('invalidUrls')]
    public function testNormalizeReturnsNullForInvalidUrl(string $url): void
    {
        $this->assertNull(new RemoteUrlNormalizer()->normalize($url));
    }
}
