<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use InvalidArgumentException;
use Oyensce\SiteChecker\Analysis\OpenAiCompatibleClient;
use Oyensce\SiteChecker\Check\CertificateInspector;
use Oyensce\SiteChecker\Check\Checker;
use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Check\CheckStatus;
use Oyensce\SiteChecker\Cli\Application;
use Oyensce\SiteChecker\Cli\ArgumentParser;
use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Config\EnvironmentFile;
use Oyensce\SiteChecker\Http\HttpClient;
use Oyensce\SiteChecker\Http\PrivateNetworkGuard;
use Oyensce\SiteChecker\Http\ProxyResolver;
use Oyensce\SiteChecker\Input\SitemapReader;
use Oyensce\SiteChecker\Input\UrlListReader;
use Oyensce\SiteChecker\Report\CsvReporter;
use Oyensce\SiteChecker\Report\JsonReporter;
use Oyensce\SiteChecker\Report\JUnitReporter;
use Oyensce\SiteChecker\Report\TableReporter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AuditFixesTest extends TestCase
{
    private function sampleResult(string $url, ?string $error = null): CheckResult
    {
        return new CheckResult($url, $url, 200, 10, $error, 1, null, CheckStatus::Ok, false);
    }

    public function testCheckerSynthesizesMissingAndMisalignedResults(): void
    {
        $client = new class implements HttpClient {
            public function checkUrls(array $urls, Config $config): array
            {
                return [new CheckResult(
                    'https://other.example/',
                    'https://other.example/',
                    200,
                    1,
                    null,
                    1,
                    null,
                    CheckStatus::Ok,
                    false,
                )];
            }
        };
        $outcome = (new Checker($client))->check(
            ['https://a.example/', 'https://b.example/'],
            new Config(),
        );

        self::assertCount(2, $outcome['results']);
        self::assertSame(2, $outcome['summary']['failed']);
        self::assertSame('https://a.example/', $outcome['results'][0]->url);
        self::assertSame('https://b.example/', $outcome['results'][1]->url);
    }

    public function testQueryAndCredentialsMaskedInAllReports(): void
    {
        $results = [$this->sampleResult('https://user:secret@example.com/p?token=abc&page=2#frag')];
        $summary = ['total' => 1, 'success' => 1, 'failed' => 0, 'slow' => 0, 'duration_ms' => 10];
        foreach ([new TableReporter(), new JsonReporter(), new CsvReporter(), new JUnitReporter()] as $reporter) {
            $output = $reporter->render($results, $summary, new Config());
            self::assertStringNotContainsString('secret', $output);
            self::assertStringNotContainsString('abc', $output);
            self::assertStringNotContainsString('page=2', $output);
            self::assertStringNotContainsString('frag', $output);
        }
        $shown = (new JsonReporter())->render($results, $summary, new Config(showQuery: true));
        self::assertStringContainsString('page=2', $shown);
        self::assertStringContainsString('token=***', $shown);
        self::assertStringNotContainsString('abc', $shown);
    }

    public function testControlCharactersStrippedFromOutput(): void
    {
        $results = [$this->sampleResult("https://example.com/\033[31mred", "bad \033[31merror\x07")];
        $summary = ['total' => 1, 'success' => 1, 'failed' => 0, 'slow' => 0, 'duration_ms' => 10];
        $output = (new TableReporter())->render($results, $summary, new Config());
        self::assertStringNotContainsString("\033[31m", $output);
        self::assertStringNotContainsString("\x07", $output);
    }

    public function testCsvSpaceFormulaAndJUnitControlAndJsonUtf8(): void
    {
        $summary = ['total' => 1, 'success' => 0, 'failed' => 1, 'slow' => 0, 'duration_ms' => 10];
        $csv = (new CsvReporter())->render(
            [$this->sampleResult('https://example.com/', ' =formula')],
            $summary,
            new Config(),
        );
        self::assertStringContainsString("' =formula", $csv);

        $junit = (new JUnitReporter())->render(
            [new CheckResult(
                'https://example.com/',
                'https://example.com/',
                500,
                1,
                "bad\x00xml",
                1,
                null,
                CheckStatus::Failed,
                false,
            )],
            $summary,
            new Config(),
        );
        self::assertNotFalse(simplexml_load_string($junit));
        self::assertStringNotContainsString("\x00", $junit);

        $json = (new JsonReporter())->render(
            [$this->sampleResult("https://example.com/\xFF\xFE")],
            $summary,
            new Config(),
        );
        $decoded = json_decode($json, true);
        self::assertIsArray($decoded);
        self::assertIsArray($decoded['results']);
        self::assertCount(1, $decoded['results']);
    }

    public function testConfigRejectsAiKeysBoundsAndEmptyOutput(): void
    {
        foreach ([
            [['ai' => true], []],
            [['aiApiKey' => 'x'], []],
            [[], ['output' => '']],
            [[], ['timeout' => 9999]],
            [[], ['aiTimeout' => 9999]],
            [[], ['sslWarnDays' => 99999]],
        ] as [$fileValues, $cliValues]) {
            try {
                Config::fromValues($fileValues, $cliValues);
                self::fail('Invalid config was accepted: ' . json_encode([$fileValues, $cliValues]));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testEnvironmentValidationAndDotenvScope(): void
    {
        $names = ['SITE_CHECKER_TIMEOUT', 'SITE_CHECKER_QUIET', 'SITE_CHECKER_OUTPUT'];
        $previous = [];
        foreach ($names as $name) {
            $previous[$name] = getenv($name);
            putenv($name);
        }
        try {
            putenv('SITE_CHECKER_TIMEOUT=5abc');
            try {
                (new EnvironmentFile())->configValues();
                self::fail('Bad env integer was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('SITE_CHECKER_TIMEOUT', $exception->getMessage());
            }
            putenv('SITE_CHECKER_TIMEOUT=7');
            putenv('SITE_CHECKER_QUIET=yes');
            $values = (new EnvironmentFile())->configValues();
            self::assertSame(7, $values['timeout']);
            self::assertTrue($values['quiet']);
        } finally {
            foreach ($previous as $name => $value) {
                $value === false ? putenv($name) : putenv($name . '=' . $value);
            }
        }
    }

    public function testProxyMatrix(): void
    {
        $resolver = new ProxyResolver([
            'http_proxy' => 'http://proxy-http:3128',
            'https_proxy' => 'http://proxy-https:3128',
            'all_proxy' => 'http://proxy-all:3128',
            'no_proxy' => 'example.com,10.0.0.0/8,[::1]:8443,internal.test:8080',
        ]);
        self::assertSame('http://proxy-http:3128', $resolver->proxyForUrl('http://site.test/'));
        self::assertSame('http://proxy-https:3128', $resolver->proxyForUrl('https://site.test/'));
        self::assertNull($resolver->proxyForUrl('https://sub.example.com/'));
        self::assertNull($resolver->proxyForUrl('http://10.1.2.3/'));
        self::assertNull($resolver->proxyForUrl('http://internal.test:8080/'));
        self::assertSame('http://proxy-http:3128', $resolver->proxyForUrl('http://internal.test:9090/'));
        self::assertNull($resolver->proxyForUrl('http://localhost/'));

        $star = new ProxyResolver(['https_proxy' => 'http://p:1', 'no_proxy' => '*']);
        self::assertNull($star->proxyForUrl('https://anything.test/'));
        $allOnly = new ProxyResolver(['all_proxy' => 'http://proxy-all:3128']);
        self::assertSame('http://proxy-all:3128', $allOnly->proxyForUrl('https://site.test/'));
    }

    public function testPrivateNetworkGuard(): void
    {
        $guard = new PrivateNetworkGuard(
            static fn(string $host): array => $host === 'internal.test' ? ['192.168.1.5'] : ['93.184.216.34'],
        );
        self::assertTrue($guard->isBlockedUrl('http://127.0.0.1/admin'));
        self::assertTrue($guard->isBlockedUrl('http://169.254.169.254/latest/meta-data'));
        self::assertTrue($guard->isBlockedUrl('http://[::1]/'));
        self::assertTrue($guard->isBlockedUrl('http://internal.test/'));
        self::assertTrue($guard->isBlockedUrl('http://localhost/'));
        self::assertFalse($guard->isBlockedUrl('https://public.test/'));
        self::assertFalse($guard->isBlockedUrl('https://93.184.216.34/'));
    }

    public function testCertificateInspectorUtcAndNotYetValid(): void
    {
        $inspector = new CertificateInspector();
        $now = (int) strtotime('2026-01-01 00:00:00 UTC');
        $info = $inspector->inspect(
            [['Start date' => 'Dec  1 00:00:00 2025 GMT', 'Expire date' => 'Jan 31 00:00:00 2026 GMT']],
            'https://example.com/',
            $now,
        );
        self::assertSame(30, $info['daysRemaining']);
        self::assertFalse($info['isNotYetValid']);

        $future = $inspector->inspect(
            [['Start date' => 'Feb  1 00:00:00 2026 GMT', 'Expire date' => 'Mar  1 00:00:00 2026 GMT']],
            'https://example.com/',
            $now,
        );
        self::assertTrue($future['isNotYetValid']);
        self::assertNull($inspector->daysRemaining([], 'http://example.com/'));
        self::assertNull($inspector->inspect(
            [['Expire date' => 'not a date']],
            'https://example.com/',
            $now,
        )['daysRemaining']);
    }

    public function testArgumentParserSeparatorHelpAndNegations(): void
    {
        $parser = new ArgumentParser();
        $parsed = $parser->parse(['--', '--weird-name.txt']);
        self::assertSame('--weird-name.txt', $parsed['inputPath']);

        $parsed = $parser->parse(['--help', '--bogus']);
        self::assertTrue($parsed['shouldShowHelp']);

        $parsed = $parser->parse(['--show-query', '--block-private-networks', '--sitemap=map.xml']);
        self::assertTrue($parsed['options']['showQuery']);
        self::assertTrue($parsed['options']['blockPrivateNetworks']);
        self::assertSame('map.xml', $parsed['sitemapPath']);

        try {
            $parser->parse(['--output=']);
            self::fail('Empty option value was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    public function testUrlListReaderBomAndDirectory(): void
    {
        $reader = new UrlListReader();
        self::assertSame(
            ['https://example.com/'],
            $reader->parseLines(["\xEF\xBB\xBFhttps://example.com/\n"]),
        );
        try {
            $stream = fopen('php://temp', 'r+');
            self::assertIsResource($stream);
            $reader->read(sys_get_temp_dir(), $stream);
            self::fail('Directory input was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    public function testAiBaseUrlValidation(): void
    {
        $client = new OpenAiCompatibleClient(new ProxyResolver([]));
        foreach ([
            'https://',
            'https://user:pass@provider.example/v1',
            'https://provider.example/v1?x=1',
            'http://provider.example/v1',
        ] as $baseUrl) {
            try {
                $client->analyze(
                    ['model' => 'm', 'messages' => []],
                    new Config(aiBaseUrl: $baseUrl, aiApiKey: 'key', aiModel: 'm'),
                );
                self::fail("Bad AI base URL was accepted: {$baseUrl}");
            } catch (RuntimeException) {
                self::addToAssertionCount(1);
            }
        }
        try {
            $client->analyze(
                ['model' => 'm', 'messages' => []],
                new Config(aiBaseUrl: 'https://provider.example/v1', aiApiKey: "key\r\nInjected: 1", aiModel: 'm'),
            );
            self::fail('CRLF API key was accepted.');
        } catch (RuntimeException) {
            self::addToAssertionCount(1);
        }
    }

    public function testSitemapReaderFileIndexLimitAndXxe(): void
    {
        $directory = sys_get_temp_dir() . '/sitemap-test-' . bin2hex(random_bytes(4));
        mkdir($directory);
        try {
            file_put_contents(
                $directory . '/pages.xml',
                '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
                . '<url><loc>https://example.com/a?x=1&amp;y=2</loc></url>'
                . '<url><loc>https://example.com/b</loc></url>'
                . '<url><loc>https://example.com/a?x=1&amp;y=2</loc></url></urlset>',
            );
            file_put_contents(
                $directory . '/index.xml',
                '<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
                . '<sitemap><loc>pages.xml</loc></sitemap></sitemapindex>',
            );
            $reader = new SitemapReader(new ProxyResolver([]));
            self::assertSame(
                ['https://example.com/a?x=1&y=2', 'https://example.com/b'],
                $reader->read($directory . '/index.xml', 5000),
            );
            self::assertSame(
                ['https://example.com/a?x=1&y=2'],
                $reader->read($directory . '/pages.xml', 1),
            );

            file_put_contents(
                $directory . '/xxe.xml',
                '<?xml version="1.0"?><!DOCTYPE urlset [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
                . '<urlset><url><loc>&xxe;</loc></url></urlset>',
            );
            try {
                $reader->read($directory . '/xxe.xml', 5000);
                self::fail('XXE sitemap was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        } finally {
            foreach (glob($directory . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }

    public function testHelpNamesThePharWhenRunningAsPhar(): void
    {
        $stdout = fopen('php://temp', 'r+b');
        $stderr = fopen('php://temp', 'r+b');
        $stdin = fopen('php://temp', 'r+b');
        self::assertIsResource($stdout);
        self::assertIsResource($stderr);
        self::assertIsResource($stdin);

        $exitCode = (new Application(programName: 'php site-checker.phar'))
            ->run(['--help'], $stdout, $stderr, $stdin);
        rewind($stdout);
        $help = (string) stream_get_contents($stdout);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('php site-checker.phar [urls.txt] [options]', $help);
        self::assertStringNotContainsString('php bin/site-checker', $help);
        self::assertStringContainsString('Default 14.', $help);
    }
}
