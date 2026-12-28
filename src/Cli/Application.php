<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Cli;

use InvalidArgumentException;
use Oyensce\SiteChecker\Check\Checker;
use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Config\ConfigLoader;
use Oyensce\SiteChecker\Http\CurlMultiClient;
use Oyensce\SiteChecker\Input\UrlListReader;
use Oyensce\SiteChecker\Report\CsvReporter;
use Oyensce\SiteChecker\Report\JsonReporter;
use Oyensce\SiteChecker\Report\JUnitReporter;
use Oyensce\SiteChecker\Report\Reporter;
use Oyensce\SiteChecker\Report\TableReporter;

final class Application
{
    public const VERSION = '3.0.0';

    public function __construct(
        private readonly ArgumentParser $argumentParser = new ArgumentParser(),
        private readonly ConfigLoader $configLoader = new ConfigLoader(),
        private readonly UrlListReader $urlListReader = new UrlListReader(),
        private readonly Checker $checker = new Checker(new CurlMultiClient()),
    ) {
    }

    /**
     * @param list<string> $arguments Arguments without the program name.
     * @param resource $stdoutStream
     * @param resource $stderrStream
     * @param resource $stdinStream
     */
    public function run(array $arguments, mixed $stdoutStream, mixed $stderrStream, mixed $stdinStream): int
    {
        try {
            $parsed = $this->argumentParser->parse($arguments);
            if ($parsed['shouldShowHelp']) {
                fwrite($stdoutStream, $this->helpText());

                return ExitCode::Success->value;
            }
            if ($parsed['shouldShowVersion']) {
                fwrite($stdoutStream, 'php-site-checker ' . self::VERSION . "\n");

                return ExitCode::Success->value;
            }

            $fileValues = $parsed['configPath'] === null
                ? []
                : $this->configLoader->load($parsed['configPath']);
            $config = Config::fromValues($fileValues, $parsed['options']);

            $inputPath = $parsed['inputPath'];
            if ($inputPath === null && stream_isatty($stdinStream)) {
                throw new InvalidArgumentException(
                    'No URL file given. Pass a file path, or pipe URLs in, for example: '
                    . 'echo https://example.com | php bin/site-checker',
                );
            }
            $urls = $this->urlListReader->read($inputPath, $stdinStream);
            $outcome = $this->checker->check($urls, $config);
            $report = $this->reporterFor($config->format)
                ->render($outcome['results'], $outcome['summary'], $config);

            if ($config->outputPath !== null) {
                if (file_put_contents($config->outputPath, $report) === false) {
                    throw new InvalidArgumentException(
                        "Cannot write report to '{$config->outputPath}'. Check the folder given to --output.",
                    );
                }
            } else {
                fwrite($stdoutStream, $report);
            }

            return $outcome['summary']['failed'] > 0
                ? ExitCode::Failure->value
                : ExitCode::Success->value;
        } catch (InvalidArgumentException $exception) {
            fwrite($stderrStream, 'Error: ' . $exception->getMessage() . "\n");

            return ExitCode::Usage->value;
        }
    }

    private function reporterFor(string $format): Reporter
    {
        return match ($format) {
            'json' => new JsonReporter(),
            'csv' => new CsvReporter(),
            'junit' => new JUnitReporter(),
            default => new TableReporter(),
        };
    }

    private function helpText(): string
    {
        return <<<TEXT
        php-site-checker checks HTTP status and response time for a list of URLs.

        Usage:
          php bin/site-checker [urls.txt] [options]
          echo https://example.com | php bin/site-checker [options]

        Input:
          urls.txt            File with one URL per line. Blank lines and # comments are ignored.
          -                   Read URLs from stdin. Also the default when stdin is piped.

        Options:
          --concurrency=N     URLs checked at the same time, 1 to 50. Default 5.
          --timeout=SECONDS   Timeout per URL. Default 10.
          --connect-timeout=SECONDS
                              Connection timeout. Default 5.
          --max-redirects=N   Redirects to follow. Default 5.
          --retries=N         Retries for connection failures, timeouts, and 5xx. Default 0.
          --method=GET|HEAD   Request method. HEAD falls back to GET on 405. Default GET.
          --expect-status=200,301
                              Status codes that count as success. Default: below 400.
          --max-time=MS       Mark responses slower than this as slow and failed.
          --format=FORMAT     table, json, csv, or junit. Default table.
          --json              Same as --format=json.
          --output=FILE       Write the report to a file instead of stdout.
          --ssl-warn-days=N   Fail when the SSL certificate has N days or fewer left. Default 30.
          --config=FILE       JSON config file. CLI options win over config values.
          --quiet             Hide the summary line in table format.
          --no-color          Disable colors. The NO_COLOR variable does the same.
          --help              Show this help.
          --version           Show the version.

        Exit codes: 0 all checks passed, 1 at least one check failed, 2 bad input or option.

        TEXT;
    }
}
