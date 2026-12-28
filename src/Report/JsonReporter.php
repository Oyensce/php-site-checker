<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Report;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Config\Config;

final class JsonReporter implements Reporter
{
    public function render(array $results, array $summary, Config $config): string
    {
        $payload = [
            'results' => array_map(
                fn(CheckResult $result): array => $result->toArray($config->showQuery),
                $results,
            ),
            'summary' => $summary,
        ];
        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return ($encoded === false ? '{"results":[],"summary":{}}' : $encoded) . "\n";
    }
}
