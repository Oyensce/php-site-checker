<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Cli;

use InvalidArgumentException;
use Oyensce\SiteChecker\Analysis\AnalysisClient;
use Oyensce\SiteChecker\Analysis\OpenAiCompatibleClient;
use Oyensce\SiteChecker\Analysis\PromptBuilder;
use Oyensce\SiteChecker\Analysis\Redactor;
use Oyensce\SiteChecker\Check\Checker;
use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Config\ConfigLoader;
use Oyensce\SiteChecker\Config\EnvironmentFile;
use Oyensce\SiteChecker\Http\CurlMultiClient;
use Oyensce\SiteChecker\Input\SitemapReader;
use Oyensce\SiteChecker\Input\UrlListReader;
use Oyensce\SiteChecker\Report\CsvReporter;
use Oyensce\SiteChecker\Report\JsonReporter;
use Oyensce\SiteChecker\Report\JUnitReporter;
use Oyensce\SiteChecker\Report\Reporter;
use Oyensce\SiteChecker\Report\TableReporter;
use ValueError;

final class Application
{
    public const VERSION = '3.1.1';

    public function __construct(
        private readonly ArgumentParser $argumentParser = new ArgumentParser(),
        private readonly ConfigLoader $configLoader = new ConfigLoader(),
        private readonly UrlListReader $urlListReader = new UrlListReader(),
        private readonly Checker $checker = new Checker(new CurlMultiClient(userAgent: 'php-site-checker/' . self::VERSION)),
        private readonly SitemapReader $sitemapReader = new SitemapReader(),
        private readonly EnvironmentFile $environmentFile = new EnvironmentFile(),
        private readonly PromptBuilder $promptBuilder = new PromptBuilder(),
        private readonly AnalysisClient $analysisClient = new OpenAiCompatibleClient(),
        private readonly Redactor $redactor = new Redactor(),
        private readonly ?string $programName = null,
    ) {}

