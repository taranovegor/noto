<?php

namespace App\Component\Git;

/**
 * Reduces the SSH, HTTPS and scp-like forms of a git remote URL to one key.
 */
final class RemoteUrlNormalizer
{
    /**
     * Returns the lowercased "host/path" key without scheme, user, port and ".git" suffix,
     * e.g. "git@github.com:ns/name.git" and "https://github.com/ns/name" both give
     * "github.com/ns/name". Returns null if the string is not a git remote URL.
     */
    public function normalize(string $url): ?string
    {
        $url = trim($url);

        if (1 === preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $host = parse_url($url, PHP_URL_HOST);
            $path = parse_url($url, PHP_URL_PATH);
        } elseif (1 === preg_match('#^(?:[^@/\s]+@)?([^:/\s]+):([^\s]+)$#', $url, $matches)) {
            [, $host, $path] = $matches;
        } else {
            return null;
        }

        if (!is_string($host) || !is_string($path) || '' === $host || preg_match('#\s#', $path)) {
            return null;
        }

        $path = trim($path, '/');
        if (str_ends_with(strtolower($path), '.git')) {
            $path = rtrim(substr($path, 0, -4), '/');
        }

        if ('' === $path) {
            return null;
        }

        return strtolower($host.'/'.$path);
    }
}
