<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Http;

use CurlHandle;
use Oyensce\SiteChecker\Check\CertificateInspector;
use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Check\CheckStatus;
use Oyensce\SiteChecker\Config\Config;

final class CurlMultiClient implements HttpClient
{
    // Bodies are discarded; the cap only stops a huge response from eating memory and time.
    private const MAX_RESPONSE_BYTES = 1048576;

    public function __construct(
        private readonly RetryPolicy $retryPolicy = new RetryPolicy(),
        private readonly CertificateInspector $certificateInspector = new CertificateInspector(),
        private readonly ProxyResolver $proxyResolver = new ProxyResolver(),
        private readonly PrivateNetworkGuard $privateNetworkGuard = new PrivateNetworkGuard(),
        private readonly string $userAgent = 'php-site-checker',
    ) {}

    public function checkUrls(array $urls, Config $config): array
    {
        /** @var array<int, array{url: string, currentUrl: string, method: string, redirectsLeft: int,
         *      retryAttempts: int, requestCount: int, totalTimeMs: int, sslDaysRemaining: ?int,
         *      isCertificateNotYetValid: bool, hasUsedHeadFallback: bool, redirectsFollowed: int}> $states */
        $states = [];
        foreach ($urls as $index => $url) {
            $states[$index] = [
                'url' => $url,
                'currentUrl' => $url,
                'method' => $config->method,
                'redirectsLeft' => $config->maxRedirects,
                'redirectsFollowed' => 0,
                'retryAttempts' => 0,
                'requestCount' => 0,
                'totalTimeMs' => 0,
                'sslDaysRemaining' => null,
                'isCertificateNotYetValid' => false,
                'hasUsedHeadFallback' => false,
            ];
        }
        /** @var array<int, CheckResult> $resultsByIndex */
        $resultsByIndex = [];
        $pendingIndexes = array_keys($urls);
        $retryNumber = 0;

        while ($pendingIndexes !== []) {
            if ($retryNumber > 0) {
                usleep($this->retryPolicy->delayMilliseconds($retryNumber) * 1000);
            }
            $roundResults = $this->runRound($states, $pendingIndexes, $config);
            $nextPendingIndexes = [];
            $shouldDelayNextRound = false;
            foreach ($pendingIndexes as $index) {
                // Every URL gets exactly one result, even on internal failure.
                $result = $roundResults[$index] ?? $this->internalFailureResult($states[$index]);
                $states[$index]['requestCount']++;
                $states[$index]['totalTimeMs'] += $result->responseTimeMs;
                if ($result->sslDaysRemaining !== null) {
                    $states[$index]['sslDaysRemaining'] = $result->sslDaysRemaining;
                }
                if ($result->failureReason === 'SSL certificate is not valid yet.') {
                    $states[$index]['isCertificateNotYetValid'] = true;
                }

                $redirectUrl = $this->redirectTarget($result, $states[$index]);
                if ($redirectUrl !== null) {
                    $states[$index]['currentUrl'] = $redirectUrl;
                    $states[$index]['redirectsLeft']--;
                    $states[$index]['redirectsFollowed']++;
                    if ($result->statusCode === 303) {
                        $states[$index]['method'] = 'GET';
                    }
                    $nextPendingIndexes[] = $index;
                    continue;
                }

                // Some servers refuse HEAD but answer GET. The fallback is
                // free: it uses no retry quota and adds no delay.
                if ($states[$index]['method'] === 'HEAD'
                    && $result->statusCode === 405
                    && !$states[$index]['hasUsedHeadFallback']) {
                    $states[$index]['method'] = 'GET';
                    $states[$index]['hasUsedHeadFallback'] = true;
                    $nextPendingIndexes[] = $index;
                    continue;
                }

                $states[$index]['retryAttempts']++;
                if ($this->retryPolicy->shouldRetry(
                    $result->statusCode,
                    $result->error,
                    $states[$index]['retryAttempts'],
                    $config->retries,
                    $result->curlErrorNumber,
                    $config->expectStatus,
                )) {
                    // A retry starts again from the first URL.
                    $states[$index]['currentUrl'] = $states[$index]['url'];
                    // Keep GET after a HEAD fallback; asking HEAD again only repeats the 405.
                    $states[$index]['method'] = $states[$index]['hasUsedHeadFallback'] ? 'GET' : $config->method;
                    $states[$index]['redirectsLeft'] = $config->maxRedirects;
                    $states[$index]['redirectsFollowed'] = 0;
                    $states[$index]['totalTimeMs'] = 0;
                    $nextPendingIndexes[] = $index;
                    $shouldDelayNextRound = true;
                    continue;
                }

                $resultsByIndex[$index] = $this->finishResult($result, $states[$index]);
            }
            $pendingIndexes = $nextPendingIndexes;
            $retryNumber = $shouldDelayNextRound ? $retryNumber + 1 : 0;
        }

        ksort($resultsByIndex);

        return array_values($resultsByIndex);
    }

