<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Check;

final readonly class CheckResult
{
    public function __construct(
        public string $url,
        public string $finalUrl,
        public ?int $statusCode,
        public int $responseTimeMs,
        public ?string $error,
        public int $attempts,
        public ?int $sslDaysRemaining,
        public CheckStatus $status,
        public bool $isSlow,
        public ?int $curlErrorNumber = null,
        public bool $isBodyTruncated = false,
        public ?string $failureReason = null,
    ) {}

    // One construction for internal failures, so Checker and the HTTP client
    // can never drift apart on what a failed internal result looks like.
    public static function internalFailure(string $url, string $finalUrl): self
    {
        return new self(
            url: $url,
            finalUrl: $finalUrl,
            statusCode: null,
            responseTimeMs: 0,
            error: 'Internal error while checking this URL.',
            attempts: 0,
            sslDaysRemaining: null,
            status: CheckStatus::Failed,
            isSlow: false,
        );
    }

    public function isSuccess(): bool
    {
        return $this->status === CheckStatus::Ok;
    }

    public function withEvaluation(CheckStatus $status, bool $isSlow, ?string $failureReason = null): self
    {
        return new self(
            $this->url,
            $this->finalUrl,
            $this->statusCode,
            $this->responseTimeMs,
            $this->error,
            $this->attempts,
            $this->sslDaysRemaining,
            $status,
            $isSlow,
            $this->curlErrorNumber,
            $this->isBodyTruncated,
            $failureReason ?? $this->failureReason,
        );
    }

    public function withAttempts(int $attempts): self
    {
        return new self(
            $this->url,
            $this->finalUrl,
            $this->statusCode,
            $this->responseTimeMs,
            $this->error,
            $attempts,
            $this->sslDaysRemaining,
            $this->status,
            $this->isSlow,
            $this->curlErrorNumber,
            $this->isBodyTruncated,
            $this->failureReason,
        );
    }

    /**
     * @return array{url: string, final_url: string, status: ?int, time_ms: int, error: ?string,
     *               attempts: int, ssl_days_remaining: ?int, result: string, slow: bool}
     */
    public function toArray(bool $shouldShowQuery = false): array
    {
        return [
            'url' => self::maskUrl($this->url, $shouldShowQuery),
            'final_url' => self::maskUrl($this->finalUrl, $shouldShowQuery),
            'status' => $this->statusCode,
            'time_ms' => $this->responseTimeMs,
            // The failure reason, so a 200 that fails on SSL expiry or
            // slowness still says why in JSON and CSV.
            'error' => ($this->failureReason ?? $this->error) === null
                ? null
                : self::cleanText($this->failureReason ?? $this->error ?? ''),
            'attempts' => $this->attempts,
            'ssl_days_remaining' => $this->sslDaysRemaining,
            'result' => $this->status->value,
            'slow' => $this->isSlow,
        ];
    }

    // Credentials and query values must never reach output unless asked for.
    public static function maskUrl(string $url, bool $shouldShowQuery = false): string
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['host'])) {
            $masked = preg_replace('#(://)[^/@\s]+@#', '$1***@', $url) ?? $url;
            if (!$shouldShowQuery) {
                $masked = preg_replace('/\?[^#\s]*/', '?***', $masked) ?? $masked;
            }
            $masked = preg_replace('/#[^\s]*/', '', $masked) ?? $masked;

            return self::cleanText($masked);
        }
        $masked = ($parts['scheme'] ?? 'http') . '://';
        if (isset($parts['user'])) {
            $masked .= '***@';
        }
        $masked .= $parts['host'];
        if (isset($parts['port'])) {
            $masked .= ':' . $parts['port'];
        }
        $masked .= $parts['path'] ?? '';
        if (isset($parts['query']) && $parts['query'] !== '') {
            $masked .= '?' . ($shouldShowQuery ? self::maskQuery($parts['query']) : '***');
        }

        return self::cleanText($masked);
    }

    private static function maskQuery(string $query): string
    {
        $pairs = explode('&', $query);
        foreach ($pairs as $index => $pair) {
            $equals = strpos($pair, '=');
            if ($equals === false) {
                continue;
            }
            $name = strtolower(urldecode(substr($pair, 0, $equals)));
            if (preg_match('/token|key|secret|password|passwd|auth|session|signature|credential/', $name) === 1) {
                $pairs[$index] = substr($pair, 0, $equals) . '=***';
            }
        }

        return implode('&', $pairs);
    }

    // Server and list input is untrusted; terminal escapes never pass through.
    public static function cleanText(string $text): string
    {
        $cleaned = preg_replace('/\x1B\[[0-9;?]*[ -\/]*[@-~]/', '', $text) ?? $text;
        $cleaned = preg_replace('/\x1B\][^\x07]*\x07/', '', $cleaned) ?? $cleaned;

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $cleaned) ?? $cleaned;
    }
}
