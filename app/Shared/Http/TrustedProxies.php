<?php

namespace App\Shared\Http;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Applies the configured reverse-proxy allowlist (config app.trusted_proxies).
 *
 * In production the API sits behind a TLS-terminating proxy or load balancer.
 * Unless that proxy is trusted, Laravel sees every request as plain HTTP from
 * the proxy's own address: generated URLs (images, links) come out as http://,
 * and request()->ip() collapses to one address, which breaks per-IP OTP rate
 * limits and records the proxy's address in audit and consent evidence.
 *
 * Forwarded headers are honoured only from the listed proxies, never from
 * arbitrary clients, so a caller cannot spoof its address or scheme. With no
 * value configured nothing is trusted, which is correct when PHP is reached
 * directly.
 */
final class TrustedProxies
{
    /**
     * @param  string|null  $configured  Comma-separated IPs or CIDR ranges, or "*" to trust the immediate peer.
     */
    public static function apply(?string $configured): void
    {
        $value = trim((string) $configured);
        if ($value === '') {
            return;
        }

        if ($value === '*') {
            TrustProxies::at('*');

            return;
        }

        $proxies = array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $proxy): bool => $proxy !== ''));
        if ($proxies !== []) {
            TrustProxies::at($proxies);
        }
    }
}