    /**
     * @param array{url: string, currentUrl: string, method: string, redirectsLeft: int,
     *      retryAttempts: int, requestCount: int, totalTimeMs: int, sslDaysRemaining: ?int,
     *      isCertificateNotYetValid: bool, hasUsedHeadFallback: bool, redirectsFollowed: int} $state
     */
    private function redirectTarget(CheckResult $result, array $state): ?string
    {
        if ($result->statusCode === null
            || !in_array($result->statusCode, [301, 302, 303, 307, 308], true)
            || $state['redirectsLeft'] <= 0
            || $result->failureReason === null
            || !str_starts_with($result->failureReason, 'redirect:')) {
            return null;
        }

        return substr($result->failureReason, strlen('redirect:'));
    }

    /**
     * @param array{url: string, currentUrl: string, method: string, redirectsLeft: int,
     *      retryAttempts: int, requestCount: int, totalTimeMs: int, sslDaysRemaining: ?int,
     *      isCertificateNotYetValid: bool, hasUsedHeadFallback: bool, redirectsFollowed: int} $state
     */
    private function finishResult(CheckResult $result, array $state): CheckResult
    {
        $failureReason = $result->failureReason;
        if ($failureReason !== null && str_starts_with($failureReason, 'redirect:')) {
            $failureReason = $state['redirectsFollowed'] > 0 && $state['redirectsLeft'] <= 0
                ? 'Too many redirects.'
                : null;
        }
        if ($state['isCertificateNotYetValid']) {
            $failureReason = 'SSL certificate is not valid yet.';
        }

        return new CheckResult(
            url: $state['url'],
            finalUrl: $result->finalUrl,
            statusCode: $result->statusCode,
            responseTimeMs: $state['totalTimeMs'],
            error: $result->error ?? ($failureReason === 'Too many redirects.' ? $failureReason : null),
            attempts: $state['requestCount'],
            sslDaysRemaining: $result->sslDaysRemaining ?? $state['sslDaysRemaining'],
            status: CheckStatus::Failed,
            isSlow: false,
            curlErrorNumber: $result->curlErrorNumber,
            isBodyTruncated: $result->isBodyTruncated,
            failureReason: $failureReason,
        );
    }

    /**
     * @param array{url: string, currentUrl: string, method: string, redirectsLeft: int,
     *      retryAttempts: int, requestCount: int, totalTimeMs: int, sslDaysRemaining: ?int,
     *      isCertificateNotYetValid: bool, hasUsedHeadFallback: bool, redirectsFollowed: int} $state
     */
    private function internalFailureResult(array $state): CheckResult
    {
        return new CheckResult(
            url: $state['url'],
            finalUrl: $state['currentUrl'],
            statusCode: null,
            responseTimeMs: 0,
            error: 'Internal error while checking this URL.',
            attempts: 0,
            sslDaysRemaining: null,
            status: CheckStatus::Failed,
            isSlow: false,
        );
    }

