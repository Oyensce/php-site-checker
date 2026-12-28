<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Check\CheckStatus;
use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Report\CsvReporter;
use Oyensce\SiteChecker\Report\JsonReporter;
use Oyensce\SiteChecker\Report\JUnitReporter;
use Oyensce\SiteChecker\Report\TableReporter;
use PHPUnit\Framework\TestCase;

final class ReporterTest extends TestCase
{
    /**
     * @return list<CheckResult>
     */
    private function sampleResults(): array
    {
        return [
            new CheckResult(
                'https://user:secret@example.com/ok',
                'https://user:secret@example.com/ok',
                200,
                120,
                null,
                1,
                90,
                CheckStatus::Ok,
                false,
            ),
            new CheckResult(
                '=formula',
                '=formula',
                null,
                0,
                'Bad <url> & "quotes"',
                0,
                null,
                CheckStatus::Failed,
                false,
            ),
        ];
    }

    /**
     * @return array{total: int, success: int, failed: int, slow: int, duration_ms: int}
     */
    private function sampleSummary(): array
    {
        return ['total' => 2, 'success' => 1, 'failed' => 1, 'slow' => 0, 'duration_ms' => 130];
    }

    public function testTableMasksCredentialsAndShowsSummary(): void
    {
        $output = (new TableReporter())->render(
            $this->sampleResults(),
            $this->sampleSummary(),
            new Config(noColor: true),
        );

        self::assertStringContainsString('https://***@example.com/ok', $output);
        self::assertStringNotContainsString('secret', $output);
        self::assertStringContainsString('Total: 2, success: 1, failed: 1, slow: 0', $output);
    }

    public function testTableQuietHidesSummary(): void
    {
        $output = (new TableReporter())->render(
            $this->sampleResults(),
            $this->sampleSummary(),
            new Config(noColor: true, quiet: true),
        );

        self::assertStringNotContainsString('Total:', $output);
    }

    public function testTableColorOnlyForTerminalOutput(): void
    {
        $previousNoColor = getenv('NO_COLOR');
        putenv('NO_COLOR');
        try {
            $config = new Config();
            self::assertTrue(TableReporter::resolveColorEnabled(true, false, $config));
            self::assertFalse(TableReporter::resolveColorEnabled(false, false, $config));
            self::assertFalse(TableReporter::resolveColorEnabled(true, true, $config));
            self::assertFalse(TableReporter::resolveColorEnabled(true, false, new Config(noColor: true)));

            putenv('NO_COLOR=1');
            self::assertFalse(TableReporter::resolveColorEnabled(true, false, $config));
            putenv('NO_COLOR');

            $colored = (new TableReporter(true))->render($this->sampleResults(), $this->sampleSummary(), $config);
            self::assertStringContainsString("\033[32m200\033[0m", $colored);

            $plain = (new TableReporter())->render($this->sampleResults(), $this->sampleSummary(), $config);
            self::assertStringNotContainsString("\033[", $plain);
        } finally {
            if ($previousNoColor === false) {
                putenv('NO_COLOR');
            } else {
                putenv('NO_COLOR=' . $previousNoColor);
            }
        }
    }

    public function testJsonIsMachineReadableAndMasked(): void
    {
        $output = (new JsonReporter())->render($this->sampleResults(), $this->sampleSummary(), new Config());
        $decoded = json_decode($output, true);

        self::assertIsArray($decoded);
        self::assertIsArray($decoded['results'] ?? null);
        self::assertIsArray($decoded['results'][0] ?? null);
        self::assertSame(200, $decoded['results'][0]['status'] ?? null);
        self::assertSame(90, $decoded['results'][0]['ssl_days_remaining'] ?? null);
        self::assertStringNotContainsString('secret', $output);
    }

    public function testCsvNeutralizesFormulaCells(): void
    {
        $output = (new CsvReporter())->render($this->sampleResults(), $this->sampleSummary(), new Config());

        self::assertStringContainsString("'=formula", $output);
        self::assertStringNotContainsString('secret', $output);
    }

    public function testJUnitEscapesXml(): void
    {
        $output = (new JUnitReporter())->render($this->sampleResults(), $this->sampleSummary(), new Config());

        self::assertStringContainsString('tests="2" failures="1"', $output);
        self::assertStringContainsString('Bad &lt;url&gt; &amp; &quot;quotes&quot;', $output);
        self::assertStringNotContainsString('secret', $output);
        self::assertNotFalse(simplexml_load_string($output));
    }

    public function testSslFailureReasonShowsInEveryFormat(): void
    {
        // A 200 that fails only because the certificate is close to expiry
        // must say why, in every format.
        $results = [new CheckResult(
            'https://example.com/ok',
            'https://example.com/ok',
            200,
            50,
            null,
            1,
            10,
            CheckStatus::Failed,
            false,
            null,
            false,
            'SSL certificate expires in 10 days.',
        )];
        $summary = ['total' => 1, 'success' => 0, 'failed' => 1, 'slow' => 0, 'duration_ms' => 50];

        foreach ([new TableReporter(), new JsonReporter(), new CsvReporter(), new JUnitReporter()] as $reporter) {
            $output = $reporter->render($results, $summary, new Config());
            self::assertStringContainsString(
                'SSL certificate expires in 10 days.',
                $output,
                $reporter::class . ' hides the failure reason',
            );
        }
    }
}
