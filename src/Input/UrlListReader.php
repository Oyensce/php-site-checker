<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Input;

use InvalidArgumentException;

final class UrlListReader
{
    /**
     * @param resource $stdinStream
     *
     * @return list<string>
     */
    public function read(?string $inputPath, mixed $stdinStream): array
    {
        if ($inputPath === null || $inputPath === '-') {
            $contents = stream_get_contents($stdinStream);
            if ($contents === false) {
                throw new InvalidArgumentException('Cannot read URLs from stdin. Pipe a URL list in and run again.');
            }
            $lines = explode("\n", $contents);
        } else {
            if (!is_readable($inputPath)) {
                throw new InvalidArgumentException(
                    "Cannot read file '{$inputPath}'. Check the path, or pass - to read URLs from stdin.",
                );
            }
            $fileLines = file($inputPath, FILE_IGNORE_NEW_LINES);
            if ($fileLines === false) {
                throw new InvalidArgumentException(
                    "Cannot read file '{$inputPath}'. Check the path, or pass - to read URLs from stdin.",
                );
            }
            $lines = $fileLines;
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
            $url = trim($line);
            if ($url === '' || str_starts_with($url, '#')) {
                continue;
            }
            // Duplicate URLs are checked once, so reports stay one row per URL.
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

        return $urls;
    }
}
