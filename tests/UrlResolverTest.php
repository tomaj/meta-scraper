<?php

declare(strict_types=1);

namespace Tomaj\Scraper\Test;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\Scraper\UrlResolver;

final class UrlResolverTest extends TestCase
{
    /**
     * RFC 3986 section 5.4.1 (normal) and 5.4.2 (abnormal) examples,
     * against the base "http://a/b/c/d;p?q".
     *
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function rfc3986Examples(): iterable
    {
        yield 'g:h' => ['g:h', 'g:h'];
        yield './g' => ['./g', 'http://a/b/c/g'];
        yield 'g/' => ['g/', 'http://a/b/c/g/'];
        yield '/g' => ['/g', 'http://a/g'];
        yield '//g' => ['//g', 'http://g'];
        yield '?y' => ['?y', 'http://a/b/c/d;p?y'];
        yield 'g?y' => ['g?y', 'http://a/b/c/g?y'];
        yield 'g#s' => ['g#s', 'http://a/b/c/g#s'];
        yield 'g?y#s' => ['g?y#s', 'http://a/b/c/g?y#s'];
        yield ';x' => [';x', 'http://a/b/c/;x'];
        yield 'g;x' => ['g;x', 'http://a/b/c/g;x'];
        yield 'g;x?y#s' => ['g;x?y#s', 'http://a/b/c/g;x?y#s'];
        yield 'empty' => ['', 'http://a/b/c/d;p?q'];
        yield '.' => ['.', 'http://a/b/c/'];
        yield './' => ['./', 'http://a/b/c/'];
        yield '..' => ['..', 'http://a/b/'];
        yield '../' => ['../', 'http://a/b/'];
        yield '../g' => ['../g', 'http://a/b/g'];
        yield '../..' => ['../..', 'http://a/'];
        yield '../../' => ['../../', 'http://a/'];
        yield '../../g' => ['../../g', 'http://a/g'];
        yield '../../../g' => ['../../../g', 'http://a/g'];
        yield '/../g' => ['/../g', 'http://a/g'];
        yield 'g.' => ['g.', 'http://a/b/c/g.'];
        yield '.g' => ['.g', 'http://a/b/c/.g'];
        yield 'g..' => ['g..', 'http://a/b/c/g..'];
        yield '..g' => ['..g', 'http://a/b/c/..g'];
        yield './../g' => ['./../g', 'http://a/b/g'];
        yield './g/.' => ['./g/.', 'http://a/b/c/g/'];
        yield 'g/./h' => ['g/./h', 'http://a/b/c/g/h'];
        yield 'g/../h' => ['g/../h', 'http://a/b/c/h'];
        yield 'g;x=1/./y' => ['g;x=1/./y', 'http://a/b/c/g;x=1/y'];
        yield 'g;x=1/../y' => ['g;x=1/../y', 'http://a/b/c/y'];
        // RFC 3986 5.4.1 lists "http:g" as "http:g" (strict) / "http://a/b/c/g" (non-strict);
        // the resolver keeps the reference's own scheme, so the strict form applies.
        yield 'http:g' => ['http:g', 'http:g'];
    }

    #[DataProvider('rfc3986Examples')]
    public function testResolveFollowsRfc3986(string $reference, string $expected): void
    {
        self::assertSame($expected, UrlResolver::resolve('http://a/b/c/d;p?q', $reference));
    }

    public function testResolveRejectsABaseWithoutSchemeAndAuthority(): void
    {
        self::assertNull(UrlResolver::resolve('/relative/base', 'g'));
        self::assertNull(UrlResolver::resolve('https:///no-host', 'g'));
    }

    public function testIsHttp(): void
    {
        self::assertTrue(UrlResolver::isHttp('https://example.com/a.jpg'));
        self::assertFalse(UrlResolver::isHttp('javascript:alert(1)'));
        self::assertFalse(UrlResolver::isHttp('data:image/png;base64,x'));
        self::assertFalse(UrlResolver::isHttp('/img/a.jpg'));
    }
}
