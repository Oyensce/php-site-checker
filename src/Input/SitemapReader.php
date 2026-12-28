<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Input;

use CurlHandle;
use InvalidArgumentException;
use Oyensce\SiteChecker\Http\PrivateNetworkGuard;
use Oyensce\SiteChecker\Http\ProxyResolver;
use XMLReader;

/**
 * Reads page URLs from a sitemap.xml file or URL, following a sitemap
 * index one level deep. Limits keep a hostile or broken sitemap from
 * turning one run into an unbounded crawl.
 */
final class SitemapReader
{
    private const MAX_SITEMAP_BYTES = 10485760;
    private const MAX_CHILD_SITEMAPS = 100;

    public function __construct(
        private readonly ProxyResolver $proxyResolver = new ProxyResolver(),
        private readonly PrivateNetworkGuard $privateNetworkGuard = new PrivateNetworkGuard(),
    ) {}

    /**
     * @return list<string>
     */
    public function read(string $source, int $maxUrls, bool $shouldBlockPrivateNetworks = false): array
    {
        $urls = [];
        $seenUrls = [];
        $this->readInto($source, $maxUrls, $shouldBlockPrivateNetworks, true, $urls, $seenUrls);
        if ($urls === []) {
            throw new InvalidArgumentException("No page URLs found in sitemap '{$source}'.");
        }

        return $urls;
    }

    /**
     * @param list<string> $urls
     * @param array<string, bool> $seenUrls
     */
    private function readInto(
        string $source,
        int $maxUrls,
        bool $shouldBlockPrivateNetworks,
        bool $isTopLevel,
        array &$urls,
        array &$seenUrls,
    ): void {
        $xml = $this->loadXml($source, $shouldBlockPrivateNetworks);
        [$rootName, $locations] = $this->parseLocations($xml, $source);

        if ($rootName === 'sitemapindex') {
            if (!$isTopLevel) {
                throw new InvalidArgumentException(
                    "Sitemap index inside another index is not supported: '{$source}'.",
                );
            }
            if (count($locations) > self::MAX_CHILD_SITEMAPS) {
                throw new InvalidArgumentException(
                    'Sitemap index lists more than ' . self::MAX_CHILD_SITEMAPS . ' child sitemaps.',
                );
            }
            foreach ($locations as $childLocation) {
                if (count($urls) >= $maxUrls) {
                    break;
                }
                $this->readInto(
                    $this->resolveChildSource($source, $childLocation),
                    $maxUrls,
                    $shouldBlockPrivateNetworks,
                    false,
                    $urls,
                    $seenUrls,
                );
            }

            return;
        }

        foreach ($locations as $location) {
            if (count($urls) >= $maxUrls) {
                return;
            }
            if (!isset($seenUrls[$location])) {
                $seenUrls[$location] = true;
                $urls[] = $location;
            }
        }
    }

    private function loadXml(string $source, bool $shouldBlockPrivateNetworks): string
    {
        if (preg_match('#^https?://#i', $source) === 1) {
            if ($shouldBlockPrivateNetworks && $this->privateNetworkGuard->isBlockedUrl($source)) {
                throw new InvalidArgumentException(
                    'Blocked by --block-private-networks: sitemap host is on a private network.',
                );
            }
            $contents = $this->fetchUrl($source, $shouldBlockPrivateNetworks);
        } else {
            if (is_dir($source) || !is_readable($source)) {
                throw new InvalidArgumentException(
                    "Cannot read sitemap file '{$source}'. Check the path given to --sitemap.",
                );
            }
            $contents = file_get_contents($source);
            if ($contents === false) {
                throw new InvalidArgumentException("Cannot read sitemap file '{$source}'.");
            }
        }
        if (str_starts_with($contents, "\x1F\x8B")) {
            $decoded = gzdecode($contents);
            if ($decoded === false) {
                throw new InvalidArgumentException("Sitemap '{$source}' is not valid gzip data.");
            }
            $contents = $decoded;
        }
        if (strlen($contents) > self::MAX_SITEMAP_BYTES) {
            throw new InvalidArgumentException("Sitemap '{$source}' is larger than 10 MB.");
        }

        return $contents;
    }

