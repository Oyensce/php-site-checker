<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Check\CheckStatus;
use PHPUnit\Framework\TestCase;

final class CheckResultTest extends TestCase
{
    public function testInternalFailureIsAFailedResultWithAReason(): void
    {
        $result = CheckResult::internalFailure('https://example.com', 'https://example.com/final');

        self::assertSame('https://example.com', $result->url);
        self::assertSame('https://example.com/final', $result->finalUrl);
        self::assertSame(CheckStatus::Failed, $result->status);
        self::assertFalse($result->isSuccess());
        self::assertSame('Internal error while checking this URL.', $result->error);
        self::assertNull($result->statusCode);
        self::assertSame(0, $result->attempts);
    }
}
