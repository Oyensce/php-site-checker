<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Analysis;

final class Redactor
{
    // Only scheme, host, port, and path may leave this machine in an AI payload.
    public function sanitizeUrl(string $url): string
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['host'])) {
            return '';
        }
        $sanitized = ($parts['scheme'] ?? 'https') . '://' . $parts['host'];
        if (isset($parts['port'])) {
            $sanitized .= ':' . $parts['port'];
        }
        $sanitized .= $parts['path'] ?? '';

        return $sanitized;
    }

    public function errorType(?string $error, ?int $statusCode): ?string
    {
        if ($error === null) {
            return $statusCode !== null && $statusCode >= 400 ? 'http_status' : null;
        }
        $lowerError = strtolower($error);
        return match (true) {
            str_contains($lowerError, 'timed out'), str_contains($lowerError, 'timeout') => 'timeout',
            str_contains($lowerError, 'could not resolve'), str_contains($lowerError, 'name or service') => 'dns',
            str_contains($lowerError, 'ssl'), str_contains($lowerError, 'certificate') => 'tls',
            str_contains($lowerError, 'redirect') => 'redirect',
            str_contains($lowerError, 'only http') => 'invalid_url',
            default => 'connection',
        };
    }

    // AI replies are plain text for reading only; terminal control codes are removed.
    public function stripControlCharacters(string $text): string
    {
        $cleaned = preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $text) ?? $text;
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $cleaned) ?? $cleaned;

        return trim($cleaned);
    }
}
