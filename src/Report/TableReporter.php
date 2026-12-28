<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Report;

use Oyensce\SiteChecker\Check\CheckResult;

final class TableReporter implements Reporter
{
    public function render(array $results, array $summary, \Oyensce\SiteChecker\Config\Config $config): string
    {
        $shouldUseColor = !$config->noColor && getenv('NO_COLOR') === false;
        $lines = [];
        foreach ($results as $result) {
            $statusText = $result->statusCode === null ? 'FAILED' : (string) $result->statusCode;
            if ($shouldUseColor) {
                $colorCode = $result->isSuccess() ? '32' : '31';
                $statusText = "\033[{$colorCode}m{$statusText}\033[0m";
            }
            $sslText = $result->sslDaysRemaining === null ? '-' : $result->sslDaysRemaining . 'd';
            $lines[] = implode("\t", [
                CheckResult::maskUrl($result->url),
                $statusText,
                $result->responseTimeMs . ' ms',
                CheckResult::maskUrl($result->finalUrl),
                'ssl:' . $sslText,
                $result->isSlow ? 'SLOW' : $result->status->value,
            ]);
            if ($result->error !== null) {
                $lines[] = '  error: ' . $result->error;
            }
        }
        if (!$config->quiet) {
            $lines[] = sprintf(
                'Total: %d, success: %d, failed: %d, slow: %d, duration: %d ms',
                $summary['total'],
                $summary['success'],
                $summary['failed'],
                $summary['slow'],
                $summary['duration_ms'],
            );
        }

        return implode("\n", $lines) . "\n";
    }
}
