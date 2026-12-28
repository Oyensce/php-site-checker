<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Http;

use CurlHandle;
use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Check\CheckStatus;
use Oyensce\SiteChecker\Config\Config;

final class CurlMultiClient implements HttpClient
{
    // Bodies are discarded; the cap only stops a huge response from eating memory and time.
    private const MAX_RESPONSE_BYTES = 1048576;

    public function __construct(private readonly RetryPolicy $retryPolicy = new RetryPolicy()) {}

    public function checkUrls(array $urls, Config $config): array
    {
        $attemptCounts = array_fill(0, count($urls), 0);
        $methods = array_fill(0, count($urls), $config->method);
        $pendingIndexes = array_keys($urls);
        /** @var array<int, CheckResult> $resultsByIndex */
        $resultsByIndex = [];
        $retryNumber = 0;

        while ($pendingIndexes !== []) {
            if ($retryNumber > 0) {
                usleep($this->retryPolicy->delayMilliseconds($retryNumber) * 1000);
            }
            $roundResults = $this->runRound($urls, $pendingIndexes, $methods, $config);
            $nextPendingIndexes = [];
            foreach ($roundResults as $index => $result) {
                $attemptCounts[$index]++;
                $result = $this->withAttemptCount($result, $attemptCounts[$index]);

                // Some servers refuse HEAD but answer GET, so fall back once.
                if ($methods[$index] === 'HEAD' && $result->statusCode === 405) {
                    $methods[$index] = 'GET';
                    $nextPendingIndexes[] = $index;
                    $resultsByIndex[$index] = $result;
                    continue;
                }
                if ($this->retryPolicy->shouldRetry(
                    $result->statusCode,
                    $result->error,
                    $attemptCounts[$index],
                    $config->retries,
                )) {
                    $nextPendingIndexes[] = $index;
                }
                $resultsByIndex[$index] = $result;
            }
            $pendingIndexes = $nextPendingIndexes;
            $retryNumber++;
        }

        ksort($resultsByIndex);

        return array_values($resultsByIndex);
    }

    /**
     * @param list<string> $urls
     * @param list<int> $indexes
     * @param array<int, string> $methods
     *
     * @return array<int, CheckResult>
     */
    private function runRound(array $urls, array $indexes, array $methods, Config $config): array
    {
        $multiHandle = curl_multi_init();
        /** @var array<int, array{index: int, handle: CurlHandle, bytesRead: int, isTruncated: bool}> $activeHandles */
        $activeHandles = [];
        $nextPosition = 0;

        $addHandle = function () use (
            &$nextPosition,
            &$activeHandles,
            $indexes,
            $urls,
            $methods,
            $config,
            $multiHandle,
        ): bool {
            if ($nextPosition >= count($indexes)) {
                return false;
            }
            $index = $indexes[$nextPosition];
            $nextPosition++;
            $handle = curl_init($urls[$index]);
            if ($handle === false) {
                return true;
            }
            $state = ['index' => $index, 'handle' => $handle, 'bytesRead' => 0, 'isTruncated' => false];
            $activeHandles[spl_object_id($handle)] = $state;
            curl_setopt_array($handle, $this->buildOptions($urls[$index], $methods[$index], $config, $handle, $activeHandles));
            curl_multi_add_handle($multiHandle, $handle);

            return true;
        };

        while (count($activeHandles) < $config->concurrency && $addHandle()) {
        }

        /** @var array<int, CheckResult> $resultsByIndex */
        $resultsByIndex = [];
        do {
            $multiStatus = curl_multi_exec($multiHandle, $runningCount);
            if ($multiStatus !== CURLM_OK) {
                break;
            }
            while (($info = curl_multi_info_read($multiHandle)) !== false) {
                $handle = $info['handle'];
                if (!$handle instanceof CurlHandle || !is_int($info['result'])) {
                    continue;
                }
                $state = $activeHandles[spl_object_id($handle)];
                unset($activeHandles[spl_object_id($handle)]);
                $resultsByIndex[$state['index']] = $this->buildResult(
                    $urls[$state['index']],
                    $handle,
                    $info['result'],
                    $state['isTruncated'],
                );
                curl_multi_remove_handle($multiHandle, $handle);
                curl_close($handle);
                while (count($activeHandles) < $config->concurrency && $addHandle()) {
                }
            }
            if ($runningCount > 0) {
                curl_multi_select($multiHandle, 1.0);
            }
        } while ($runningCount > 0 || $activeHandles !== []);

        curl_multi_close($multiHandle);

        return $resultsByIndex;
    }