    private function fetchUrl(string $url, bool $shouldBlockPrivateNetworks): string
    {
        // Redirects are followed by hand so the private-network guard
        // runs again on every target.
        for ($redirectsLeft = 5; ; $redirectsLeft--) {
            if ($shouldBlockPrivateNetworks && $this->privateNetworkGuard->isBlockedUrl($url)) {
                throw new InvalidArgumentException(
                    'Blocked by --block-private-networks: sitemap host is on a private network.',
                );
            }
            $handle = curl_init($url);
            if ($handle === false) {
                throw new InvalidArgumentException("Cannot fetch sitemap '{$url}'.");
            }
            $body = '';
            $isTruncated = false;
            $location = null;
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_WRITEFUNCTION => function (CurlHandle $curlHandle, string $chunk) use (&$body, &$isTruncated): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_SITEMAP_BYTES) {
                        $isTruncated = true;

                        return 0;
                    }
                    $body .= $chunk;

                    return strlen($chunk);
                },
                CURLOPT_HEADERFUNCTION => function (CurlHandle $curlHandle, string $line) use (&$location): int {
                    if (preg_match('/^Location:\s*(.+?)\s*$/i', $line, $matches) === 1) {
                        $location = $matches[1];
                    }

                    return strlen($line);
                },
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS_STR => 'http,https',
                CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'php-site-checker',
            ]);
            $proxy = $this->proxyResolver->proxyForUrl($url);
            if ($proxy !== null) {
                curl_setopt($handle, CURLOPT_PROXY, $proxy);
            }
            $isExecuted = curl_exec($handle);
            $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_close($handle);
            if ($isTruncated) {
                throw new InvalidArgumentException("Sitemap '{$url}' is larger than 10 MB.");
            }
            if ($isExecuted !== false
                && in_array($statusCode, [301, 302, 303, 307, 308], true)
                && $location !== null
                && $redirectsLeft > 0) {
                $url = $this->resolveChildSource($location, $url);
                if (preg_match('#^https?://#i', $url) !== 1) {
                    throw new InvalidArgumentException("Cannot fetch sitemap '{$url}'.");
                }
                continue;
            }
            if ($isExecuted === false || $statusCode < 200 || $statusCode >= 300) {
                throw new InvalidArgumentException(
                    "Cannot fetch sitemap '{$url}'" . ($statusCode > 0 ? " (HTTP {$statusCode})." : '.'),
                );
            }

            return $body;
        }
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function parseLocations(string $xml, string $source): array
    {
        // External entities are never needed in a sitemap; refuse DTDs outright.
        if (preg_match('/<!DOCTYPE/i', $xml) === 1) {
            throw new InvalidArgumentException(
                "Sitemap '{$source}' contains a DOCTYPE, which is not allowed.",
            );
        }
        $reader = new XMLReader();
        $previousErrorHandling = libxml_use_internal_errors(true);
        try {
            if (!$reader->XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
                throw new InvalidArgumentException("Sitemap '{$source}' is not valid XML.");
            }
            $rootName = '';
            $locations = [];
            $isInsideLocation = false;
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    if ($rootName === '') {
                        $rootName = $reader->localName;
                    }
                    $isInsideLocation = $reader->localName === 'loc';
                } elseif ($reader->nodeType === XMLReader::TEXT && $isInsideLocation) {
                    $location = trim($reader->value);
                    if ($location !== '') {
                        $locations[] = $location;
                    }
                } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'loc') {
                    $isInsideLocation = false;
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorHandling);
        }
        if (!in_array($rootName, ['urlset', 'sitemapindex'], true)) {
            throw new InvalidArgumentException(
                "Sitemap '{$source}' must start with <urlset> or <sitemapindex>.",
            );
        }

        return [$rootName, $locations];
    }

    private function resolveChildSource(string $parentSource, string $childLocation): string
    {
        if (preg_match('#^https?://#i', $childLocation) === 1) {
            return $childLocation;
        }
        if (preg_match('#^https?://#i', $parentSource) === 1) {
            $parts = parse_url($parentSource);
            if ($parts !== false && isset($parts['scheme'], $parts['host'])) {
                $authority = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
                if (str_starts_with($childLocation, '/')) {
                    return $parts['scheme'] . '://' . $authority . $childLocation;
                }
                $directory = substr($parts['path'] ?? '/', 0, (int) strrpos($parts['path'] ?? '/', '/') + 1);

                return $parts['scheme'] . '://' . $authority . $directory . $childLocation;
            }
        }
        if (str_starts_with($childLocation, '/')) {
            return $childLocation;
        }

        return dirname($parentSource) . '/' . $childLocation;
    }
}
