<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Check;

final class CertificateInspector
{
    /**
     * Days until the leaf certificate expires, from cURL certificate info.
     *
     * @param list<array<string, string>> $certInfo
     */
    public function daysRemaining(array $certInfo, string $finalUrl): ?int
    {
        if (strtolower((string) parse_url($finalUrl, PHP_URL_SCHEME)) !== 'https') {
            return null;
        }
        $expireDate = $certInfo[0]['Expire date'] ?? null;
        if (!is_string($expireDate)) {
            return null;
        }
        $expireTimestamp = strtotime($expireDate);
        if ($expireTimestamp === false) {
            return null;
        }

        return (int) floor(($expireTimestamp - time()) / 86400);
    }
}
