<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('foundation')]
class FoundationCorsTest extends TestCase
{
    public function test_allows_configured_dashboard_origin_and_exposes_correlation_header(): void
    {
        config(['cors.allowed_origins' => ['https://dashboard.inside.test']]);

        $response = $this->getJson('/api/v1/health', ['Origin' => 'https://dashboard.inside.test']);

        $response->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://dashboard.inside.test')
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeaderContains('Access-Control-Expose-Headers', 'X-Request-ID');
    }

    public function test_does_not_allow_unconfigured_origin(): void
    {
        config(['cors.allowed_origins' => ['https://dashboard.inside.test']]);

        $response = $this->getJson('/api/v1/health', ['Origin' => 'https://attacker.test']);

        $response->assertOk();
        $this->assertNotSame('https://attacker.test', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_allows_dashboard_preflight_for_request_id_header(): void
    {
        config(['cors.allowed_origins' => ['https://dashboard.inside.test']]);

        $response = $this->options('/api/v1/health', [], [
            'Origin' => 'https://dashboard.inside.test',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'x-request-id,content-type',
        ]);

        $response->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://dashboard.inside.test')
            ->assertHeaderContains('Access-Control-Allow-Methods', 'GET')
            ->assertHeaderContains('Access-Control-Allow-Headers', 'x-request-id');
    }

    /** The dashboard's HTTP client sends X-Requested-With and X-XSRF-TOKEN on the staff login. */
    public function test_allows_dashboard_login_preflight_with_csrf_and_requested_with_headers(): void
    {
        config(['cors.allowed_origins' => ['https://admin.inside.test']]);

        $response = $this->options('/api/v1/admin/auth/login', [], [
            'Origin' => 'https://admin.inside.test',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'x-requested-with,x-xsrf-token,content-type,accept',
        ]);

        $response->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://admin.inside.test')
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeaderContains('Access-Control-Allow-Headers', 'x-requested-with')
            ->assertHeaderContains('Access-Control-Allow-Headers', 'x-xsrf-token');
    }
}
