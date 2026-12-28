<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Integration;

use PHPUnit\Framework\TestCase;

final class CliIntegrationTest extends TestCase
{
    /** @var resource|null */
    private static mixed $serverProcess = null;

    /** @var array<int, resource> */
    private static array $serverPipes = [];

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        $port = random_int(20000, 45000);
        self::$baseUrl = "http://127.0.0.1:{$port}";
        $rootPath = dirname(__DIR__, 2);
        $process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", $rootPath . '/tests/Fixtures/server.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            self::$serverPipes,
            $rootPath,
        );
        self::assertIsResource($process);
        self::$serverProcess = $process;

        $isReady = false;
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $socket = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.2);
            if ($socket !== false) {
                fclose($socket);
                $isReady = true;
                break;
            }
            usleep(100000);
        }
        self::assertTrue($isReady, 'Local test server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$serverPipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        if (is_resource(self::$serverProcess)) {
            proc_terminate(self::$serverProcess);
            proc_close(self::$serverProcess);
        }
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runCli(array $arguments, string $stdinText = '', ?string $workingDirectory = null): array
    {
        $rootPath = dirname(__DIR__, 2);
        $process = proc_open(
            array_merge([PHP_BINARY, $rootPath . '/bin/site-checker'], $arguments),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $workingDirectory ?? $rootPath,
        );
        self::assertIsResource($process);
        fwrite($pipes[0], $stdinText);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [
            'exitCode' => proc_close($process),
            'stdout' => $stdout === false ? '' : $stdout,
            'stderr' => $stderr === false ? '' : $stderr,
        ];
    }

    private function writeUrlsFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'urls-');
        self::assertNotFalse($path);
        file_put_contents($path, $contents);

        return $path;
    }

    public function testStatusesRedirectAndJson(): void
    {
        $path = $this->writeUrlsFile(implode("\n", [
            self::$baseUrl . '/ok',
            self::$baseUrl . '/missing',
            self::$baseUrl . '/error',
            self::$baseUrl . '/redirect',
            'ftp://example.com/file',
        ]) . "\n");

        $run = $this->runCli([$path, '--concurrency=2', '--json']);
        unlink($path);
        $decoded = $this->decodeReport($run['stdout']);

        self::assertSame(1, $run['exitCode']);
        self::assertSame(200, $decoded['results'][0]['status']);
        self::assertSame(404, $decoded['results'][1]['status']);
        self::assertSame(500, $decoded['results'][2]['status']);
        self::assertSame(200, $decoded['results'][3]['status']);
        self::assertIsString($decoded['results'][3]['final_url']);
        self::assertStringEndsWith('/ok', $decoded['results'][3]['final_url']);
        self::assertNull($decoded['results'][4]['status']);
        self::assertSame(5, $decoded['summary']['total']);
    }

    public function testRedirectLoopFails(): void
    {
        $run = $this->runCli(['--json'], self::$baseUrl . "/loop\n");
        $decoded = $this->decodeReport($run['stdout']);

        self::assertSame(1, $run['exitCode']);
        self::assertSame('failed', $decoded['results'][0]['result']);
        self::assertNotNull($decoded['results'][0]['error']);
    }

    public function testTimeoutAndRunContinues(): void
    {
        $path = $this->writeUrlsFile(self::$baseUrl . "/slow\n" . self::$baseUrl . "/ok\n");
        $run = $this->runCli([$path, '--timeout=2', '--concurrency=1', '--json']);
        unlink($path);
        $decoded = $this->decodeReport($run['stdout']);

        self::assertSame(1, $run['exitCode']);
        self::assertNull($decoded['results'][0]['status']);
        self::assertSame(200, $decoded['results'][1]['status']);
    }

    public function testHeadFallsBackToGetOn405(): void
    {
        $run = $this->runCli(['--method=HEAD', '--json'], self::$baseUrl . "/head405\n");
        $decoded = $this->decodeReport($run['stdout']);

        self::assertSame(0, $run['exitCode']);
        self::assertSame(200, $decoded['results'][0]['status']);
        self::assertSame(2, $decoded['results'][0]['attempts']);
    }

    public function testRetriesOn500(): void
    {
        $run = $this->runCli(['--retries=2', '--json'], self::$baseUrl . "/error\n");
        $decoded = $this->decodeReport($run['stdout']);

        self::assertSame(1, $run['exitCode']);
        self::assertSame(3, $decoded['results'][0]['attempts']);
    }

    public function testExpectStatusAndMaxTime(): void
    {
        $run = $this->runCli(['--expect-status=404', '--json'], self::$baseUrl . "/missing\n");
        self::assertSame(0, $run['exitCode']);

        $slowRun = $this->runCli(['--max-time=1000', '--timeout=5', '--json'], self::$baseUrl . "/slow\n");
        $decoded = $this->decodeReport($slowRun['stdout']);
        self::assertSame(1, $slowRun['exitCode']);
        self::assertTrue($decoded['results'][0]['slow']);
    }

    public function testWrongFileExitsWithCode2(): void
    {
        $run = $this->runCli(['/path/that/does/not/exist.txt']);

        self::assertSame(2, $run['exitCode']);
        self::assertStringContainsString('Cannot read file', $run['stderr']);
    }

    public function testCsvJUnitAndOutputFile(): void
    {
        $csvRun = $this->runCli(['--format=csv'], self::$baseUrl . "/ok\n");
        self::assertSame(0, $csvRun['exitCode']);
        self::assertStringContainsString('url,final_url,status', $csvRun['stdout']);

        $outputPath = tempnam(sys_get_temp_dir(), 'report-');
        self::assertNotFalse($outputPath);
        $junitRun = $this->runCli(['--format=junit', '--output=' . $outputPath], self::$baseUrl . "/ok\n");
        self::assertSame(0, $junitRun['exitCode']);
        self::assertSame('', $junitRun['stdout']);
        $report = file_get_contents($outputPath);
        unlink($outputPath);
        self::assertIsString($report);
        self::assertStringContainsString('<testsuite', $report);
    }

    public function testNoColorWhenPipedOrWrittenToFile(): void
    {
        $pipedRun = $this->runCli([], self::$baseUrl . "/ok\n");
        self::assertSame(0, $pipedRun['exitCode']);
        self::assertStringNotContainsString("\033[", $pipedRun['stdout']);

        $outputPath = tempnam(sys_get_temp_dir(), 'report-');
        self::assertNotFalse($outputPath);
        $fileRun = $this->runCli(['--output=' . $outputPath], self::$baseUrl . "/ok\n");
        self::assertSame(0, $fileRun['exitCode']);
        $report = file_get_contents($outputPath);
        unlink($outputPath);
        self::assertIsString($report);
        self::assertStringNotContainsString("\033[", $report);
    }

    public function testSitemapInputAndIndex(): void
    {
        $run = $this->runCli(['--sitemap=' . self::$baseUrl . '/sitemap-index.xml']);
        self::assertSame(1, $run['exitCode']);
        self::assertStringContainsString('/ok', $run['stdout']);
        self::assertStringContainsString('Total: 2', $run['stdout']);
    }

    public function testBodyCapRedirectAndSchemeBlock(): void
    {
        $bigRun = $this->runCli([], self::$baseUrl . "/big\n");
        self::assertSame(1, $bigRun['exitCode']);
        self::assertStringContainsString('1 MB read limit', $bigRun['stdout']);

        $redirectRun = $this->runCli([], self::$baseUrl . "/redirect-big\n");
        self::assertSame(0, $redirectRun['exitCode']);
        self::assertStringContainsString('/ok', $redirectRun['stdout']);

        $ftpRun = $this->runCli([], self::$baseUrl . "/redirect-ftp\n");
        self::assertSame(1, $ftpRun['exitCode']);
        self::assertStringContainsString('Only http and https', $ftpRun['stdout']);
    }

    public function testBlockPrivateNetworksAndEmptyOutput(): void
    {
        $blocked = $this->runCli(['--block-private-networks'], self::$baseUrl . "/ok\n");
        self::assertSame(1, $blocked['exitCode']);
        self::assertStringContainsString('private network', $blocked['stdout']);

        $emptyOutput = $this->runCli(['--output='], self::$baseUrl . "/ok\n");
        self::assertSame(2, $emptyOutput['exitCode']);
        self::assertStringNotContainsString('Stack trace', $emptyOutput['stderr']);
    }

    public function testHeadFallbackDoesNotUseRetryQuota(): void
    {
        $run = $this->runCli(
            ['--method=HEAD', '--retries=1', '--json'],
            self::$baseUrl . "/head405error\n",
        );
        self::assertSame(1, $run['exitCode']);
        $report = $this->decodeReport($run['stdout']);
        // HEAD 405, GET 500, one retry of GET 500.
        self::assertSame(3, $report['results'][0]['attempts']);
    }

    public function testDotenvCannotSetOutputPath(): void
    {
        $directory = sys_get_temp_dir() . '/site-checker-test-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/.env', "SITE_CHECKER_OUTPUT=should-not-exist.txt\n");
        try {
            $run = $this->runCli([], self::$baseUrl . "/ok\n", $directory);
            self::assertSame(0, $run['exitCode']);
            self::assertStringContainsString('/ok', $run['stdout']);
            self::assertFileDoesNotExist($directory . '/should-not-exist.txt');
        } finally {
            unlink($directory . '/.env');
            rmdir($directory);
        }
    }

    public function testResultOrderUnderConcurrency(): void
    {
        $urls = [];
        for ($index = 0; $index < 10; $index++) {
            $urls[] = self::$baseUrl . '/ok?item=' . $index;
        }
        $run = $this->runCli(['--concurrency=5', '--json', '--show-query'], implode("\n", $urls) . "\n");
        self::assertSame(0, $run['exitCode']);
        $report = $this->decodeReport($run['stdout']);
        foreach ($urls as $index => $url) {
            self::assertSame($url, $report['results'][$index]['url']);
        }
    }

    /**
     * @return array{results: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function decodeReport(string $json): array
    {
        $decoded = json_decode($json, true);
        self::assertIsArray($decoded);
        self::assertIsArray($decoded['results'] ?? null);
        self::assertIsArray($decoded['summary'] ?? null);
        $results = [];
        foreach ($decoded['results'] as $result) {
            self::assertIsArray($result);
            $row = [];
            foreach ($result as $key => $value) {
                $row[(string) $key] = $value;
            }
            $results[] = $row;
        }
        $summary = [];
        foreach ($decoded['summary'] as $key => $value) {
            $summary[(string) $key] = $value;
        }

        return ['results' => $results, 'summary' => $summary];
    }
}
