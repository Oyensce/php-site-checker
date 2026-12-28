<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use InvalidArgumentException;
use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Config\ConfigLoader;
use Oyensce\SiteChecker\Config\EnvironmentFile;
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

    public function testAiKeyAndBaseUrlComeFromSameSource(): void
    {
        $names = ['SITE_CHECKER_AI_BASE_URL', 'SITE_CHECKER_AI_API_KEY', 'SITE_CHECKER_AI_MODEL'];
        $previous = [];
        foreach ($names as $name) {
            $previous[$name] = getenv($name);
            putenv($name);
        }
        try {
            $environmentFile = new EnvironmentFile();

            // Key from the real environment: base URL from .env and config
            // file must be ignored, even when the environment has no base URL.
            putenv('SITE_CHECKER_AI_API_KEY=env-key');
            putenv('SITE_CHECKER_AI_MODEL=env-model');
            $values = $environmentFile->resolveAiValues(
                ['SITE_CHECKER_AI_BASE_URL' => 'https://dotenv.example/v1'],
                ['aiBaseUrl' => 'https://config.example/v1', 'aiModel' => 'config-model'],
            );
            self::assertSame('env-key', $values['aiApiKey'] ?? null);
            self::assertArrayNotHasKey('aiBaseUrl', $values);
            self::assertSame('env-model', $values['aiModel'] ?? null);

            // Key from .env: base URL from the config file must be ignored.
            putenv('SITE_CHECKER_AI_API_KEY');
            putenv('SITE_CHECKER_AI_MODEL');
            $values = $environmentFile->resolveAiValues(
                [
                    'SITE_CHECKER_AI_API_KEY' => 'dotenv-key',
                    'SITE_CHECKER_AI_MODEL' => 'dotenv-model',
                ],
                ['aiBaseUrl' => 'https://config.example/v1'],
            );
            self::assertSame('dotenv-key', $values['aiApiKey'] ?? null);
            self::assertArrayNotHasKey('aiBaseUrl', $values);

            // A complete set from one source is used as-is.
            $values = $environmentFile->resolveAiValues(
                [
                    'SITE_CHECKER_AI_BASE_URL' => 'https://dotenv.example/v1',
                    'SITE_CHECKER_AI_API_KEY' => 'dotenv-key',
                    'SITE_CHECKER_AI_MODEL' => 'dotenv-model',
                ],
                ['aiBaseUrl' => 'https://config.example/v1', 'aiApiKey' => 'config-key'],
            );
            self::assertSame('https://dotenv.example/v1', $values['aiBaseUrl'] ?? null);
            self::assertSame('dotenv-key', $values['aiApiKey'] ?? null);
        } finally {
            foreach ($previous as $name => $value) {
                if ($value === false) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $value);
                }
            }
        }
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
