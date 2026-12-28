<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Report;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Config\Config;

final class TableReporter implements Reporter
{
    public function __construct(
        private readonly bool $shouldUseColor = false,
    ) {}

    /**
     * Colors are only for a person reading a terminal. Piped output,
     * --output files, --no-color, and NO_COLOR all disable them.
     */
    public static function resolveColorEnabled(
        bool $isTerminalOutput,
        bool $hasOutputFile,
        Config $config,
    ): bool {
        return $isTerminalOutput
            && !$hasOutputFile
            && !$config->noColor
            && getenv('NO_COLOR') === false;
    }

    public function render(array $results, array $summary, Config $config): string
    {
        $shouldUseColor = $this->shouldUseColor;
        $lines = [];
        foreach ($results as $result) {
            $statusText = $result->statusCode === null ? 'FAILED' : (string) $result->statusCode;
            if ($shouldUseColor) {
                $colorCode = $result->isSuccess() ? '32' : '31';
                $statusText = "\033[{$colorCode}m{$statusText}\033[0m";
            }
            $sslText = $result->sslDaysRemaining === null ? '-' : $result->sslDaysRemaining . 'd';
            $lines[] = implode("\t", [
                CheckResult::maskUrl($result->url, $config->showQuery),
                $statusText,
                $result->responseTimeMs . ' ms',
                CheckResult::maskUrl($result->finalUrl, $config->showQuery),
                'ssl:' . $sslText,
                $result->isSlow ? 'SLOW' : $result->status->value,
            ]);
            $failureReason = $result->failureReason ?? $result->error;
            if ($failureReason !== null) {
                $lines[] = '  error: ' . CheckResult::cleanText($failureReason);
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
