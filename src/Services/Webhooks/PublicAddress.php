<?php

namespace Creopse\Creopse\Services\Webhooks;

use RuntimeException;

/**
 * Finds the server of an address, and refuses those of the inside network: the
 * site must not be a way in for whoever can write an address.
 */
class PublicAddress
{
    /**
     * The options that make cURL call the server that was checked, and not the
     * one that the name would lead to a moment later.
     *
     * @return array<int, mixed>
     */
    public function curlOptions(string $url): array
    {
        if (config('creopse.webhooks.allow_private')) {
            return [];
        }

        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $port = parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80);
        $servers = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->lookUp($host);

        if ($servers === []) {
            throw new RuntimeException(__('creopse::webhooks.unknown_host', ['host' => $host]));
        }

        foreach ($servers as $server) {
            if (! $this->isPublic($server)) {
                throw new RuntimeException(__('creopse::webhooks.private_host', ['host' => $host]));
            }
        }

        $addresses = array_map(fn (string $server) => str_contains($server, ':') ? "[{$server}]" : $server, $servers);

        return [
            CURLOPT_RESOLVE => ["{$host}:{$port}:".implode(',', $addresses)],
            // A proxy would look the name up again
            CURLOPT_PROXY => '',
        ];
    }

    private function isPublic(string $server): bool
    {
        // IPv4 written as IPv6, by several rules (mapped, NAT64, 6to4, Teredo)
        if (str_contains($server, ':') && preg_match('/^(::|64:ff9b:|2002:|2001:0{0,4}:)/i', (string) inet_ntop((string) inet_pton($server)))) {
            return false;
        }

        return filter_var($server, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false
            // Multicast
            && ! preg_match('/^(22[4-9]|23\d)\.|^ff/i', $server);
    }

    /**
     * @return array<int, string>
     */
    protected function lookUp(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $servers = array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records));

        // Also reads the names written in the hosts file of the server
        return array_values($servers ?: (gethostbynamel($host) ?: []));
    }
}
