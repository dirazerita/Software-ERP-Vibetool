<?php

namespace App\Support;

use App\Exceptions\BizException;

/** Mencegah webhook dipakai untuk menjangkau jaringan internal server. */
class SafeUrl
{
    public static function assert(string $url): void
    {
        $parts = parse_url($url);
        if (! $parts || ! in_array($parts['scheme'] ?? '', app()->isLocal() || app()->runningUnitTests() ? ['http', 'https'] : ['https'], true) || empty($parts['host'])) {
            throw new BizException('Alamat webhook harus https dan lengkap.');
        }
        if (app()->runningUnitTests()) {
            return;
        }
        $host = trim($parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_merge(gethostbynamel($host) ?: [], array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));
        if (! $ips) {
            throw new BizException('Alamat webhook tidak ditemukan.');
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new BizException('Alamat webhook mengarah ke jaringan internal.');
            }
        }
    }
}