    /**
     * @param array<int, array{url: string, currentUrl: string, method: string, redirectsLeft: int,
     *      retryAttempts: int, requestCount: int, totalTimeMs: int, sslDaysRemaining: ?int,
     *      isCertificateNotYetValid: bool, hasUsedHeadFallback: bool, redirectsFollowed: int}> $states
     * @param list<int> $indexes
     *
     * @return array<int, CheckResult>
     */
    private function runRound(array $states, array $indexes, Config $config): array
    {
        $multiHandle = curl_multi_init();
        /** @var array<int, array{index: int, handle: CurlHandle, bytesRead: int,
         *      isTruncated: bool, location: ?string}> $activeHandles */
        $activeHandles = [];
        /** @var array<int, CheckResult> $resultsByIndex */
        $resultsByIndex = [];
        $nextPosition = 0;

        $addHandle = function () use (
            &$nextPosition,
            &$activeHandles,
            &$resultsByIndex,
            $indexes,
            $states,
            $config,
            $multiHandle,
        ): bool {
            while ($nextPosition < count($indexes)) {
                $index = $indexes[$nextPosition];
                $nextPosition++;
                $state = $states[$index];
                $blockedResult = $this->blockedResult($state, $config);
                if ($blockedResult !== null) {
                    $resultsByIndex[$index] = $blockedResult;
                    continue;
                }
                $handle = curl_init($state['currentUrl']);
                if ($handle === false) {
                    $resultsByIndex[$index] = $this->internalFailureResult($state);
                    continue;
                }
                $activeHandles[spl_object_id($handle)] = [
                    'index' => $index, 'handle' => $handle, 'bytesRead' => 0,
                    'isTruncated' => false, 'location' => null,
                ];
                curl_setopt_array(
                    $handle,
                    $this->buildOptions($state, $config, $activeHandles),
                );
                curl_multi_add_handle($multiHandle, $handle);

                return true;
            }

            return false;
        };

        while (count($activeHandles) < $config->concurrency && $addHandle()) {
        }

        do {
            $multiStatus = curl_multi_exec($multiHandle, $runningCount);
            if ($multiStatus !== CURLM_OK && $multiStatus !== CURLM_CALL_MULTI_PERFORM) {
                break;
            }
            while (($info = curl_multi_info_read($multiHandle)) !== false) {
                $handle = $info['handle'];
                if (!$handle instanceof CurlHandle || !is_int($info['result'])) {
                    continue;
                }
                $state = $activeHandles[spl_object_id($handle)] ?? null;
                unset($activeHandles[spl_object_id($handle)]);
                if ($state === null) {
                    curl_multi_remove_handle($multiHandle, $handle);
                    curl_close($handle);
                    continue;
                }
                $resultsByIndex[$state['index']] = $this->buildResult(
                    $states[$state['index']],
                    $handle,
                    $info['result'],
                    $state['isTruncated'],
                    $state['location'],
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

        // Anything still active after an internal multi error gets a
        // failure result instead of vanishing from the report.
        foreach ($activeHandles as $activeState) {
            $resultsByIndex[$activeState['index']] ??= $this->internalFailureResult($states[$activeState['index']]);
            curl_multi_remove_handle($multiHandle, $activeState['handle']);
            curl_close($activeState['handle']);
        }
        curl_multi_close($multiHandle);

        return $resultsByIndex;
    }

    /**
     * @param array{url: string, currentUrl: string, method: string, redirectsLeft: int,
     *      retryAttempts: int, requestCount: int, totalTimeMs: int, sslDaysRemaining: ?int,
     *      isCertificateNotYetValid: bool, hasUsedHeadFallback: bool, redirectsFollowed: int} $state
     */
    private function blockedResult(array $state, Config $config): ?CheckResult
    {
        $scheme = strtolower((string) parse_url($state['currentUrl'], PHP_URL_SCHEME));
        $host = parse_url($state['currentUrl'], PHP_URL_HOST);
        $error = null;
        if (!in_array($scheme, ['http', 'https'], true) || !is_string($host) || $host === '') {
            $error = 'Only http and https URLs are allowed.';
        } elseif ($config->blockPrivateNetworks && $this->privateNetworkGuard->isBlockedUrl($state['currentUrl'])) {
            $error = 'Blocked by --block-private-networks: host is on a private network.';
        }
        if ($error === null) {
            return null;
        }

        return new CheckResult(
            url: $state['url'],
            finalUrl: $state['currentUrl'],
            statusCode: null,
            responseTimeMs: 0,
            error: $error,
            attempts: 0,
            sslDaysRemaining: null,
            status: CheckStatus::Failed,
            isSlow: false,
        );
    }

    /**
     * @param array{url: string, currentUrl: string, method: string, redirectsLeft: int,
     *      retryAttempts: int, requestCount: int, totalTimeMs: int, sslDaysRemaining: ?int,
     *      isCertificateNotYetValid: bool, hasUsedHeadFallback: bool, redirectsFollowed: int} $state
     * @param array<int, array{index: int, handle: CurlHandle, bytesRead: int,
     *      isTruncated: bool, location: ?string}> $activeHandles
     *
     * @return array<int, mixed>
     */
    private function buildOptions(array $state, Config $config, array &$activeHandles): array
    {
        $options = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => function (CurlHandle $curlHandle, string $chunk) use (&$activeHandles): int {
                $handleId = spl_object_id($curlHandle);
                if (!isset($activeHandles[$handleId])) {
                    return strlen($chunk);
                }
                $activeHandles[$handleId]['bytesRead'] += strlen($chunk);
                if ($activeHandles[$handleId]['bytesRead'] > self::MAX_RESPONSE_BYTES) {
                    $activeHandles[$handleId]['isTruncated'] = true;

                    return 0;
                }

                return strlen($chunk);
            },
            CURLOPT_HEADERFUNCTION => function (CurlHandle $curlHandle, string $header) use (&$activeHandles): int {
                $handleId = spl_object_id($curlHandle);
                if (isset($activeHandles[$handleId])
                    && preg_match('/^Location:\s*(.+?)\s*$/i', trim($header), $matches) === 1) {
                    $activeHandles[$handleId]['location'] = $matches[1];
                }

                return strlen($header);
            },
            // Redirects are followed by hand so each target can be checked
            // for scheme and private-network rules before connecting.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_TIMEOUT => $config->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $config->connectTimeoutSeconds,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CERTINFO => true,
        ];
        if ($state['method'] === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        }
        $proxy = $this->proxyResolver->proxyForUrl($state['currentUrl']);
        if ($proxy !== null) {
            $options[CURLOPT_PROXY] = $proxy;
        }

        return $options;
    }

    /**
     * @param array{url: string, currentUrl: string, method: string, redirectsLeft: int,
     *      retryAttempts: int, requestCount: int, totalTimeMs: int, sslDaysRemaining: ?int,
     *      isCertificateNotYetValid: bool, hasUsedHeadFallback: bool, redirectsFollowed: int} $state
     */
    private function buildResult(
        array $state,
        CurlHandle $handle,
        int $curlResult,
        bool $isTruncated,
        ?string $location,
    ): CheckResult {
        $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $finalUrl = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
        $finalUrl = $finalUrl !== '' ? $finalUrl : $state['currentUrl'];
        $responseTimeMs = (int) round((float) curl_getinfo($handle, CURLINFO_TOTAL_TIME) * 1000);
        $error = null;
        $failureReason = null;
        $isRedirect = in_array($statusCode, [301, 302, 303, 307, 308], true) && $location !== null;
        if ($curlResult !== CURLE_OK) {
            // A truncated body does not stop a redirect: headers already arrived.
            if (!($isTruncated && $isRedirect)) {
                $error = curl_error($handle);
                if ($error === '') {
                    $error = 'Request failed.';
                }
                $error = $this->maskError($error, $state['currentUrl']);
                if ($isTruncated) {
                    $error = 'Response body exceeded the 1 MB read limit.';
                    $failureReason = $error;
                }
            }
        }
        if ($error === null && $isRedirect) {
            $failureReason = 'redirect:' . $this->resolveRedirectUrl($state['currentUrl'], (string) $location);
        }
        $certificate = $this->certificateInspector->inspect(
            curl_getinfo($handle, CURLINFO_CERTINFO),
            $finalUrl,
        );
        if ($certificate['isNotYetValid']) {
            $failureReason = 'SSL certificate is not valid yet.';
        }

        return new CheckResult(
            url: $state['url'],
            finalUrl: $finalUrl,
            statusCode: $statusCode > 0 ? $statusCode : null,
            responseTimeMs: $responseTimeMs,
            error: $error,
            attempts: 1,
            sslDaysRemaining: $certificate['daysRemaining'],
            status: CheckStatus::Failed,
            isSlow: false,
            curlErrorNumber: $curlResult,
            isBodyTruncated: $isTruncated && !$isRedirect,
            failureReason: $failureReason,
        );
    }

    private function resolveRedirectUrl(string $currentUrl, string $location): string
    {
        $location = trim($location);
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location) === 1
            || preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) === 1) {
            return $location;
        }
        $parts = parse_url($currentUrl);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return $location;
        }
        $authority = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return $parts['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $parts['scheme'] . '://' . $authority . $location;
        }
        $path = $parts['path'] ?? '/';
        $directory = str_ends_with($path, '/') ? $path : substr($path, 0, (int) strrpos($path, '/') + 1);

        return $parts['scheme'] . '://' . $authority . $directory . $location;
    }

    private function maskError(string $error, string $url): string
    {
        foreach ([$url, $this->proxyResolver->proxyForUrl($url) ?? ''] as $secretUrl) {
            if ($secretUrl === '') {
                continue;
            }
            $password = parse_url($secretUrl, PHP_URL_PASS);
            if (is_string($password) && $password !== '') {
                $error = str_replace([$password, urldecode($password)], '***', $error);
            }
            $user = parse_url($secretUrl, PHP_URL_USER);
            if (is_string($user) && $user !== '') {
                $error = str_replace($user . ':', '***:', $error);
            }
        }

        return CheckResult::cleanText($error);
    }
}
