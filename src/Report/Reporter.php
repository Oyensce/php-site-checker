<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Report;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Config\Config;

interface Reporter
{
    /**
     * @param list<CheckResult> $results
     * @param array{total: int, success: int, failed: int, slow: int, duration_ms: int} $summary
     */
    public function render(array $results, array $summary, Config $config): string;
}
