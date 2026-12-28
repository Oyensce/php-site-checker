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
     * Map real environment variables to config values. A .env file in the
     * working folder is only read for AI settings, never for other options,
     * so running in someone else's folder cannot change the report path.
     *
     * @return array<string, mixed>
     */
    public function configValues(): array
    {
        $intMap = [
            'SITE_CHECKER_CONCURRENCY' => 'concurrency',
            'SITE_CHECKER_TIMEOUT' => 'timeout',
            'SITE_CHECKER_CONNECT_TIMEOUT' => 'connectTimeout',
            'SITE_CHECKER_MAX_REDIRECTS' => 'maxRedirects',
            'SITE_CHECKER_RETRIES' => 'retries',
            'SITE_CHECKER_MAX_TIME' => 'maxTime',
            'SITE_CHECKER_SSL_WARN_DAYS' => 'sslWarnDays',
            'SITE_CHECKER_AI_TIMEOUT' => 'aiTimeout',
            'SITE_CHECKER_SITEMAP_MAX_URLS' => 'sitemapMaxUrls',
        ];
        $stringMap = [
            'SITE_CHECKER_METHOD' => 'method',
            'SITE_CHECKER_EXPECT_STATUS' => 'expectStatus',
            'SITE_CHECKER_FORMAT' => 'format',
            'SITE_CHECKER_OUTPUT' => 'output',
            'SITE_CHECKER_AI_LANGUAGE' => 'aiLanguage',
        ];
        $boolMap = [
            'SITE_CHECKER_QUIET' => 'quiet',
            'SITE_CHECKER_NO_COLOR' => 'noColor',
            'SITE_CHECKER_SHOW_QUERY' => 'showQuery',
            'SITE_CHECKER_BLOCK_PRIVATE_NETWORKS' => 'blockPrivateNetworks',
        ];

        $values = [];
        foreach ($intMap as $envKey => $configKey) {
            $realValue = getenv($envKey);
            if (!is_string($realValue) || $realValue === '') {
                continue;
            }
            if (preg_match('/^-?\d+$/', trim($realValue)) !== 1) {
                throw new \InvalidArgumentException(
                    "Environment variable {$envKey} must be a whole number, got '{$realValue}'.",
                );
            }
            $values[$configKey] = (int) trim($realValue);
        }
        foreach ($stringMap as $envKey => $configKey) {
            $realValue = getenv($envKey);
            if (is_string($realValue) && $realValue !== '') {
                $values[$configKey] = $realValue;
            }
        }
        foreach ($boolMap as $envKey => $configKey) {
            $realValue = getenv($envKey);
            if (!is_string($realValue) || $realValue === '') {
                continue;
            }
            $lowerValue = strtolower(trim($realValue));
            if (in_array($lowerValue, ['1', 'true', 'yes'], true)) {
                $values[$configKey] = true;
            } elseif (in_array($lowerValue, ['0', 'false', 'no'], true)) {
                $values[$configKey] = false;
            } else {
                throw new \InvalidArgumentException(
                    "Environment variable {$envKey} must be true or false, got '{$realValue}'.",
                );
            }
        }

        return $values;
    }

    /**
     * Resolve the AI base URL, API key, and model as one unit from a single
     * source. The source that provides the key also provides the base URL
     * and model, so a key is never sent to a base URL from another source
     * such as a .env or config file in the working folder.
     * Source order: real environment, then .env file. JSON config is never used.
     *
     * @param array<string, string> $dotenvValues Raw .env values.
     *
     * @return array<string, string>
     */
    public function resolveAiValues(array $dotenvValues): array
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
