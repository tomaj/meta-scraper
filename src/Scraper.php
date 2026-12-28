<?php

declare(strict_types=1);

namespace Tomaj\Scraper;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\TransferStats;
use Tomaj\Scraper\Exception\FetchException;
use Tomaj\Scraper\Parser\ParserInterface;

/**
 * Runs parsers over an HTML document and merges their results.
 *
 * GuzzleOptions lists the Guzzle options the scraper accepts (typed the same for Guzzle 7 and 8). For anything else
 * (handler stack, cookies, auth, ...) configure a Guzzle client yourself and pass it as $httpClient.
 *
 * @phpstan-type GuzzleOptions array{
 *     connect_timeout?: int|float,
 *     timeout?: int|float,
 *     read_timeout?: int|float,
 *     headers?: array<string, string|non-empty-list<string>>,
 *     proxy?: string|array{http?: string, https?: string, no?: list<string>},
 *     allow_redirects?: bool|array{max?: int, strict?: bool, referer?: bool, protocols?: non-empty-list<string>, track_redirects?: bool},
 *     verify?: bool|string,
 *     http_errors?: bool,
 *     decode_content?: bool|string,
 *     force_ip_resolve?: string,
 *     version?: string|float
 * }
 */
final class Scraper
{
    private const array DEFAULT_OPTIONS = [
        'connect_timeout' => 5,
        'headers' => [
            'User-Agent' => 'Tomaj\Scraper',
        ],
    ];

    private readonly ClientInterface $httpClient;

    /** @var GuzzleOptions */
    private readonly array $requestOptions;

    private string $body = '';

    /**
     * @param GuzzleOptions $guzzleOptions Without $httpClient: configuration of the Guzzle client the scraper creates,
     *                                     merged over the defaults (5 s connect timeout, "Tomaj\Scraper" User-Agent).
     *                                     With $httpClient: request options sent with every request.
     * @param ClientInterface|null $httpClient Your own configured Guzzle client (defaults are not applied to it).
     */
    public function __construct(array $guzzleOptions = [], ?ClientInterface $httpClient = null)
    {
        if ($httpClient instanceof ClientInterface) {
            $this->httpClient = $httpClient;
            $this->requestOptions = $guzzleOptions;
        } else {
            $this->httpClient = new Client(array_merge(self::DEFAULT_OPTIONS, $guzzleOptions));
            $this->requestOptions = [];
        }
    }

    /**
     * Downloads the page with a GET request and parses it.
     *
     * Do not pass untrusted URLs without SSRF protection (see the security notes in the documentation).
     *
     * @param array<ParserInterface> $parsers
     * @throws FetchException when the request fails or the server responds with 4xx/5xx
     */
    public function parseUrl(string $url, array $parsers): Meta
    {
        $requestOptions = $this->requestOptions;
        $effectiveUrl = $url;
        // @phpstan-ignore-next-line ("on_stats" is not part of GuzzleOptions, but a caller may pass it at runtime)
        if ($this->httpClient instanceof Client && !array_key_exists('on_stats', $requestOptions)) {
            // PSR-7 responses do not expose the final URI after redirects; on_stats does.
            $requestOptions['on_stats'] = static function (TransferStats $stats) use (&$effectiveUrl): void {
                $effectiveUrl = (string) $stats->getEffectiveUri();
            };
        }

        try {
            $response = $this->httpClient->request('GET', $url, $requestOptions);
        } catch (GuzzleException $e) {
            throw new FetchException($url, $e);
        }

        $this->body = (string) $response->getBody();

        return $this->parse($this->body, $parsers, $effectiveUrl);
    }

    /**
     * Runs the parsers in order; a value found by an earlier parser is kept.
     *
     * When $baseUrl is given, relative og:image and og:url values (from any parser) are resolved against it,
     * honouring a <base href> in the document. Without a base URL the values are left as written.
     * Only http/https results are substituted; values with another scheme are left as written.
     *
     * @param array<ParserInterface> $parsers
     */
    public function parse(string $content, array $parsers, ?string $baseUrl = null): Meta
    {
        $meta = new Meta();
        foreach ($parsers as $parser) {
            $meta->merge($parser->parse($content));
        }

        $this->resolveUrls($meta, $content, $baseUrl);

        return $meta;
    }

    private function resolveUrls(Meta $meta, string $content, ?string $baseUrl): void
    {
        $base = $this->effectiveBase($content, $baseUrl);
        if ($base === null) {
            return;
        }

        $ogImage = $meta->getOgImage();
        if ($ogImage !== null && $ogImage !== '') {
            $resolved = UrlResolver::resolve($base, $ogImage);
            if ($resolved !== null && UrlResolver::isHttp($resolved)) {
                $meta->setOgImage($resolved);
            }
        }

        $ogUrl = $meta->getOgUrl();
        if ($ogUrl !== null && $ogUrl !== '') {
            $resolved = UrlResolver::resolve($base, $ogUrl);
            if ($resolved !== null && UrlResolver::isHttp($resolved)) {
                $meta->setOgUrl($resolved);
            }
        }
    }

    /**
     * The <base href> of the document, resolved against $baseUrl, wins over $baseUrl itself.
     * Returns null when neither gives an http/https base to resolve against.
     */
    private function effectiveBase(string $content, ?string $baseUrl): ?string
    {
        $baseHref = $this->baseHref($content);
        if ($baseHref !== null && $baseHref !== '') {
            if ($baseUrl !== null && $baseUrl !== '') {
                $resolved = UrlResolver::resolve($baseUrl, $baseHref);
                if ($resolved !== null && UrlResolver::isHttp($resolved)) {
                    return $resolved;
                }
            } elseif (UrlResolver::isHttp($baseHref)) {
                return $baseHref;
            }
        }

        return $baseUrl !== null && $baseUrl !== '' && UrlResolver::isHttp($baseUrl) ? $baseUrl : null;
    }

    private function baseHref(string $content): ?string
    {
        if (preg_match('/<base\b[^>]*?\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $content, $matches) !== 1) {
            return null;
        }

        return $matches[2] ?? $matches[1];
    }

    /**
     * The body downloaded by the last parseUrl() call ('' before the first call).
     */
    public function getBody(): string
    {
        return $this->body;
    }
}
