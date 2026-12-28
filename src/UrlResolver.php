<?php

declare(strict_types=1);

namespace Tomaj\Scraper;

/**
 * Resolves a URI reference against a base URI, following RFC 3986 section 5.2.
 *
 * Only the http/https handling needed by the scraper is required of the base: it must have a scheme
 * and an authority. A reference with its own scheme is returned with dot segments removed from its path.
 */
final class UrlResolver
{
    public static function resolve(string $base, string $reference): ?string
    {
        $baseParts = parse_url($base);
        if ($baseParts === false || !isset($baseParts['scheme'], $baseParts['host']) || $baseParts['scheme'] === '' || $baseParts['host'] === '') {
            return null;
        }

        if ($reference === '') {
            return self::build($baseParts['scheme'], self::authority($baseParts), $baseParts['path'] ?? '', $baseParts['query'] ?? null, null);
        }

        // a reference with a scheme is absolute: only its path needs dot-segment removal
        if (preg_match('/^[A-Za-z][A-Za-z0-9+.-]*:/', $reference) === 1) {
            $parts = parse_url($reference);
            if ($parts === false) {
                return $reference;
            }

            return self::build(
                $parts['scheme'] ?? '',
                isset($parts['host']) ? self::authority($parts) : null,
                self::removeDotSegments($parts['path'] ?? ''),
                $parts['query'] ?? null,
                $parts['fragment'] ?? null,
            );
        }

        $parts = parse_url($reference);
        if ($parts === false) {
            return null;
        }

        if (isset($parts['host'])) {
            return self::build(
                $baseParts['scheme'],
                self::authority($parts),
                self::removeDotSegments($parts['path'] ?? ''),
                $parts['query'] ?? null,
                $parts['fragment'] ?? null,
            );
        }

        if (isset($parts['path']) && $parts['path'] !== '') {
            $path = str_starts_with($parts['path'], '/')
                ? self::removeDotSegments($parts['path'])
                : self::removeDotSegments(self::merge($baseParts, $parts['path']));

            return self::build($baseParts['scheme'], self::authority($baseParts), $path, $parts['query'] ?? null, $parts['fragment'] ?? null);
        }

        // an empty path inherits the base path; the query is replaced only when the reference has one
        return self::build(
            $baseParts['scheme'],
            self::authority($baseParts),
            $baseParts['path'] ?? '',
            array_key_exists('query', $parts) ? $parts['query'] : ($baseParts['query'] ?? null),
            $parts['fragment'] ?? null,
        );
    }

    public static function isHttp(string $url): bool
    {
        $parts = parse_url($url);

        return $parts !== false
            && isset($parts['scheme'], $parts['host'])
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && $parts['host'] !== '';
    }

    /**
     * @param array<string, mixed> $parts
     */
    private static function authority(array $parts): ?string
    {
        if (!isset($parts['host']) || !is_string($parts['host'])) {
            return null;
        }

        $authority = '';
        if (isset($parts['user']) && is_string($parts['user'])) {
            $authority .= $parts['user'];
            if (isset($parts['pass']) && is_string($parts['pass'])) {
                $authority .= ':' . $parts['pass'];
            }
            $authority .= '@';
        }
        $authority .= $parts['host'];
        if (isset($parts['port']) && is_int($parts['port'])) {
            $authority .= ':' . $parts['port'];
        }

        return $authority;
    }

    /**
     * @param array<string, mixed> $baseParts
     */
    private static function merge(array $baseParts, string $referencePath): string
    {
        $basePath = isset($baseParts['path']) && is_string($baseParts['path']) ? $baseParts['path'] : '';
        if ($basePath === '') {
            return '/' . $referencePath;
        }

        $lastSlash = strrpos($basePath, '/');

        return $lastSlash === false ? $referencePath : substr($basePath, 0, $lastSlash + 1) . $referencePath;
    }

    private static function build(string $scheme, ?string $authority, string $path, ?string $query, ?string $fragment): string
    {
        $url = $scheme . ':';
        if ($authority !== null) {
            $url .= '//' . $authority;
        }
        $url .= $path;
        if ($query !== null) {
            $url .= '?' . $query;
        }
        if ($fragment !== null) {
            $url .= '#' . $fragment;
        }

        return $url;
    }

    /**
     * RFC 3986 section 5.2.4: remove "." and ".." segments from a path.
     */
    private static function removeDotSegments(string $path): string
    {
        $input = $path;
        $output = '';

        while ($input !== '') {
            if (str_starts_with($input, '../')) {
                $input = substr($input, 3);
            } elseif (str_starts_with($input, './')) {
                $input = substr($input, 2);
            } elseif (str_starts_with($input, '/./')) {
                $input = '/' . substr($input, 3);
            } elseif ($input === '/.') {
                $input = '/';
            } elseif (str_starts_with($input, '/../')) {
                $input = '/' . substr($input, 4);
                $output = self::removeLastSegment($output);
            } elseif ($input === '/..') {
                $input = '/';
                $output = self::removeLastSegment($output);
            } elseif ($input === '.' || $input === '..') {
                $input = '';
            } else {
                $start = $input[0] === '/' ? 1 : 0;
                $nextSlash = strpos($input, '/', $start);
                if ($nextSlash === false) {
                    $output .= $input;
                    $input = '';
                } else {
                    $output .= substr($input, 0, $nextSlash);
                    $input = substr($input, $nextSlash);
                }
            }
        }

        return $output;
    }

    private static function removeLastSegment(string $output): string
    {
        $lastSlash = strrpos($output, '/');

        return $lastSlash === false ? '' : substr($output, 0, $lastSlash);
    }
}
