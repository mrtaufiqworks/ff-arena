<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    private function ipSeen(array $server): string
    {
        Route::get('/_ip_probe', fn (Request $r) => $r->ip().'|'.($r->secure() ? 'https' : 'http'));

        return $this->withServerVariables($server)->get('/_ip_probe')->getContent();
    }

    #[Test] public function cloudflare_setting_uses_the_visitor_ip_only_from_cloudflare_edges(): void
    {
        putenv('FF_TRUSTED_PROXIES=cloudflare');
        config(['trustedproxy.proxies' => (require base_path('config/trustedproxy.php'))['proxies']]);
        putenv('FF_TRUSTED_PROXIES');

        // Request arriving from a Cloudflare edge: the forwarded visitor IP and scheme are used.
        $this->assertSame('203.0.113.7|https', $this->ipSeen(['REMOTE_ADDR' => '172.70.1.2', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7', 'HTTP_X_FORWARDED_PROTO' => 'https']));
    }

    #[Test] public function forged_headers_from_a_non_cloudflare_address_are_ignored(): void
    {
        putenv('FF_TRUSTED_PROXIES=cloudflare');
        config(['trustedproxy.proxies' => (require base_path('config/trustedproxy.php'))['proxies']]);
        putenv('FF_TRUSTED_PROXIES');
        $this->assertSame('198.51.100.9|http', $this->ipSeen(['REMOTE_ADDR' => '198.51.100.9', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4', 'HTTP_X_FORWARDED_PROTO' => 'https']));
    }

    #[Test] public function default_trusts_no_proxy(): void
    {
        config(['trustedproxy.proxies' => null]);
        $this->assertSame('172.70.1.2|http', $this->ipSeen(['REMOTE_ADDR' => '172.70.1.2', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7']));
    }

    #[Test] public function wildcard_is_refused(): void
    {
        putenv('FF_TRUSTED_PROXIES=*');
        $cfg = (require base_path('config/trustedproxy.php'))['proxies'];
        putenv('FF_TRUSTED_PROXIES');
        $this->assertSame([], $cfg);
    }
}
