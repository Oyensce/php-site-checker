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
                static fn (CheckResult $result): array => $result->toArray(),
                $results,
            ),
            'summary' => $summary,
        ];
        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return ($encoded === false ? '{"results":[],"summary":{}}' : $encoded) . "\n";
    }
}
