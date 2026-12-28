<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Report;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Config\Config;

final class CsvReporter implements Reporter
{
    public function render(array $results, array $summary, Config $config): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }
        fputcsv($stream, [
            'url', 'final_url', 'status', 'time_ms', 'error', 'attempts', 'ssl_days_remaining', 'result', 'slow',
        ], ',', '"', '');
        foreach ($results as $result) {
            $row = $result->toArray($config->showQuery);
            fputcsv($stream, [
                $this->neutralizeCell($row['url']),
                $this->neutralizeCell($row['final_url']),
                $row['status'] === null ? '' : (string) $row['status'],
                (string) $row['time_ms'],
                $this->neutralizeCell($row['error'] ?? ''),
                (string) $row['attempts'],
                $row['ssl_days_remaining'] === null ? '' : (string) $row['ssl_days_remaining'],
                $row['result'],
                $row['slow'] ? 'true' : 'false',
            ], ',', '"', '');
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return $contents === false ? '' : $contents;
    }

    // A leading =, +, -, or @ can run as a formula when the CSV is opened in a spreadsheet.
    private function neutralizeCell(string $cell): string
    {
        $cell = CheckResult::cleanText($cell);
        // Spreadsheets trim leading spaces and tabs before reading a formula.
        $trimmed = ltrim($cell, " \t");
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'" . $cell;
        }

        return $cell;
    }
}
