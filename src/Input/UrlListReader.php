<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Input;

use InvalidArgumentException;

final class UrlListReader
{
    private const MAX_INPUT_BYTES = 5242880;
    private const MAX_URLS = 50000;

    /**
     * @param resource $stdinStream
     *
     * @return list<string>
     */
    public function read(?string $inputPath, mixed $stdinStream): array
    {
        if ($inputPath === null || $inputPath === '-') {
            return $this->parseStream($stdinStream, 'stdin');
        }
        if (is_dir($inputPath)) {
            throw new InvalidArgumentException(
                "'{$inputPath}' is a folder. Pass a URL list file, or pass - to read URLs from stdin.",
            );
        }
        $stream = is_readable($inputPath) ? fopen($inputPath, 'rb') : false;
        if ($stream === false) {
            throw new InvalidArgumentException(
                "Cannot read file '{$inputPath}'. Check the path, or pass - to read URLs from stdin.",
            );
        }
        try {
            return $this->parseStream($stream, $inputPath);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param resource $stream
     *
     * @return list<string>
     */
    private function parseStream(mixed $stream, string $sourceName): array
    {
        $lines = [];
        $bytesRead = 0;
        while (($line = fgets($stream)) !== false) {
            $bytesRead += strlen($line);
            if ($bytesRead > self::MAX_INPUT_BYTES) {
                throw new InvalidArgumentException(
                    "URL list from {$sourceName} is larger than 5 MB. Split it into smaller files.",
                );
            }
            $lines[] = $line;
            if (count($lines) > self::MAX_URLS + 1000) {
                throw new InvalidArgumentException(
                    'URL list has more than ' . self::MAX_URLS . ' URLs. Split it into smaller files.',
                );
            }
        }

        return $this->parseLines($lines);
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string>
     */
    public function parseLines(array $lines): array
    {
        $urls = [];
        $seenUrls = [];
        foreach ($lines as $line) {
            // A UTF-8 byte order mark would make the first URL invalid.
            $url = trim(str_starts_with($line, "\xEF\xBB\xBF") ? substr($line, 3) : $line);
            if ($url === '' || str_starts_with($url, '#')) {
                continue;
            }
            if (isset($seenUrls[$url])) {
                continue;
            }
            $seenUrls[$url] = true;
            $urls[] = $url;
        }
        if ($urls === []) {
            throw new InvalidArgumentException(
                'No URLs found. Add one URL per line, or pipe URLs in through stdin.',
            );
        }
        if (count($urls) > self::MAX_URLS) {
            throw new InvalidArgumentException(
                'URL list has more than ' . self::MAX_URLS . ' URLs. Split it into smaller files.',
            );
        }

        return $urls;
    }
}
