<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Check;

use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Http\HttpClient;

final class Checker
{
    public function __construct(private readonly HttpClient $httpClient)
    {
    }

    /**
     * @param list<string> $urls
     *
     * @return array{results: list<CheckResult>,
     *               summary: array{total: int, success: int, failed: int, slow: int, duration_ms: int}}
     */
    public function check(array $urls, Config $config): array
    {
        $startedAt = microtime(true);
        /** @var array<int, CheckResult> $resultsByIndex */
        $resultsByIndex = [];
        $validUrls = [];
        $validIndexes = [];

        foreach ($urls as $index => $url) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            $host = parse_url($url, PHP_URL_HOST);
            if (!in_array($scheme, ['http', 'https'], true) || !is_string($host) || $host === '') {
                $resultsByIndex[$index] = new CheckResult(
                    url: $url,
                    finalUrl: $url,
                    statusCode: null,
                    responseTimeMs: 0,
                    error: 'Only http and https URLs are allowed.',
                    attempts: 0,
                    sslDaysRemaining: null,
                    status: CheckStatus::Failed,
                    isSlow: false,
                );
                continue;
            }
            $validUrls[] = $url;
            $validIndexes[] = $index;
        }

        if ($validUrls !== []) {
            $httpResults = $this->httpClient->checkUrls($validUrls, $config);
            foreach ($httpResults as $position => $result) {
                $resultsByIndex[$validIndexes[$position]] = $this->evaluate($result, $config);
            }
        }

        ksort($resultsByIndex);
        $results = array_values($resultsByIndex);
        $successCount = 0;
        $slowCount = 0;
        foreach ($results as $result) {
            if ($result->isSuccess()) {
                $successCount++;
            }
            if ($result->isSlow) {
                $slowCount++;
            }
        }

        return [
            'results' => $results,
            'summary' => [
                'total' => count($results),
                'success' => $successCount,
                'failed' => count($results) - $successCount,
                'slow' => $slowCount,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ],
        ];
    }

    private function evaluate(CheckResult $result, Config $config): CheckResult
    {
        $isSlow = $config->maxTimeMs !== null && $result->responseTimeMs > $config->maxTimeMs;
        $hasExpectedStatus = $result->statusCode !== null && ($config->expectStatus !== []
            ? in_array($result->statusCode, $config->expectStatus, true)
            : $result->statusCode < 400);
        $isSslExpiring = $result->sslDaysRemaining !== null
            && $result->sslDaysRemaining <= $config->sslWarnDays;
        $isSuccess = $result->error === null && $hasExpectedStatus && !$isSlow && !$isSslExpiring;

        return $result->withEvaluation($isSuccess ? CheckStatus::Ok : CheckStatus::Failed, $isSlow);
    }
}
