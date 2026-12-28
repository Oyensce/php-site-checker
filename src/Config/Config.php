<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Config;

use InvalidArgumentException;

final readonly class Config
{
    public const MAX_CONCURRENCY = 50;

    /**
     * @param list<int> $expectStatus
     */
    public function __construct(
        public int $concurrency = 5,
        public int $timeoutSeconds = 10,
        public int $connectTimeoutSeconds = 5,
        public int $maxRedirects = 5,
        public int $retries = 0,
        public string $method = 'GET',
        public array $expectStatus = [],
        public ?int $maxTimeMs = null,
        public string $format = 'table',
        public ?string $outputPath = null,
        public int $sslWarnDays = 30,
        public bool $quiet = false,
        public bool $noColor = false,
        public bool $ai = false,
        public bool $aiDryRun = false,
        public string $aiLanguage = 'en',
        public int $aiTimeoutSeconds = 30,
        public ?string $aiBaseUrl = null,
        public ?string $aiApiKey = null,
        public ?string $aiModel = null,
        public bool $showQuery = false,
        public bool $blockPrivateNetworks = false,
        public int $sitemapMaxUrls = 5000,
    ) {
        $this->validate();
    }

    /**
     * Build a config from config-file values overridden by CLI values.
     *
     * @param array<string, mixed> $fileValues
     * @param array<string, mixed> $cliValues
     * @param array<string, mixed> $environmentValues
     */
    public static function fromValues(array $fileValues, array $cliValues, array $environmentValues = []): self
    {
        // AI runs only with --ai, and its key never comes from a JSON file.
        foreach (['ai', 'aiDryRun', 'aiBaseUrl', 'aiApiKey', 'aiModel'] as $forbiddenKey) {
            if (array_key_exists($forbiddenKey, $fileValues)) {
                throw new InvalidArgumentException(
                    "Config key '{$forbiddenKey}' is not allowed in a config file. "
                    . 'Use --ai on the command line and environment variables for AI settings.',
                );
            }
        }
        // Priority: CLI options, then environment, then config file, then defaults.
        $values = array_merge($fileValues, $environmentValues, $cliValues);
        $knownKeys = [
            'concurrency', 'timeout', 'connectTimeout', 'maxRedirects', 'retries', 'method',
            'expectStatus', 'maxTime', 'format', 'output', 'sslWarnDays', 'quiet', 'noColor',
            'ai', 'aiDryRun', 'aiLanguage', 'aiTimeout', 'aiBaseUrl', 'aiApiKey', 'aiModel',
            'showQuery', 'blockPrivateNetworks', 'sitemapMaxUrls',
        ];
        foreach (array_keys($values) as $key) {
            if (!in_array($key, $knownKeys, true)) {
                throw new InvalidArgumentException(
                    "Unknown config key '{$key}'. Remove it or check docs/configuration.md for valid keys.",
                );
            }
        }

        return new self(
            concurrency: self::readInt($values, 'concurrency', 5),
            timeoutSeconds: self::readInt($values, 'timeout', 10),
            connectTimeoutSeconds: self::readInt($values, 'connectTimeout', 5),
            maxRedirects: self::readInt($values, 'maxRedirects', 5),
            retries: self::readInt($values, 'retries', 0),
            method: strtoupper(self::readString($values, 'method', 'GET')),
            expectStatus: self::readStatusList($values),
            maxTimeMs: self::readNullableInt($values, 'maxTime'),
            format: strtolower(self::readString($values, 'format', 'table')),
            outputPath: self::readNullableString($values, 'output'),
            sslWarnDays: self::readInt($values, 'sslWarnDays', 30),
            quiet: self::readBool($values, 'quiet'),
            noColor: self::readBool($values, 'noColor'),
            ai: self::readBool($values, 'ai'),
            aiDryRun: self::readBool($values, 'aiDryRun'),
            aiLanguage: strtolower(self::readString($values, 'aiLanguage', 'en')),
            aiTimeoutSeconds: self::readInt($values, 'aiTimeout', 30),
            aiBaseUrl: self::readNullableString($values, 'aiBaseUrl'),
            aiApiKey: self::readNullableString($values, 'aiApiKey'),
            aiModel: self::readNullableString($values, 'aiModel'),
            showQuery: self::readBool($values, 'showQuery'),
            blockPrivateNetworks: self::readBool($values, 'blockPrivateNetworks'),
            sitemapMaxUrls: self::readInt($values, 'sitemapMaxUrls', 5000),
        );
    }

    private function validate(): void
    {
        if ($this->concurrency < 1 || $this->concurrency > self::MAX_CONCURRENCY) {
            throw new InvalidArgumentException(
                '--concurrency must be between 1 and ' . self::MAX_CONCURRENCY . '.',
            );
        }
        if ($this->timeoutSeconds < 1 || $this->timeoutSeconds > 300) {
            throw new InvalidArgumentException('--timeout must be between 1 and 300 seconds.');
        }
        if ($this->connectTimeoutSeconds < 1 || $this->connectTimeoutSeconds > 60) {
            throw new InvalidArgumentException('--connect-timeout must be between 1 and 60 seconds.');
        }
        if ($this->maxRedirects < 0 || $this->maxRedirects > 20) {
            throw new InvalidArgumentException('--max-redirects must be between 0 and 20.');
        }
        if ($this->retries < 0 || $this->retries > 10) {
            throw new InvalidArgumentException('--retries must be between 0 and 10.');
        }
        if (!in_array($this->method, ['GET', 'HEAD'], true)) {
            throw new InvalidArgumentException('--method must be GET or HEAD.');
        }
        if (!in_array($this->format, ['table', 'json', 'csv', 'junit'], true)) {
            throw new InvalidArgumentException('--format must be table, json, csv, or junit.');
        }
        if ($this->maxTimeMs !== null && ($this->maxTimeMs < 1 || $this->maxTimeMs > 300000)) {
            throw new InvalidArgumentException('--max-time must be between 1 and 300000 milliseconds.');
        }
        if ($this->sslWarnDays < 0 || $this->sslWarnDays > 3650) {
            throw new InvalidArgumentException('--ssl-warn-days must be between 0 and 3650.');
        }
        if ($this->outputPath !== null && trim($this->outputPath) === '') {
            throw new InvalidArgumentException('--output needs a file path, for example --output=report.json.');
        }
        if ($this->sitemapMaxUrls < 1 || $this->sitemapMaxUrls > 50000) {
            throw new InvalidArgumentException('--sitemap-max-urls must be between 1 and 50000.');
        }
        if (!in_array($this->aiLanguage, ['en', 'id'], true)) {
            throw new InvalidArgumentException('--ai-language must be en or id.');
        }
        if ($this->aiTimeoutSeconds < 1 || $this->aiTimeoutSeconds > 300) {
            throw new InvalidArgumentException('--ai-timeout must be between 1 and 300 seconds.');
        }
        foreach ($this->expectStatus as $statusCode) {
            if ($statusCode < 100 || $statusCode > 599) {
                throw new InvalidArgumentException('--expect-status values must be between 100 and 599.');
            }
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function readInt(array $values, string $key, int $defaultValue): int
    {
        if (!isset($values[$key])) {
            return $defaultValue;
        }
        if (!is_int($values[$key])) {
            throw new InvalidArgumentException("Config key '{$key}' must be an integer.");
        }

        return $values[$key];
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function readNullableInt(array $values, string $key): ?int
    {
        if (!isset($values[$key])) {
            return null;
        }
        if (!is_int($values[$key])) {
            throw new InvalidArgumentException("Config key '{$key}' must be an integer.");
        }

        return $values[$key];
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function readString(array $values, string $key, string $defaultValue): string
    {
        if (!isset($values[$key])) {
            return $defaultValue;
        }
        if (!is_string($values[$key])) {
            throw new InvalidArgumentException("Config key '{$key}' must be a string.");
        }

        return $values[$key];
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function readNullableString(array $values, string $key): ?string
    {
        if (!isset($values[$key])) {
            return null;
        }
        if (!is_string($values[$key])) {
            throw new InvalidArgumentException("Config key '{$key}' must be a string.");
        }

        return $values[$key];
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function readBool(array $values, string $key): bool
    {
        if (!isset($values[$key])) {
            return false;
        }
        if (!is_bool($values[$key])) {
            throw new InvalidArgumentException("Config key '{$key}' must be true or false.");
        }

        return $values[$key];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return list<int>
     */
    private static function readStatusList(array $values): array
    {
        if (!isset($values['expectStatus'])) {
            return [];
        }
        $rawValue = $values['expectStatus'];
        if (is_string($rawValue)) {
            $rawValue = $rawValue === '' ? [] : explode(',', $rawValue);
        }
        if (!is_array($rawValue)) {
            throw new InvalidArgumentException(
                "Config key 'expectStatus' must be a list of status codes, for example [200, 301].",
            );
        }
        $statusCodes = [];
        foreach ($rawValue as $item) {
            if (is_string($item) && ctype_digit(trim($item))) {
                $item = (int) trim($item);
            }
            if (!is_int($item)) {
                throw new InvalidArgumentException(
                    "Config key 'expectStatus' must contain only status codes, for example [200, 301].",
                );
            }
            $statusCodes[] = $item;
        }

        return $statusCodes;
    }
}
