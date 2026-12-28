<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use Oyensce\SiteChecker\Http\RetryPolicy;
use PHPUnit\Framework\TestCase;

final class RetryPolicyTest extends TestCase
{
    public function testRetriesOnlyTransientFailures(): void
    {
        $policy = new RetryPolicy();

        self::assertTrue($policy->shouldRetry(null, 'timed out', 1, 2, CURLE_OPERATION_TIMEDOUT));
        self::assertTrue($policy->shouldRetry(null, 'connect failed', 1, 2, CURLE_COULDNT_CONNECT));
        self::assertFalse($policy->shouldRetry(null, 'tls failed', 1, 2, CURLE_SSL_CONNECT_ERROR));
        self::assertFalse($policy->shouldRetry(null, 'dns failed', 1, 2, CURLE_COULDNT_RESOLVE_HOST));
        self::assertFalse($policy->shouldRetry(500, null, 1, 2, CURLE_OK, [500]));
        self::assertTrue($policy->shouldRetry(503, null, 1, 2));
        self::assertFalse($policy->shouldRetry(404, null, 1, 2));
        self::assertFalse($policy->shouldRetry(200, null, 1, 2));
        self::assertFalse($policy->shouldRetry(503, null, 3, 2));
    }

    public function testDelayIncreasesAndIsCapped(): void
    {
        $policy = new RetryPolicy();

        self::assertSame(200, $policy->delayMilliseconds(1));
        self::assertSame(400, $policy->delayMilliseconds(2));
        self::assertSame(800, $policy->delayMilliseconds(3));
        self::assertSame(5000, $policy->delayMilliseconds(20));
    }
}
