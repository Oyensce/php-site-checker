<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Http;

final class RetryPolicy
{
    private const BASE_DELAY_MS = 200;
    private const MAX_DELAY_MS = 5000;

    // Connection failures and timeouts only. TLS, DNS, and redirect
    // errors will fail the same way again, so retrying wastes time.
    private const RETRYABLE_CURL_ERRORS = [
        CURLE_COULDNT_CONNECT,
        CURLE_OPERATION_TIMEDOUT,
        CURLE_GOT_NOTHING,
        CURLE_SEND_ERROR,
        CURLE_RECV_ERROR,
    ];

    /**
     * @param list<int> $expectStatus
     */
    public function shouldRetry(
        ?int $statusCode,
        ?string $error,
        int $attemptsMade,
        int $maxRetries,
        ?int $curlErrorNumber = null,
        array $expectStatus = [],
    ): bool {
        if ($attemptsMade > $maxRetries) {
            return false;
        }
        if ($curlErrorNumber !== null && $curlErrorNumber !== CURLE_OK) {
            return in_array($curlErrorNumber, self::RETRYABLE_CURL_ERRORS, true);
        }
        if ($error !== null) {
            return false;
        }
        if ($statusCode === null || $statusCode < 500 || $statusCode > 599) {
            return false;
        }

        return !in_array($statusCode, $expectStatus, true);
    }

    public function delayMilliseconds(int $retryNumber): int
    {
        $delayMs = self::BASE_DELAY_MS * (2 ** max(0, $retryNumber - 1));

        return min($delayMs, self::MAX_DELAY_MS);
    }
}
