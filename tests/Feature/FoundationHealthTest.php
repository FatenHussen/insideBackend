<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('foundation')]
class FoundationHealthTest extends TestCase
{
    public function test_returns_public_liveness_contract_without_infrastructure_dependencies(): void
    {
        config([
            'database.connections.sqlite.database' => storage_path('framework/testing-health-database-does-not-exist.sqlite'),
            'cache.default' => 'unavailable',
            'queue.default' => 'unavailable',
            'session.driver' => 'database',
        ]);
        $requestId = '6a54a72e-845b-4e90-880a-d9bd4b275441';

        $response = $this->get('/api/v1/health', ['X-Request-ID' => $requestId]);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('X-Request-ID', $requestId)
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeaderMissing('Set-Cookie')
            ->assertExactJson([
                'success' => true,
                'data' => [
                    'status' => 'ok',
                    'service' => 'inside-backend',
                    'api_version' => 'v1',
                ],
                'meta' => ['request_id' => $requestId],
            ]);
        $this->assertSame(url('/api/v1/health'), route('api.v1.health'));
    }

    public function test_generates_a_request_id_when_header_is_missing(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
        $requestId = $response->headers->get('X-Request-ID');
        $this->assertIsString($requestId);
        $this->assertTrue(Str::isUuid($requestId));
        $response->assertJsonPath('meta.request_id', $requestId);
    }

    public function test_replaces_invalid_request_id_instead_of_reflecting_untrusted_text(): void
    {
        $response = $this->getJson('/api/v1/health', ['X-Request-ID' => 'attacker-controlled-log-content']);

        $response->assertOk();
        $requestId = $response->headers->get('X-Request-ID');
        $this->assertIsString($requestId);
        $this->assertTrue(Str::isUuid($requestId));
        $response->assertJsonPath('meta.request_id', $requestId)
            ->assertDontSee('attacker-controlled-log-content');
    }
}
