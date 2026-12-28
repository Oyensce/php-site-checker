<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Analysis;

use Oyensce\SiteChecker\Config\Config;
use RuntimeException;

final class OpenAiCompatibleClient implements AnalysisClient
{
    public function analyze(array $payload, Config $config): string
    {
        $baseUrl = rtrim((string) $config->aiBaseUrl, '/');
        $scheme = strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $isLocalhost = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if ($scheme !== 'https' && !($scheme === 'http' && $isLocalhost)) {
            throw new RuntimeException('AI base URL must use https, except on localhost.');
        }

        $requestBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($requestBody === false) {
            throw new RuntimeException('Could not build the AI request.');
        }

        $handle = curl_init($baseUrl . '/chat/completions');
        if ($handle === false) {
            throw new RuntimeException('Could not start the AI request.');
        }
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $requestBody,
            CURLOPT_RETURNTRANSFER => true,
            // Redirects are not followed, so the key cannot be sent to another host.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $config->aiTimeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => min(10, $config->aiTimeoutSeconds),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . (string) $config->aiApiKey,
            ],
        ]);
        $proxy = $this->proxyForHost($host);
        if ($proxy !== null) {
            curl_setopt($handle, CURLOPT_PROXY, $proxy);
        }

        $responseBody = curl_exec($handle);
        $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $curlErrorNumber = curl_errno($handle);
        curl_close($handle);

        if ($responseBody === false || $curlErrorNumber !== 0) {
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

        $decoded = json_decode((string) $responseBody, true);
        $content = is_array($decoded)
            && isset($decoded['choices']) && is_array($decoded['choices'])
            && isset($decoded['choices'][0]) && is_array($decoded['choices'][0])
            && isset($decoded['choices'][0]['message']) && is_array($decoded['choices'][0]['message'])
            ? ($decoded['choices'][0]['message']['content'] ?? null)
            : null;
        if (!is_string($content) || trim($content) === '') {
            throw new RuntimeException('AI provider returned an unreadable reply.');
        }

        return $content;
    }

    private function proxyForHost(string $host): ?string
    {
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return null;
        }
        $proxy = getenv('https_proxy') ?: getenv('HTTPS_PROXY') ?: getenv('http_proxy') ?: getenv('HTTP_PROXY');

        return is_string($proxy) && $proxy !== '' ? $proxy : null;
    }
}
