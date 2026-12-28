<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use InvalidArgumentException;
use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Config\ConfigLoader;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testDefaultsMatchOldBehavior(): void
    {
        $config = Config::fromValues([], []);

        self::assertSame(5, $config->concurrency);
        self::assertSame(10, $config->timeoutSeconds);
        self::assertSame(5, $config->maxRedirects);
        self::assertSame('table', $config->format);
    }

    public function testCliValuesWinOverConfigFileValues(): void
    {
        $config = Config::fromValues(
            ['timeout' => 30, 'concurrency' => 2],
            ['timeout' => 3],
        );

        self::assertSame(3, $config->timeoutSeconds);
        self::assertSame(2, $config->concurrency);
    }

    public function testRejectsUnknownKeyAndOutOfRangeConcurrency(): void
    {
        try {
            Config::fromValues(['bogus' => 1], []);
            self::fail('Unknown key was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        Config::fromValues([], ['concurrency' => 51]);
    }

    public function testLoaderReadsJsonObject(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'config-');
        self::assertNotFalse($path);
        file_put_contents($path, '{"timeout": 7, "expectStatus": [200, 301]}');

        $values = (new ConfigLoader())->load($path);
        unlink($path);

        self::assertSame(7, $values['timeout']);
        $config = Config::fromValues($values, []);
        self::assertSame([200, 301], $config->expectStatus);
    }

    public function testLoaderRejectsBrokenJson(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'config-');
        self::assertNotFalse($path);
        file_put_contents($path, '{not json');

        try {
            $this->expectException(InvalidArgumentException::class);
            (new ConfigLoader())->load($path);
        } finally {
            unlink($path);
        }
    }
}
