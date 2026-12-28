<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Analysis;

use Oyensce\SiteChecker\Config\Config;
use RuntimeException;

interface AnalysisClient
{
    /**
     * @param array{model: string, messages: list<array{role: string, content: string}>} $payload
     *
     * @throws RuntimeException With a short message that never contains the API key.
     */
    public function analyze(array $payload, Config $config): string;
}
