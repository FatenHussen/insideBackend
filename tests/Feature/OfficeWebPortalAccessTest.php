<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * FR-OFC-10 (D3): an office manages its listings, images and package from a
 * web dashboard with the same functions as the app and the same phone and
 * one-time-code sign-in. The SRS asks for no separate API, so the portal is a
 * browser client of the existing mobile endpoints. This proves a browser on
 * an allowed portal origin can sign in and act as the office, while any other
 * origin is refused by CORS.
 */
#[Group('foundation')]
class OfficeWebPortalAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PORTAL = 'https://office.inside.example';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'cors.allowed_origins' => ['https://dashboard.inside.example', self::PORTAL],
            'identity.otp_secret' => str_repeat('s', 64),
        ]);
    }

    public function test_an_allowed_portal_origin_passes_the_browser_preflight(): void
    {
        $this->call('OPTIONS', '/api/v1/mobile/organizations/me', server: $this->transformHeadersToServerVars([
            'Origin' => self::PORTAL,
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'authorization, content-type',
        ]))->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', self::PORTAL);
    }

    public function test_an_unlisted_origin_gets_no_cors_grant(): void
    {
        $response = $this->call('OPTIONS', '/api/v1/mobile/organizations/me', server: $this->transformHeadersToServerVars([
            'Origin' => 'https://evil.example',
            'Access-Control-Request-Method' => 'GET',
        ]));

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_the_portal_signs_in_with_the_phone_code_and_manages_the_office(): void
    {
        $this->seed(GeographySeeder::class);
        $sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $sms);
        User::factory()->create(['phone' => '+963944123456']);
        $browser = ['Origin' => self::PORTAL];
        // A browser has no hardware id; it generates one and keeps it.
        $device = fake()->uuid();

        $challenge = $this->withHeaders($browser)
            ->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])
            ->assertAccepted()->assertHeader('Access-Control-Allow-Origin', self::PORTAL)
            ->json('data.challenge_id');
        $token = $this->withHeaders($browser)
            ->postJson('/api/v1/mobile/auth/otp/verify', ['challenge_id' => $challenge, 'device_id' => $device, 'code' => $sms->codeFor('+963944123456')])
            ->assertOk()->json('data.token');
        $this->assertIsString($token);

        $regionId = Region::query()->where('code', 'damascus-malki')->value('id');
        $authorized = $browser + ['Authorization' => 'Bearer '.$token];

        $this->withHeaders($authorized)->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'Portal Office', 'address' => 'Malki, Main Street', 'region_id' => $regionId,
        ])->assertCreated();

        $this->withHeaders($authorized)->getJson('/api/v1/mobile/organizations/me')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::PORTAL)
            ->assertJsonPath('data.organization.commercial_name', 'Portal Office');
    }
}
