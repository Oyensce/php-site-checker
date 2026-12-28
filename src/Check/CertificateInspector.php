<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Check;

use DateTimeImmutable;
use DateTimeZone;

final class CertificateInspector
{
    /**
     * @param list<array<string, string>> $certInfo
     *
     * @return array{daysRemaining: ?int, isNotYetValid: bool}
     */
    public function inspect(array $certInfo, string $finalUrl, ?int $nowTimestamp = null): array
    {
        if (strtolower((string) parse_url($finalUrl, PHP_URL_SCHEME)) !== 'https') {
            return ['daysRemaining' => null, 'isNotYetValid' => false];
        }
        $expireTimestamp = $this->parseDate($certInfo[0]['Expire date'] ?? null);
        if ($expireTimestamp === null) {
            return ['daysRemaining' => null, 'isNotYetValid' => false];
        }
        $startTimestamp = $this->parseDate($certInfo[0]['Start date'] ?? null);
        $nowTimestamp ??= time();

        return [
            'daysRemaining' => (int) floor(($expireTimestamp - $nowTimestamp) / 86400),
            'isNotYetValid' => $startTimestamp !== null && $startTimestamp > $nowTimestamp,
        ];
    }

    /**
     * @param list<array<string, string>> $certInfo
     */
    public function daysRemaining(array $certInfo, string $finalUrl): ?int
    {
        return $this->inspect($certInfo, $finalUrl)['daysRemaining'];
    }

    private function parseDate(mixed $value): ?int
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        // cURL prints certificate dates in GMT; parse them as UTC, not local time.
        foreach (['M d H:i:s Y T', 'M  d H:i:s Y T', 'Y-m-d H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, trim($value), new DateTimeZone('UTC'));
            if ($date !== false) {
                return $date->getTimestamp();
            }
        }
        $timestamp = strtotime(trim($value) . ' UTC');

        return $timestamp === false ? null : $timestamp;
    }
}
