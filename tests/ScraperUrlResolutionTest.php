<?php

declare(strict_types=1);

namespace Tomaj\Scraper\Test;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Tomaj\Scraper\Parser\OgParser;
use Tomaj\Scraper\Parser\SchemaParser;
use Tomaj\Scraper\Scraper;

final class ScraperUrlResolutionTest extends TestCase
{
    private const string PAGE = '<html><head>'
        . '<meta property="og:image" content="/img/a.jpg">'
        . '<meta property="og:url" content="../article">'
        . '</head></html>';

    public function testParseResolvesRelativeOgValuesAgainstTheBaseUrl(): void
    {
        $meta = (new Scraper())->parse(self::PAGE, [new OgParser()], 'https://example.com/blog/post/');

        self::assertSame('https://example.com/img/a.jpg', $meta->getOgImage());
        self::assertSame('https://example.com/blog/article', $meta->getOgUrl());
    }

    public function testParseResolvesProtocolRelativeAndRelativePaths(): void
    {
        $page = '<html><head>'
            . '<meta property="og:image" content="//cdn.example.com/a.jpg">'
            . '<meta property="og:url" content="other?x=1#frag">'
            . '</head></html>';

        $meta = (new Scraper())->parse($page, [new OgParser()], 'http://example.com/dir/page.html');

        self::assertSame('http://cdn.example.com/a.jpg', $meta->getOgImage());
        self::assertSame('http://example.com/dir/other?x=1#frag', $meta->getOgUrl());
    }

    public function testParseHonoursBaseHrefOverThePageUrl(): void
    {
        $page = '<html><head><base href="https://static.example.com/assets/">'
            . '<meta property="og:image" content="a.jpg">'
            . '<meta property="og:url" content="page">'
            . '</head></html>';

        $meta = (new Scraper())->parse($page, [new OgParser()], 'https://example.com/blog/post/');

        self::assertSame('https://static.example.com/assets/a.jpg', $meta->getOgImage());
        self::assertSame('https://static.example.com/assets/page', $meta->getOgUrl());
    }

    public function testParseResolvesRelativeBaseHrefAgainstThePageUrl(): void
    {
        $page = '<html><head><base href="/assets/">'
            . '<meta property="og:image" content="a.jpg">'
            . '</head></html>';

        $meta = (new Scraper())->parse($page, [new OgParser()], 'https://example.com/blog/post/');

        self::assertSame('https://example.com/assets/a.jpg', $meta->getOgImage());
    }

    public function testParseWithoutBaseUrlLeavesValuesAsWritten(): void
    {
        $meta = (new Scraper())->parse(self::PAGE, [new OgParser()]);

        self::assertSame('/img/a.jpg', $meta->getOgImage());
        self::assertSame('../article', $meta->getOgUrl());
    }

    public function testParseLeavesAbsoluteAndNonHttpValuesAsWritten(): void
    {
        $page = '<html><head>'
            . '<meta property="og:image" content="https://cdn.example.com/a.jpg">'
            . '<meta property="og:url" content="javascript:alert(1)">'
            . '</head></html>';

        $meta = (new Scraper())->parse($page, [new OgParser()], 'https://example.com/blog/');

        self::assertSame('https://cdn.example.com/a.jpg', $meta->getOgImage());
        self::assertSame('javascript:alert(1)', $meta->getOgUrl());
    }

    public function testParseResolvesJsonLdImageAndUrl(): void
    {
        $page = '<html><head><script type="application/ld+json">'
            . '{"@context":"https://schema.org","@type":"Article","headline":"H",'
            . '"image":"/img/a.jpg","url":"../article"}'
            . '</script></head></html>';

        $meta = (new Scraper())->parse($page, [new SchemaParser()], 'https://example.com/blog/post/');

        self::assertSame('https://example.com/img/a.jpg', $meta->getOgImage());
        self::assertSame('https://example.com/blog/article', $meta->getOgUrl());
    }

    public function testParseUrlResolvesAgainstTheFetchedUrl(): void
    {
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, [], self::PAGE),
        ]))]);

        $meta = (new Scraper([], $client))->parseUrl('https://example.com/blog/post/', [new OgParser()]);

        self::assertSame('https://example.com/img/a.jpg', $meta->getOgImage());
        self::assertSame('https://example.com/blog/article', $meta->getOgUrl());
    }

    public function testParseUrlResolvesAgainstTheFinalRedirectTarget(): void
    {
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(302, ['Location' => 'https://example.com/blog/final/post/']),
            new Response(200, [], self::PAGE),
        ]))]);

        $meta = (new Scraper([], $client))->parseUrl('https://example.com/other/', [new OgParser()]);

        self::assertSame('https://example.com/img/a.jpg', $meta->getOgImage());
        self::assertSame('https://example.com/blog/final/article', $meta->getOgUrl());
    }
}
