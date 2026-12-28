<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use InvalidArgumentException;
use Oyensce\SiteChecker\Cli\ArgumentParser;
use PHPUnit\Framework\TestCase;

final class ArgumentParserTest extends TestCase
{
    public function testParsesFileAndOptions(): void
    {
        $parsed = (new ArgumentParser())->parse([
            'urls.txt', '--concurrency=10', '--timeout', '3', '--json', '--quiet', '--no-color',
            '--method=HEAD', '--expect-status=200,301', '--config=site.json',
        ]);

        self::assertSame('urls.txt', $parsed['inputPath']);
        self::assertSame('site.json', $parsed['configPath']);
        self::assertSame(10, $parsed['options']['concurrency']);
        self::assertSame(3, $parsed['options']['timeout']);
        self::assertSame('json', $parsed['options']['format']);
        self::assertTrue($parsed['options']['quiet']);
        self::assertTrue($parsed['options']['noColor']);
        self::assertSame('HEAD', $parsed['options']['method']);
    }

    public function testParsesStdinMarkerAndHelp(): void
    {
        $parsed = (new ArgumentParser())->parse(['-']);
        self::assertSame('-', $parsed['inputPath']);

        $help = (new ArgumentParser())->parse(['--help']);
        self::assertTrue($help['shouldShowHelp']);
    }

    public function testRejectsUnknownOption(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ArgumentParser())->parse(['--bogus=1']);
    }

    public function testRejectsNonIntegerOption(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ArgumentParser())->parse(['--timeout=soon']);
    }
}
