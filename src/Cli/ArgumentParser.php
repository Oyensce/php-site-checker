<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Cli;

use InvalidArgumentException;

final class ArgumentParser
{
    /** @var array<string, string> CLI option name to config key, for options that take a value. */
    private const VALUE_OPTIONS = [
        'concurrency' => 'concurrency',
        'timeout' => 'timeout',
        'connect-timeout' => 'connectTimeout',
        'max-redirects' => 'maxRedirects',
        'retries' => 'retries',
        'method' => 'method',
        'expect-status' => 'expectStatus',
        'max-time' => 'maxTime',
        'format' => 'format',
        'output' => 'output',
        'ssl-warn-days' => 'sslWarnDays',
        'ai-language' => 'aiLanguage',
        'ai-timeout' => 'aiTimeout',
        'sitemap-max-urls' => 'sitemapMaxUrls',
        'config' => 'config',
        'sitemap' => 'sitemap',
    ];

    /** @var list<string> */
    private const INT_OPTIONS = [
        'concurrency', 'timeout', 'connectTimeout', 'maxRedirects', 'retries', 'maxTime', 'sslWarnDays', 'aiTimeout', 'sitemapMaxUrls',
    ];

    /**
     * @param list<string> $arguments Arguments without the program name.
     *
     * @return array{inputPath: ?string, configPath: ?string, sitemapPath: ?string,
     *               options: array<string, mixed>, shouldShowHelp: bool, shouldShowVersion: bool}
     */
    public function parse(array $arguments): array
    {
        $inputPath = null;
        $configPath = null;
        $sitemapPath = null;
        $shouldTreatAsPath = false;
        $options = [];
        $shouldShowHelp = false;
        $shouldShowVersion = false;

        $index = 0;
        $argumentCount = count($arguments);
        while ($index < $argumentCount) {
            $argument = $arguments[$index];
            if ($shouldTreatAsPath) {
                if ($inputPath === null) {
                    $inputPath = $argument;
                } else {
                    throw new InvalidArgumentException(
                        'Only one URL file can be given. Merge the files or run the checker twice.',
                    );
                }
            } elseif ($argument === '--') {
                $shouldTreatAsPath = true;
            } elseif ($argument === '--help' || $argument === '-h') {
                // Help wins over anything after it, like most command line tools.
                return [
                    'inputPath' => null, 'configPath' => null, 'sitemapPath' => null,
                    'options' => [], 'shouldShowHelp' => true, 'shouldShowVersion' => false,
                ];
            } elseif ($argument === '--version' || $argument === '-V') {
                return [
                    'inputPath' => null, 'configPath' => null, 'sitemapPath' => null,
                    'options' => [], 'shouldShowHelp' => false, 'shouldShowVersion' => true,
                ];
            } elseif ($argument === '--json') {
                $options['format'] = 'json';
            } elseif ($argument === '--quiet') {
                $options['quiet'] = true;
            } elseif ($argument === '--no-color') {
                $options['noColor'] = true;
            } elseif ($argument === '--ai') {
                $options['ai'] = true;
            } elseif ($argument === '--ai-dry-run') {
                $options['aiDryRun'] = true;
            } elseif ($argument === '--show-query') {
                $options['showQuery'] = true;
            } elseif ($argument === '--hide-query') {
                $options['showQuery'] = false;
            } elseif ($argument === '--block-private-networks') {
                $options['blockPrivateNetworks'] = true;
            } elseif ($argument === '--allow-private-networks') {
                $options['blockPrivateNetworks'] = false;
            } elseif ($argument === '--color') {
                $options['noColor'] = false;
            } elseif ($argument === '--no-quiet') {
                $options['quiet'] = false;
            } elseif (str_starts_with($argument, '--')) {
                $optionText = substr($argument, 2);
                $equalsPosition = strpos($optionText, '=');
                if ($equalsPosition === false) {
                    $optionName = $optionText;
                    $optionValue = $arguments[$index + 1] ?? null;
                    if ($optionValue === null || str_starts_with($optionValue, '--')) {
                        throw new InvalidArgumentException(
                            "Option --{$optionName} needs a value, for example --{$optionName}=5.",
                        );
                    }
                    $index++;
                } else {
                    $optionName = substr($optionText, 0, $equalsPosition);
                    $optionValue = substr($optionText, $equalsPosition + 1);
                }
                if ($optionValue === '') {
                    throw new InvalidArgumentException(
                        "Option --{$optionName} needs a value, for example --{$optionName}=5.",
                    );
                }
                if (!isset(self::VALUE_OPTIONS[$optionName])) {
                    throw new InvalidArgumentException(
                        "Unknown option --{$optionName}. Run with --help to see valid options.",
                    );
                }
                $configKey = self::VALUE_OPTIONS[$optionName];
                if ($configKey === 'config') {
                    $configPath = $optionValue;
                } elseif ($configKey === 'sitemap') {
                    $sitemapPath = $optionValue;
                } elseif (in_array($configKey, self::INT_OPTIONS, true)) {
                    if (!preg_match('/^-?\d+$/', $optionValue)) {
                        throw new InvalidArgumentException(
                            "Option --{$optionName} must be a whole number, got '{$optionValue}'.",
                        );
                    }
                    $options[$configKey] = (int) $optionValue;
                } else {
                    $options[$configKey] = $optionValue;
                }
            } elseif (str_starts_with($argument, '-') && $argument !== '-') {
                throw new InvalidArgumentException(
                    "Unknown option {$argument}. Run with --help to see valid options.",
                );
            } elseif ($inputPath === null) {
                $inputPath = $argument;
            } else {
                throw new InvalidArgumentException(
                    'Only one URL file can be given. Merge the files or run the checker twice.',
                );
            }
            $index++;
        }

        return [
            'inputPath' => $inputPath,
            'configPath' => $configPath,
            'sitemapPath' => $sitemapPath,
            'options' => $options,
            'shouldShowHelp' => $shouldShowHelp,
            'shouldShowVersion' => $shouldShowVersion,
        ];
    }
}