    // Help and errors name the file the user actually ran: the PHAR must
    // not tell its user to run php bin/site-checker.
    private function programName(): string
    {
        if ($this->programName !== null) {
            return $this->programName;
        }

        return class_exists(\Phar::class, false) && \Phar::running(false) !== ''
            ? 'php site-checker.phar'
            : 'php bin/site-checker';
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
            $dotenvValues = $this->environmentFile->load(getcwd() . '/.env');
            $environmentValues = $this->environmentFile->configValues();
            // AI key, base URL, and model come from one source only:
            // the real environment or the .env file, never JSON config.
            $aiValues = $this->environmentFile->resolveAiValues($dotenvValues);
            $config = Config::fromValues(
                $fileValues,
                $parsed['options'],
                array_merge($environmentValues, $aiValues),
            );

            $inputPath = $parsed['inputPath'];
            if ($parsed['sitemapPath'] !== null && $inputPath !== null) {
                throw new InvalidArgumentException(
                    'Give either a URL file or --sitemap, not both.',
                );
            }
            if ($inputPath === null && $parsed['sitemapPath'] === null && stream_isatty($stdinStream)) {
                throw new InvalidArgumentException(
                    'No URL file given. Pass a file path, or pipe URLs in, for example: '
                    . 'echo https://example.com | ' . $this->programName(),
                );
            }
            $urls = $parsed['sitemapPath'] !== null
                ? $this->sitemapReader->read(
                    $parsed['sitemapPath'],
                    $config->sitemapMaxUrls,
                    $config->blockPrivateNetworks,
                )
                : $this->urlListReader->read($inputPath, $stdinStream);
            $outcome = $this->checker->check($urls, $config);
            $report = $this->reporterFor($config, $stdoutStream)
                ->render($outcome['results'], $outcome['summary'], $config);

            if ($config->outputPath !== null) {
                if (@file_put_contents($config->outputPath, $report) === false) {
                    throw new InvalidArgumentException(
                        "Cannot write report to '{$config->outputPath}'. Check the folder given to --output.",
                    );
                }
            } else {
                fwrite($stdoutStream, $report);
            }

            $this->runAiAnalysis($outcome['results'], $config, $stdoutStream, $stderrStream);

            return $outcome['summary']['failed'] > 0
                ? ExitCode::Failure->value
                : ExitCode::Success->value;
        } catch (InvalidArgumentException | ValueError $exception) {
            fwrite($stderrStream, 'Error: ' . CheckResult::cleanText($exception->getMessage()) . "\n");

            return ExitCode::Usage->value;
        }
    }


    /**
     * @param list<\Oyensce\SiteChecker\Check\CheckResult> $results
     * @param resource $stdoutStream
     * @param resource $stderrStream
     */
    private function runAiAnalysis(array $results, Config $config, mixed $stdoutStream, mixed $stderrStream): void
    {
        if (!$config->ai && !$config->aiDryRun) {
            return;
        }
        // Machine-readable formats keep stdout parseable; analysis goes to stderr.
        $analysisStream = $config->format === 'table' && $config->outputPath === null
            ? $stdoutStream
            : $stderrStream;
        $payload = $this->promptBuilder->build($results, $config);
        if ($payload === null) {
            fwrite($analysisStream, "AI analysis: no failed, slow, or expiring URLs, so no AI request was sent.\n");

            return;
        }
        if ($config->aiDryRun) {
            $payloadJson = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            fwrite($analysisStream, "AI dry run, nothing was sent. Payload:\n"
                . ($payloadJson === false ? '{}' : $payloadJson) . "\n");

            return;
        }
        if ($config->aiBaseUrl === null || $config->aiApiKey === null || $config->aiModel === null) {
            fwrite($stderrStream, 'Warning: AI analysis skipped. Set SITE_CHECKER_AI_BASE_URL, '
                . "SITE_CHECKER_AI_API_KEY, and SITE_CHECKER_AI_MODEL.\n");

            return;
        }
        try {
            $reply = $this->analysisClient->analyze($payload, $config);
        } catch (\RuntimeException $exception) {
            fwrite($stderrStream, 'Warning: AI analysis unavailable. ' . $exception->getMessage() . "\n");

            return;
        }
        fwrite($analysisStream, "AI suggestion (can be wrong):\n"
            . $this->redactor->stripControlCharacters($reply) . "\n");
    }

    /**
     * @param resource $stdoutStream
     */
    private function reporterFor(Config $config, mixed $stdoutStream): Reporter
    {
        return match ($config->format) {
            'json' => new JsonReporter(),
            'csv' => new CsvReporter(),
            'junit' => new JUnitReporter(),
            default => new TableReporter(TableReporter::resolveColorEnabled(
                stream_isatty($stdoutStream),
                $config->outputPath !== null,
                $config,
            )),
        };
    }

    private function helpText(): string
    {
        $program = $this->programName();

        return <<<TEXT
        php-site-checker checks HTTP status and response time for a list of URLs.

        Usage:
          {$program} [urls.txt] [options]
          echo https://example.com | {$program} [options]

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
          --ssl-warn-days=N   Fail when the SSL certificate has N days or fewer left. Default 14.
          --sitemap=FILE|URL  Read page URLs from a sitemap.xml file or URL.
          --sitemap-max-urls=N
                              Most URLs to take from a sitemap. Default 5000.
          --show-query        Show query strings in reports (secrets still masked).
          --block-private-networks
                              Refuse hosts on private or reserved networks.
          --config=FILE       JSON config file. CLI options win over config values.
          --ai                Ask an AI provider about failed, slow, or expiring URLs.
          --ai-dry-run        Print the AI payload and send nothing.
          --ai-language=en|id AI answer language. Default en.
          --ai-timeout=SECONDS
                              AI request timeout. Default 30.
          --quiet             Hide the summary line in table format.
          --no-color          Disable colors. The NO_COLOR variable does the same.
          --help              Show this help.
          --version           Show the version.

        Exit codes: 0 all checks passed, 1 at least one check failed, 2 bad input or option.

        TEXT;
    }
}
