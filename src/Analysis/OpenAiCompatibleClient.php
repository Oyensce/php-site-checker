<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Analysis;

use CurlHandle;
use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Http\ProxyResolver;
use RuntimeException;

final class OpenAiCompatibleClient implements AnalysisClient
{
    private const MAX_RESPONSE_BYTES = 262144;
    private const MAX_REPLY_CHARACTERS = 8000;

    public function __construct(
        private readonly ProxyResolver $proxyResolver = new ProxyResolver(),
    ) {}

    public function analyze(array $payload, Config $config): string
    {
        $baseUrl = rtrim((string) $config->aiBaseUrl, '/');
        $this->validateBaseUrl($baseUrl);
        $this->validateHeaderValue((string) $config->aiApiKey, 'API key');
        $this->validateHeaderValue((string) $config->aiModel, 'model');

        $requestBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($requestBody === false) {
            throw new RuntimeException('Could not build the AI request.');
        }

        $handle = curl_init($baseUrl . '/chat/completions');
        if ($handle === false) {
            throw new RuntimeException('Could not start the AI request.');
        }
        $responseBody = '';
        $isTruncated = false;
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $requestBody,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => function (CurlHandle $curlHandle, string $chunk) use (&$responseBody, &$isTruncated): int {
                if (strlen($responseBody) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                    $isTruncated = true;

                    return 0;
                }
                $responseBody .= $chunk;

                return strlen($chunk);
            },
            // Redirects are not followed, so the key cannot be sent to another host.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_TIMEOUT => $config->aiTimeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => min(10, $config->aiTimeoutSeconds),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . (string) $config->aiApiKey,
            ],
        ]);
        $proxy = $this->proxyResolver->proxyForUrl($baseUrl);
        if ($proxy !== null) {
            curl_setopt($handle, CURLOPT_PROXY, $proxy);
        }

        $isExecuted = curl_exec($handle);
        $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $curlErrorNumber = curl_errno($handle);
        curl_close($handle);

        if ($isTruncated) {
            throw new RuntimeException('AI provider reply was too large and was discarded.');
        }
        if ($isExecuted === false || $curlErrorNumber !== 0) {
            throw new RuntimeException('AI request failed to reach the provider.');
        }
        if ($statusCode === 401 || $statusCode === 403) {
            throw new RuntimeException('AI provider rejected the API key.');
        }
        if ($statusCode === 429) {
            throw new RuntimeException('AI provider rate limit reached.');
        }
        if ($statusCode < 200 || $statusCode >= 300) {
            throw new RuntimeException("AI provider returned HTTP {$statusCode}.");
        }

        $decoded = json_decode($responseBody, true);
        $content = is_array($decoded)
            && isset($decoded['choices']) && is_array($decoded['choices'])
            && isset($decoded['choices'][0]) && is_array($decoded['choices'][0])
            && isset($decoded['choices'][0]['message']) && is_array($decoded['choices'][0]['message'])
            ? ($decoded['choices'][0]['message']['content'] ?? null)
            : null;
        if (!is_string($content) || trim($content) === '') {
            throw new RuntimeException('AI provider returned an unreadable reply.');
        }
        if (mb_strlen($content) > self::MAX_REPLY_CHARACTERS) {
            $content = mb_substr($content, 0, self::MAX_REPLY_CHARACTERS) . "\n[reply truncated]";
        }

        return $content;
    }

    private function validateBaseUrl(string $baseUrl): void
    {
        $parts = parse_url($baseUrl);
        if ($parts === false || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            throw new RuntimeException('AI base URL must be a full URL with a host, for example https://provider.example/v1.');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('AI base URL must not contain a user, password, query string, or fragment.');
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower(trim($parts['host'], '[]'));
        $isLocalhost = in_array($host, ['localhost', 'localhost.', '127.0.0.1', '::1', '0.0.0.0'], true)
            || str_ends_with($host, '.localhost');
        if ($scheme !== 'https' && !($scheme === 'http' && $isLocalhost)) {
            throw new RuntimeException('AI base URL must use https, except on localhost.');
        }
    }

    private function validateHeaderValue(string $value, string $name): void
    {
        if ($value === '' || preg_match('/[\r\n]/', $value) === 1) {
            throw new RuntimeException("AI {$name} is missing or contains a line break.");
        }
    }
}
