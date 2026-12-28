<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Tests\Unit;

use InvalidArgumentException;
use Oyensce\SiteChecker\Input\UrlListReader;
use PHPUnit\Framework\TestCase;

final class UrlListReaderTest extends TestCase
{
    public function testIgnoresBlankLinesCommentsAndDuplicates(): void
    {
        $urls = (new UrlListReader())->parseLines([
            'https://example.com',
            '',
            '# a comment',
            '  https://example.com  ',
            'https://example.org',
        ]);

        self::assertSame(['https://example.com', 'https://example.org'], $urls);
    }

    public function testReadsFromStdinStream(): void
    {
        $stream = fopen('php://temp', 'r+');
        self::assertNotFalse($stream);
        fwrite($stream, "https://example.com\n");
        rewind($stream);

        $urls = (new UrlListReader())->read('-', $stream);
        fclose($stream);

        self::assertSame(['https://example.com'], $urls);
    }

    public function testRejectsMissingFile(): void
    {
        $stream = fopen('php://temp', 'r+');
        self::assertNotFalse($stream);
        try {
            $this->expectException(InvalidArgumentException::class);
            (new UrlListReader())->read('/path/that/does/not/exist.txt', $stream);
        } finally {
            fclose($stream);
        }
    }

    public function testRejectsEmptyList(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new UrlListReader())->parseLines(['', '# only a comment']);
    }
}
