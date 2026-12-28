<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Report;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Config\Config;

final class JUnitReporter implements Reporter
{
    public function render(array $results, array $summary, Config $config): string
    {
        $lines = ['<?xml version="1.0" encoding="UTF-8"?>'];
        $lines[] = sprintf(
            '<testsuite name="php-site-checker" tests="%d" failures="%d" time="%.3f">',
            $summary['total'],
            $summary['failed'],
            $summary['duration_ms'] / 1000,
        );
        foreach ($results as $result) {
            $testName = $this->escape(CheckResult::maskUrl($result->url, $config->showQuery));
            $testTime = sprintf('%.3f', $result->responseTimeMs / 1000);
            if ($result->isSuccess()) {
                $lines[] = "  <testcase name=\"{$testName}\" time=\"{$testTime}\"/>";
                continue;
            }
            $message = $result->failureReason ?? $result->error
                ?? ('HTTP status ' . ($result->statusCode ?? 'none'));
            if ($result->isSlow) {
                $message .= ', slow response ' . $result->responseTimeMs . ' ms';
            }
            $escapedMessage = $this->escape($message);
            $lines[] = "  <testcase name=\"{$testName}\" time=\"{$testTime}\">";
            $lines[] = "    <failure message=\"{$escapedMessage}\">{$escapedMessage}</failure>";
            $lines[] = '  </testcase>';
        }
        $lines[] = '</testsuite>';

        return implode("\n", $lines) . "\n";
    }

    private function escape(string $value): string
    {
        // XML 1.0 forbids most control characters even when escaped.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', CheckResult::cleanText($value)) ?? $value;

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
