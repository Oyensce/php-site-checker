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
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->status === CheckStatus::Ok;
    }

    public function withEvaluation(CheckStatus $status, bool $isSlow): self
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
        );
    }

    /**
     * @return array{url: string, final_url: string, status: ?int, time_ms: int, error: ?string,
     *               attempts: int, ssl_days_remaining: ?int, result: string, slow: bool}
     */
    public function toArray(): array
    {
        return [
            'url' => self::maskUrl($this->url),
            'final_url' => self::maskUrl($this->finalUrl),
            'status' => $this->statusCode,
            'time_ms' => $this->responseTimeMs,
            'error' => $this->error,
            'attempts' => $this->attempts,
            'ssl_days_remaining' => $this->sslDaysRemaining,
            'result' => $this->status->value,
            'slow' => $this->isSlow,
        ];
    }

    // Credentials in a URL must never reach output, logs, or report files.
    public static function maskUrl(string $url): string
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['host'])) {
            return $url;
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
        if (isset($parts['query'])) {
            $masked .= '?' . $parts['query'];
        }
        if (isset($parts['fragment'])) {
            $masked .= '#' . $parts['fragment'];
        }

        return $masked;
    }
}
