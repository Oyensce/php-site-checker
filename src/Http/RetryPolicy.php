<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Http;

final class RetryPolicy
{
    private const BASE_DELAY_MS = 200;
    private const MAX_DELAY_MS = 5000;

    /**
     * Only transient failures are retried: connection errors, timeouts, and 5xx.
     * A 4xx answer will not change, so retrying it only wastes time.
     */
    public function shouldRetry(?int $statusCode, ?string $error, int $attemptsMade, int $maxRetries): bool
    {
        if ($attemptsMade > $maxRetries) {
            return false;
        }
        if ($error !== null) {
            return true;
        }

        return $statusCode !== null && $statusCode >= 500 && $statusCode <= 599;
    }

    public function delayMilliseconds(int $retryNumber): int
    {
        $delayMs = self::BASE_DELAY_MS * (2 ** max(0, $retryNumber - 1));

        return min($delayMs, self::MAX_DELAY_MS);
    }
}