    /**
     * @param array<int, array{index: int, handle: CurlHandle, bytesRead: int, isTruncated: bool}> $activeHandles
     *
     * @return array<int, mixed>
     */
    private function buildOptions(
        string $url,
        string $method,
        Config $config,
        CurlHandle $handle,
        array &$activeHandles,
    ): array {
        $options = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => function (CurlHandle $curlHandle, string $chunk) use (&$activeHandles): int {
                $handleId = spl_object_id($curlHandle);
                $activeHandles[$handleId]['bytesRead'] += strlen($chunk);
                if ($activeHandles[$handleId]['bytesRead'] > self::MAX_RESPONSE_BYTES) {
                    $activeHandles[$handleId]['isTruncated'] = true;

                    return 0;
                }

                return strlen($chunk);
            },
            CURLOPT_FOLLOWLOCATION => $config->maxRedirects > 0,
            CURLOPT_MAXREDIRS => $config->maxRedirects,
            // Redirect targets are held to http and https too, not just the first URL.
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_REDIR_PROTOCOLS_STR => 'http,https',
            CURLOPT_TIMEOUT => $config->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $config->connectTimeoutSeconds,
            CURLOPT_USERAGENT => 'php-site-checker/3.0',
            // TLS verification stays on; a checker that ignores bad certificates hides real problems.
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CERTINFO => true,
        ];
        if ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        }
        $proxy = $this->proxyForUrl($url);
        if ($proxy !== null) {
            $options[CURLOPT_PROXY] = $proxy;
        }

        return $options;
    }

    private function buildResult(string $url, CurlHandle $handle, int $curlResult, bool $isTruncated): CheckResult
    {
        $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $finalUrl = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
        $responseTimeMs = (int) round((float) curl_getinfo($handle, CURLINFO_TOTAL_TIME) * 1000);
        $error = null;
        if ($curlResult !== CURLE_OK) {
            // Hitting the body cap is our own limit, not a site failure, when a status was received.
            if (!($isTruncated && $statusCode > 0)) {
                $error = curl_error($handle);
                if ($error === '') {
                    $error = 'Request failed.';
                }
                $error = $this->maskError($error, $url);
            }
        }

        return new CheckResult(
            url: $url,
            finalUrl: $finalUrl !== '' ? $finalUrl : $url,
            statusCode: $statusCode > 0 ? $statusCode : null,
            responseTimeMs: $responseTimeMs,
            error: $error,
            attempts: 1,
            sslDaysRemaining: $this->readSslDaysRemaining($handle, $finalUrl !== '' ? $finalUrl : $url),
            status: CheckStatus::Ok,
            isSlow: false,
        );
    }

    private function readSslDaysRemaining(CurlHandle $handle, string $finalUrl): ?int
    {
        if (strtolower((string) parse_url($finalUrl, PHP_URL_SCHEME)) !== 'https') {
            return null;
        }
        $certInfo = curl_getinfo($handle, CURLINFO_CERTINFO);
        if (!isset($certInfo[0])) {
            return null;
        }
        $expireDate = $certInfo[0]['Expire date'] ?? null;
        if (!is_string($expireDate)) {
            return null;
        }
        $expireTimestamp = strtotime($expireDate);
        if ($expireTimestamp === false) {
            return null;
        }

        return (int) floor(($expireTimestamp - time()) / 86400);
    }

    private function withAttemptCount(CheckResult $result, int $attempts): CheckResult
    {
        return new CheckResult(
            $result->url,
            $result->finalUrl,
            $result->statusCode,
            $result->responseTimeMs,
            $result->error,
            $attempts,
            $result->sslDaysRemaining,
            $result->status,
            $result->isSlow,
        );
    }

    private function maskError(string $error, string $url): string
    {
        $password = parse_url($url, PHP_URL_PASS);
        if (is_string($password) && $password !== '') {
            $error = str_replace($password, '***', $error);
        }
        $user = parse_url($url, PHP_URL_USER);
        if (is_string($user) && $user !== '') {
            $error = str_replace($user . ':', '***:', $error);
        }

        return $error;
    }

    private function proxyForUrl(string $url): ?string
    {
        $proxy = getenv('https_proxy') ?: getenv('HTTPS_PROXY') ?: getenv('http_proxy') ?: getenv('HTTP_PROXY');
        if (!is_string($proxy) || $proxy === '') {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $noProxy = getenv('no_proxy') ?: getenv('NO_PROXY') ?: '';
        foreach (explode(',', (string) $noProxy) as $entry) {
            $entry = strtolower(trim($entry));
            if ($entry !== '' && ($host === $entry || str_ends_with($host, '.' . ltrim($entry, '.')))) {
                return null;
            }
        }
        if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1') {
            return null;
        }

        return $proxy;
    }
}
