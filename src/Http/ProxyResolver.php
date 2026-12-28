<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Http;

/**
 * Picks the proxy for one URL from the usual environment variables.
 * One shared implementation so the checker and the AI client agree,
 * including NO_PROXY handling.
 */
final class ProxyResolver
{
    /**
     * @param array<string, string>|null $environment Null reads the real environment.
     */
    public function __construct(private readonly ?array $environment = null) {}

    public function proxyForUrl(string $url): ?string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
        $port = parse_url($url, PHP_URL_PORT);
        if ($host === '' || $this->shouldBypassProxy($host, is_int($port) ? $port : null)) {
            return null;
        }
        $names = $scheme === 'https'
            ? ['https_proxy', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY']
            : ['http_proxy', 'HTTP_PROXY', 'all_proxy', 'ALL_PROXY'];
        foreach ($names as $name) {
            $value = $this->environmentValue($name);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    public function shouldBypassProxy(string $host, ?int $port = null): bool
    {
        $host = strtolower(trim($host, '[]'));
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }
        $noProxy = $this->environmentValue('no_proxy') ?? $this->environmentValue('NO_PROXY') ?? '';
        foreach (explode(',', $noProxy) as $entry) {
            $entry = strtolower(trim($entry));
            if ($entry === '') {
                continue;
            }
            if ($entry === '*') {
                return true;
            }
            if ($this->matchesCidr($host, $entry)) {
                return true;
            }
            [$entryHost, $entryPort] = $this->splitHostPort($entry);
            if ($entryPort !== null && $port !== null && $entryPort !== $port) {
                continue;
            }
            $entryHost = trim($entryHost, '[]');
            if ($host === $entryHost || str_ends_with($host, '.' . ltrim($entryHost, '.'))) {
                return true;
            }
        }

        return false;
    }

    private function environmentValue(string $name): ?string
    {
        if ($this->environment !== null) {
            return $this->environment[$name] ?? null;
        }
        $value = getenv($name);

        return is_string($value) ? $value : null;
    }

    /**
     * @return array{0: string, 1: ?int}
     */
    private function splitHostPort(string $entry): array
    {
        if (str_starts_with($entry, '[')) {
            $closePosition = strpos($entry, ']');
            if ($closePosition !== false) {
                $rest = substr($entry, $closePosition + 1);

                return [
                    substr($entry, 0, $closePosition + 1),
                    str_starts_with($rest, ':') ? (int) substr($rest, 1) : null,
                ];
            }
        }
        if (substr_count($entry, ':') === 1) {
            [$host, $port] = explode(':', $entry, 2);
            if (ctype_digit($port)) {
                return [$host, (int) $port];
            }
        }

        return [$entry, null];
    }

    private function matchesCidr(string $host, string $entry): bool
    {
        if (!str_contains($entry, '/')) {
            return false;
        }
        [$network, $prefixText] = explode('/', $entry, 2);
        if (!ctype_digit($prefixText)) {
            return false;
        }
        $hostBytes = inet_pton($host);
        $networkBytes = inet_pton(trim($network, '[]'));
        if ($hostBytes === false || $networkBytes === false || strlen($hostBytes) !== strlen($networkBytes)) {
            return false;
        }
        $prefix = (int) $prefixText;
        if ($prefix < 0 || $prefix > strlen($hostBytes) * 8) {
            return false;
        }
        $wholeBytes = intdiv($prefix, 8);
        if ($wholeBytes > 0 && substr($hostBytes, 0, $wholeBytes) !== substr($networkBytes, 0, $wholeBytes)) {
            return false;
        }
        $remainingBits = $prefix % 8;
        if ($remainingBits === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($hostBytes[$wholeBytes]) & $mask) === (ord($networkBytes[$wholeBytes]) & $mask);
    }
}
