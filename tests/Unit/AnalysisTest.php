<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use Oyensce\SiteChecker\Analysis\PromptBuilder;
use Oyensce\SiteChecker\Analysis\Redactor;
use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Check\CheckStatus;
use Oyensce\SiteChecker\Config\Config;
use Oyensce\SiteChecker\Config\EnvironmentFile;
use PHPUnit\Framework\TestCase;

final class AnalysisTest extends TestCase
{
    public function testEnvironmentFileParsing(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'env-');
        self::assertNotFalse($path);
        file_put_contents($path, "# comment\nSITE_CHECKER_AI_MODEL=test-model\nexport SITE_CHECKER_TIMEOUT=\"7\"\nBROKEN LINE\n");

        $values = (new EnvironmentFile())->load($path);
        unlink($path);

        self::assertSame('test-model', $values['SITE_CHECKER_AI_MODEL']);
        self::assertSame('7', $values['SITE_CHECKER_TIMEOUT']);
        self::assertArrayNotHasKey('BROKEN LINE', $values);
    }

    public function testRedactorStripsUrlPartsAndControlCharacters(): void
    {
        $redactor = new Redactor();

        self::assertSame(
            'https://example.com:8443/path',
            $redactor->sanitizeUrl('https://user:secret@example.com:8443/path?token=abc#part'),
        );
        self::assertSame('timeout', $redactor->errorType('Connection timed out', null));
        self::assertSame('http_status', $redactor->errorType(null, 404));
        self::assertSame('plain text', $redactor->stripControlCharacters("\033[31mplain text\033[0m\x07"));
    }

    public function testPromptBuilderOnlySendsProblemUrlsWithoutSecrets(): void
    {
        $results = [
            new CheckResult('https://example.com/ok', 'https://example.com/ok', 200, 50, null, 1, 90, CheckStatus::Ok, false),
            new CheckResult(
                'https://user:secret@example.com/missing?token=abc',
                'https://user:secret@example.com/missing?token=abc',
                404,
                80,
                null,
                1,
                90,
                CheckStatus::Failed,
                false,
            ),
        ];

        $payload = (new PromptBuilder())->build($results, new Config(aiModel: 'test-model'));

        self::assertNotNull($payload);
        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
        self::assertIsString($payloadJson);
        self::assertStringContainsString('https://example.com/missing', $payloadJson);
        self::assertStringNotContainsString('secret', $payloadJson);
        self::assertStringNotContainsString('token=abc', $payloadJson);
        self::assertStringNotContainsString('/ok', $payloadJson);
    }

    public function testPromptBuilderReturnsNullWhenAllUrlsPass(): void
    {
        $results = [
            new CheckResult('https://example.com/ok', 'https://example.com/ok', 200, 50, null, 1, 90, CheckStatus::Ok, false),
        ];

        self::assertNull((new PromptBuilder())->build($results, new Config(aiModel: 'test-model')));
    }
}
