<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Config;

final class EnvironmentFile
{
    /**
     * Read KEY=value lines from a .env file. Missing file means no values.
     * Values are never printed by this class.
     *
     * @return array<string, string>
     */
    public function load(string $path): array
    {
        if (!is_readable($path)) {
            return [];
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return [];
        }
        $values = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }
            $equalsPosition = strpos($line, '=');
            if ($equalsPosition === false) {
                continue;
            }
            $key = trim(substr($line, 0, $equalsPosition));
            $value = trim(substr($line, $equalsPosition + 1));
            if (strlen($value) >= 2
                && (($value[0] === '"' && str_ends_with($value, '"'))
                || ($value[0] === "'" && str_ends_with($value, "'")))) {
                $value = substr($value, 1, -1);
            }
            if ($key !== '') {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    /**
     * Map environment variables to config values. Real environment wins over the .env file.
     *
     * @param array<string, string> $fileValues
     *
     * @return array<string, mixed>
     */
    public function configValues(array $fileValues): array
    {
        $environment = $fileValues;
        foreach (array_keys($fileValues) as $key) {
            $realValue = getenv($key);
            if (is_string($realValue)) {
                $environment[$key] = $realValue;
            }
        }
        $knownKeys = [
            'SITE_CHECKER_AI_BASE_URL', 'SITE_CHECKER_AI_API_KEY', 'SITE_CHECKER_AI_MODEL',
            'SITE_CHECKER_CONCURRENCY', 'SITE_CHECKER_TIMEOUT', 'SITE_CHECKER_CONNECT_TIMEOUT',
            'SITE_CHECKER_MAX_REDIRECTS', 'SITE_CHECKER_RETRIES', 'SITE_CHECKER_METHOD',
            'SITE_CHECKER_EXPECT_STATUS', 'SITE_CHECKER_MAX_TIME', 'SITE_CHECKER_FORMAT',
            'SITE_CHECKER_OUTPUT', 'SITE_CHECKER_SSL_WARN_DAYS', 'SITE_CHECKER_AI_LANGUAGE',
            'SITE_CHECKER_AI_TIMEOUT',
        ];
        foreach ($knownKeys as $key) {
            $realValue = getenv($key);
            if (is_string($realValue) && $realValue !== '') {
                $environment[$key] = $realValue;
            }
        }

        $intMap = [
            'SITE_CHECKER_CONCURRENCY' => 'concurrency',
            'SITE_CHECKER_TIMEOUT' => 'timeout',
            'SITE_CHECKER_CONNECT_TIMEOUT' => 'connectTimeout',
            'SITE_CHECKER_MAX_REDIRECTS' => 'maxRedirects',
            'SITE_CHECKER_RETRIES' => 'retries',
            'SITE_CHECKER_MAX_TIME' => 'maxTime',
            'SITE_CHECKER_SSL_WARN_DAYS' => 'sslWarnDays',
            'SITE_CHECKER_AI_TIMEOUT' => 'aiTimeout',
        ];
        $stringMap = [
            'SITE_CHECKER_METHOD' => 'method',
            'SITE_CHECKER_EXPECT_STATUS' => 'expectStatus',
            'SITE_CHECKER_FORMAT' => 'format',
            'SITE_CHECKER_OUTPUT' => 'output',
            'SITE_CHECKER_AI_LANGUAGE' => 'aiLanguage',
        ];

        $values = [];
        foreach ($intMap as $envKey => $configKey) {
            if (isset($environment[$envKey]) && $environment[$envKey] !== '') {
                $values[$configKey] = (int) $environment[$envKey];
            }
        }
        foreach ($stringMap as $envKey => $configKey) {
            if (isset($environment[$envKey]) && $environment[$envKey] !== '') {
                $values[$configKey] = $environment[$envKey];
            }
        }

        return $values;
    }

    /**
     * Resolve the AI base URL, API key, and model as one unit from a single
     * source. The source that provides the key also provides the base URL
     * and model, so a key is never sent to a base URL from another source
     * such as a .env or config file in the working folder.
     * Source order: real environment, then .env file, then config file.
     *
     * @param array<string, string> $dotenvValues Raw .env values.
     * @param array<string, mixed> $configFileValues Decoded JSON config values.
     *
     * @return array<string, string>
     */
    public function resolveAiValues(array $dotenvValues, array $configFileValues): array
    {
        $realEnvironment = [];
        foreach (['SITE_CHECKER_AI_BASE_URL', 'SITE_CHECKER_AI_API_KEY', 'SITE_CHECKER_AI_MODEL'] as $key) {
            $realValue = getenv($key);
            if (is_string($realValue) && $realValue !== '') {
                $realEnvironment[$key] = $realValue;
            }
        }
        $sources = [
            [
                'aiBaseUrl' => $realEnvironment['SITE_CHECKER_AI_BASE_URL'] ?? null,
                'aiApiKey' => $realEnvironment['SITE_CHECKER_AI_API_KEY'] ?? null,
                'aiModel' => $realEnvironment['SITE_CHECKER_AI_MODEL'] ?? null,
            ],
            [
                'aiBaseUrl' => $dotenvValues['SITE_CHECKER_AI_BASE_URL'] ?? null,
                'aiApiKey' => $dotenvValues['SITE_CHECKER_AI_API_KEY'] ?? null,
                'aiModel' => $dotenvValues['SITE_CHECKER_AI_MODEL'] ?? null,
            ],
            [
                'aiBaseUrl' => is_string($configFileValues['aiBaseUrl'] ?? null)
                    ? $configFileValues['aiBaseUrl'] : null,
                'aiApiKey' => is_string($configFileValues['aiApiKey'] ?? null)
                    ? $configFileValues['aiApiKey'] : null,
                'aiModel' => is_string($configFileValues['aiModel'] ?? null)
                    ? $configFileValues['aiModel'] : null,
            ],
        ];
        foreach ($sources as $source) {
            if ($source['aiApiKey'] !== null && $source['aiApiKey'] !== '') {
                return array_filter(
                    $source,
                    static fn(?string $value): bool => $value !== null && $value !== '',
                );
            }
        }

        return [];
    }
}
