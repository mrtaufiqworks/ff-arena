<?php

/*
 * Reverse proxies whose X-Forwarded-* headers are trusted (read by Laravel's TrustProxies middleware
 * at request time, so it also works with `php artisan config:cache`).
 *
 * FF_TRUSTED_PROXIES:
 *   (empty)      trust nobody (default, correct when visitors connect directly)
 *   cloudflare   trust Cloudflare's published edge ranges only (https://www.cloudflare.com/ips/, updated 2023-09-28)
 *   a,b,c        explicit comma-separated IPs/CIDRs
 *
 * Never use "*" on shared hosting: anyone reaching the server directly could fake their IP.
 */
$cloudflare = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

$setting = trim((string) env('FF_TRUSTED_PROXIES', ''));

return [
    'proxies' => match (true) {
        $setting === '' => null,
        strtolower($setting) === 'cloudflare' => $cloudflare,
        default => array_values(array_filter(array_map('trim', explode(',', $setting)), fn ($p) => $p !== '*' && $p !== '**')),
    },
];
