<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Http;

/**
 * Blocks URLs whose host resolves to a private, loopback, link-local,
 * or reserved address. DNS is checked before connecting; a name that
 * changes answer between this check and the connection (rebinding)
 * can still slip through, so this is a guard rail, not a firewall.
 */
final class PrivateNetworkGuard
{
    /**
     * @var callable(string): list<string>
     */
    private $resolver;

    /**
     * @param callable(string): list<string>|null $resolver Host to IP list, for tests.
     */
    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver ?? static function (string $host): array {
            $addresses = [];
            $ipv4 = gethostbynamel($host);
            if (is_array($ipv4)) {
                $addresses = array_merge($addresses, $ipv4);
            }
            $records = dns_get_record($host, DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (is_string($record['ipv6'] ?? null)) {
                        $addresses[] = $record['ipv6'];
                    }
                }
            }

            return $addresses;
        };
    }

    public function isBlockedUrl(string $url): bool
    {
        $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
        if ($host === '') {
            return true;
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPrivateAddress($host);
        }
        $addresses = ($this->resolver)($host);
        if ($addresses === []) {
            // An unresolvable name fails later as a connection error.
            return false;
        }
        foreach ($addresses as $address) {
            if ($this->isPrivateAddress($address)) {
                return true;
            }
        }

        return false;
    }

    public function isPrivateAddress(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            ) === false;
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $bytes = inet_pton($address);
            if ($bytes === false) {
                return true;
            }
            // Loopback, unspecified, link-local fe80::/10, unique-local fc00::/7,
            // and IPv4-mapped addresses are checked through their IPv4 part.
            if ($bytes === inet_pton('::1') || $bytes === inet_pton('::')) {
                return true;
            }
            $firstByte = ord($bytes[0]);
            $secondByte = ord($bytes[1]);
            if (($firstByte === 0xFE && ($secondByte & 0xC0) === 0x80) || ($firstByte & 0xFE) === 0xFC) {
                return true;
            }
            if (substr($bytes, 0, 12) === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xFF\xFF") {
                return $this->isPrivateAddress(inet_ntop(AF_INET, substr($bytes, 12)) ?: '');
            }

            return false;
        }

        return true;
    }
}
