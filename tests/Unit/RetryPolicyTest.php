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

        self::assertTrue($policy->shouldRetry(null, 'Connection timed out', 1, 2));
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
