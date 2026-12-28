<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Http;

/** Mutable progress of one URL across redirects, fallbacks, and retries. */
final class CheckState
{
    public string $currentUrl;
    public int $requestCount = 0;
    public int $totalTimeMs = 0;
    public ?int $sslDaysRemaining = null;
    public bool $isCertificateNotYetValid = false;
    public bool $hasUsedHeadFallback = false;
    public int $retryAttempts = 0;
    public int $redirectsFollowed = 0;

    public function __construct(
        public readonly string $url,
        public string $method,
        public int $redirectsLeft,
    ) {
        $this->currentUrl = $url;
    }
}
