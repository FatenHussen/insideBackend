<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Shared\Http\TrustedProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Behind a TLS-terminating proxy the API must see the real client address and
 * scheme (per-IP OTP limits, audit evidence, https links), but only when the
 * forwarded headers come from a configured proxy; otherwise any client could
 * spoof them. The test client connects from 127.0.0.1.
 */
#[Group('foundation')]
class TrustedProxiesTest extends TestCase
{
    private const FORWARDED = [
        'X-Forwarded-For' => '203.0.113.7',
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'api.inside.example',
        'X-Forwarded-Port' => '443',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/__test/proxy-probe', fn (Request $request): array => [
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
            'url' => url('/probe'),
        ]);
    }

    public function test_forwarded_headers_are_ignored_when_no_proxy_is_configured(): void
    {
        TrustedProxies::apply(null);

        $this->getJson('/__test/proxy-probe', self::FORWARDED)->assertOk()
            ->assertJsonPath('ip', '127.0.0.1')
            ->assertJsonPath('secure', false);
    }

    public function test_a_configured_proxy_supplies_the_client_address_and_scheme(): void
    {
        TrustedProxies::apply(' 10.0.0.0/8 , 127.0.0.1 ');

        $this->getJson('/__test/proxy-probe', self::FORWARDED)->assertOk()
            ->assertJsonPath('ip', '203.0.113.7')
            ->assertJsonPath('secure', true)
            ->assertJsonPath('url', 'https://api.inside.example/probe');
    }

    public function test_headers_from_an_unlisted_peer_cannot_spoof_the_address(): void
    {
        TrustedProxies::apply('10.0.0.1');

        $this->getJson('/__test/proxy-probe', self::FORWARDED)->assertOk()
            ->assertJsonPath('ip', '127.0.0.1')
            ->assertJsonPath('secure', false);
    }

    public function test_the_application_applies_the_configured_value_at_boot(): void
    {
        config(['app.trusted_proxies' => '127.0.0.1']);
        $provider = $this->app->getProvider(AppServiceProvider::class);
        $this->assertInstanceOf(AppServiceProvider::class, $provider);
        $provider->boot();

        $this->getJson('/__test/proxy-probe', self::FORWARDED)->assertOk()
            ->assertJsonPath('ip', '203.0.113.7')
            ->assertJsonPath('secure', true);
    }

    public function test_wildcard_trusts_the_immediate_peer(): void
    {
        TrustedProxies::apply('*');

        $this->getJson('/__test/proxy-probe', self::FORWARDED)->assertOk()
            ->assertJsonPath('ip', '203.0.113.7')
            ->assertJsonPath('secure', true);
    }
}
