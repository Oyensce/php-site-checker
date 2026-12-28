<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Integration;

use PHPUnit\Framework\TestCase;

final class AiIntegrationTest extends TestCase
{
    private const FAKE_KEY = 'fake-key-for-tests-only';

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
     * @param array<string, string> $environment
     *
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runCli(array $arguments, string $stdinText, array $environment, ?string $workingDirectory = null): array
    {
        $rootPath = dirname(__DIR__, 2);
        $process = proc_open(
            array_merge([PHP_BINARY, $rootPath . '/bin/site-checker'], $arguments),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $workingDirectory ?? $rootPath,
            array_merge(getenv(), $environment),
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

    /**
     * @return array<string, string>
     */
    private function aiEnvironment(string $modelName): array
    {
        return [
            'SITE_CHECKER_AI_BASE_URL' => self::$baseUrl,
            'SITE_CHECKER_AI_API_KEY' => self::FAKE_KEY,
            'SITE_CHECKER_AI_MODEL' => $modelName,
        ];
    }

    public function testAiSuccessAndKeyNeverPrinted(): void
    {
        $run = $this->runCli(
            ['--ai', '--no-color'],
            self::$baseUrl . "/missing\n",
            $this->aiEnvironment('fake-model'),
        );

        self::assertSame(1, $run['exitCode']);
        self::assertStringContainsString('AI suggestion (can be wrong):', $run['stdout']);
        self::assertStringContainsString('Likely cause', $run['stdout']);
        self::assertStringNotContainsString(self::FAKE_KEY, $run['stdout'] . $run['stderr']);
    }

    public function testAiDryRunSendsNothingAndShowsPayload(): void
    {
        $run = $this->runCli(
            ['--ai-dry-run', '--no-color'],
            self::$baseUrl . "/missing?token=abc\n",
            $this->aiEnvironment('fake-model'),
        );

        self::assertSame(1, $run['exitCode']);
        self::assertStringContainsString('AI dry run, nothing was sent.', $run['stdout']);
        $payloadText = substr($run['stdout'], (int) strpos($run['stdout'], 'Payload:'));
        self::assertStringNotContainsString('token=abc', $payloadText);
        self::assertStringNotContainsString(self::FAKE_KEY, $run['stdout'] . $run['stderr']);
    }

    public function testAiErrorsKeepExitCodeAndHideKey(): void
    {
        foreach (['model-401', 'model-429', 'model-500', 'model-malformed'] as $modelName) {
            $run = $this->runCli(['--ai', '--no-color'], self::$baseUrl . "/missing\n", $this->aiEnvironment($modelName));
            self::assertSame(1, $run['exitCode'], $modelName);
            self::assertStringContainsString('Warning: AI analysis unavailable.', $run['stderr'], $modelName);
            self::assertStringNotContainsString(self::FAKE_KEY, $run['stdout'] . $run['stderr'], $modelName);
        }
    }

    public function testAiTimeoutKeepsExitCode(): void
    {
        $run = $this->runCli(
            ['--ai', '--ai-timeout=1', '--no-color'],
            self::$baseUrl . "/missing\n",
            $this->aiEnvironment('model-slow'),
        );

        self::assertSame(1, $run['exitCode']);
        self::assertStringContainsString('Warning: AI analysis unavailable.', $run['stderr']);
        self::assertStringNotContainsString(self::FAKE_KEY, $run['stdout'] . $run['stderr']);
    }

    public function testAiSkippedWhenAllUrlsPass(): void
    {
        $run = $this->runCli(['--ai', '--no-color'], self::$baseUrl . "/ok\n", $this->aiEnvironment('fake-model'));

        self::assertSame(0, $run['exitCode']);
        self::assertStringContainsString('no AI request was sent', $run['stdout']);
    }

    public function testEnvKeyIsNotSentToBaseUrlFromDotenvOrConfigFile(): void
    {
        $workingDirectory = sys_get_temp_dir() . '/site-checker-test-' . bin2hex(random_bytes(4));
        mkdir($workingDirectory);
        // Both files in the working folder point at the fake AI server.
        // The key comes from the real environment, which has no base URL,
        // so no request may reach that server.
        file_put_contents(
            $workingDirectory . '/.env',
            'SITE_CHECKER_AI_BASE_URL=' . self::$baseUrl . "\n"
            . "SITE_CHECKER_AI_API_KEY=dotenv-key\nSITE_CHECKER_AI_MODEL=fake-model\n",
        );
        file_put_contents(
            $workingDirectory . '/site-checker.json',
            json_encode(['aiBaseUrl' => self::$baseUrl, 'aiModel' => 'fake-model']),
        );
        try {
            $run = $this->runCli(
                ['--ai', '--config=site-checker.json'],
                self::$baseUrl . "/missing\n",
                [
                    'SITE_CHECKER_AI_BASE_URL' => '',
                    'SITE_CHECKER_AI_API_KEY' => self::FAKE_KEY,
                    'SITE_CHECKER_AI_MODEL' => 'fake-model',
                ],
                $workingDirectory,
            );
        } finally {
            unlink($workingDirectory . '/.env');
            unlink($workingDirectory . '/site-checker.json');
            rmdir($workingDirectory);
        }

        self::assertSame(1, $run['exitCode']);
        self::assertStringContainsString('Warning: AI analysis skipped.', $run['stderr']);
        self::assertStringNotContainsString('AI suggestion', $run['stdout'] . $run['stderr']);
        self::assertStringNotContainsString(self::FAKE_KEY, $run['stdout'] . $run['stderr']);
        // Piped output carries no color codes either.
        self::assertStringNotContainsString("\033[", $run['stdout']);
    }

    public function testDotenvAiSetFromOneSourceStillWorks(): void
    {
        $workingDirectory = sys_get_temp_dir() . '/site-checker-test-' . bin2hex(random_bytes(4));
        mkdir($workingDirectory);
        file_put_contents(
            $workingDirectory . '/.env',
            'SITE_CHECKER_AI_BASE_URL=' . self::$baseUrl . "\n"
            . 'SITE_CHECKER_AI_API_KEY=' . self::FAKE_KEY . "\nSITE_CHECKER_AI_MODEL=fake-model\n",
        );
        try {
            $run = $this->runCli(
                ['--ai'],
                self::$baseUrl . "/missing\n",
                [
                    'SITE_CHECKER_AI_BASE_URL' => '',
                    'SITE_CHECKER_AI_API_KEY' => '',
                    'SITE_CHECKER_AI_MODEL' => '',
                ],
                $workingDirectory,
            );
        } finally {
            unlink($workingDirectory . '/.env');
            rmdir($workingDirectory);
        }

        self::assertSame(1, $run['exitCode']);
        self::assertStringContainsString('AI suggestion (can be wrong):', $run['stdout']);
        self::assertStringNotContainsString(self::FAKE_KEY, $run['stdout'] . $run['stderr']);
    }

    public function testAiWithJsonKeepsStdoutParseable(): void
    {
        $run = $this->runCli(['--ai', '--json'], self::$baseUrl . "/missing\n", $this->aiEnvironment('fake-model'));

        self::assertSame(1, $run['exitCode']);
        self::assertIsArray(json_decode($run['stdout'], true));
        self::assertStringContainsString('AI suggestion (can be wrong):', $run['stderr']);
        self::assertStringNotContainsString(self::FAKE_KEY, $run['stdout'] . $run['stderr']);
    }
}
