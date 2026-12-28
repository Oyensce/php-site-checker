<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Http;

use Oyensce\SiteChecker\Check\CheckResult;
use Oyensce\SiteChecker\Config\Config;

interface HttpClient
{
    /**
     * @param list<string> $urls Valid http or https URLs, in report order.
     *
     * @return list<CheckResult> One result per URL, in the same order.
     */
    public function checkUrls(array $urls, Config $config): array;
}
