<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\OtpChallenge;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('customer-identity')]
class CustomerIdentityTest extends TestCase
{
    use LazilyRefreshDatabase;

    private FakeSmsProvider $sms;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'identity.otp_secret' => str_repeat('s', 64),
            'identity.privacy_policy_version' => 'privacy-v1',
            'identity.privacy_policy_url' => 'https://inside.test/privacy',
            'identity.terms_version' => 'terms-v1',
            'identity.terms_url' => 'https://inside.test/terms',
        ]);
        $this->sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $this->sms);
    }

    public function test_new_customer_can_request_and_verify_otp_without_exposing_the_code(): void
    {
        $this->freezeTime();
        $device = fake()->uuid();
        $request = $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '0944 123 456', 'device_id' => $device])
            ->assertAccepted()
            ->assertJsonMissing(['code']);
        $challengeId = $request->json('data.challenge_id');
        $challenge = OtpChallenge::findOrFail($challengeId);

        $this->assertNotSame('+963944123456', $challenge->getRawOriginal('phone'));
        $this->assertNotSame($this->sms->codeFor('+963944123456'), $challenge->code_hash);

        $response = $this->postJson('/api/v1/mobile/auth/otp/verify', [
            'challenge_id' => $challengeId,
            'device_id' => $device,
            'code' => $this->sms->codeFor('+963944123456'),
            'display_name' => 'Faten User',
            'accepted_privacy_version' => 'privacy-v1',
            'accepted_terms_version' => 'terms-v1',
        ])->assertOk()->assertJsonPath('data.is_new_user', true);

        $this->assertIsString($response->json('data.token'));
        // Device tokens follow the same bearer pattern as staff tokens, with a longer lifetime.
        $response->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_at', now()->addDays(90)->toIso8601String());
        $this->assertSame('+963*******56', $response->json('data.user.phone_masked'));
        $response->assertJsonPath('data.user.display_name', 'Faten User')
            ->assertJsonPath('data.user.profile_completed', true)
            ->assertJsonPath('data.user.home_region', null);
        $this->assertDatabaseHas('identity_users', ['phone' => '+963944123456', 'status' => 'active']);
        $this->assertDatabaseCount('consent_records', 2);
    }

    public function test_new_phone_verifies_without_a_name_and_completes_the_profile_with_a_home_area(): void
    {
        [$governorateId, $regionId] = $this->region();
        [$challenge, $device, $code] = $this->challenge();
        $payload = ['challenge_id' => $challenge, 'device_id' => $device, 'code' => $code];

        $this->postJson('/api/v1/mobile/auth/otp/verify', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['accepted_privacy_version'], 'error.details');
        $this->postJson('/api/v1/mobile/auth/otp/verify', $payload + ['accepted_privacy_version' => 'privacy-v1', 'accepted_terms_version' => 'terms-v1'])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.display_name', null)
            ->assertJsonPath('data.user.profile_completed', false)
            ->assertJsonPath('data.user.home_region', null);
        $user = User::query()->where('phone', '+963944123456')->firstOrFail();
        $this->assertNull($user->display_name);
        $this->assertDatabaseCount('consent_records', 2);

        Sanctum::actingAs($user, ['customer']);
        $this->patchJson('/api/v1/mobile/profile', ['display_name' => 'Mohammad Omar', 'home_region_id' => $regionId, 'requested_account_types' => ['individual']])
            ->assertOk()
            ->assertJsonPath('data.user.display_name', 'Mohammad Omar')
            ->assertJsonPath('data.user.profile_completed', true)
            ->assertJsonPath('data.user.home_region', [
                'id' => $regionId, 'name_ar' => 'منطقة تجريبية', 'name_en' => 'Mazzeh',
                'governorate' => ['id' => $governorateId, 'name_ar' => 'دمشق', 'name_en' => 'Damascus'],
            ]);
        $this->getJson('/api/v1/mobile/auth/me')->assertOk()
            ->assertJsonPath('data.user.home_region.id', $regionId)
            ->assertJsonPath('data.user.home_region.governorate.id', $governorateId);
        $this->getJson('/api/v1/mobile/profile')->assertOk()->assertJsonPath('data.user.home_region.name_en', 'Mazzeh');

        $this->travel(61)->seconds();
        [$challenge, $device, $code] = $this->challenge();
        $this->postJson('/api/v1/mobile/auth/otp/verify', ['challenge_id' => $challenge, 'device_id' => $device, 'code' => $code])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.profile_completed', true)
            ->assertJsonPath('data.user.home_region.id', $regionId);
    }

    public function test_home_area_must_be_an_active_catalogue_region_and_can_be_cleared(): void
    {
        [$governorateId, $regionId] = $this->region();
        [, $inactiveRegionId] = $this->region(active: false, code: 'test-closed-area');
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['customer']);

        $this->patchJson('/api/v1/mobile/profile', ['home_region_id' => $inactiveRegionId])
            ->assertUnprocessable()->assertJsonValidationErrors(['home_region_id'], 'error.details');
        $this->patchJson('/api/v1/mobile/profile', ['home_region_id' => fake()->uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors(['home_region_id'], 'error.details');
        $this->assertNull($user->fresh()?->home_region_id);

        $this->patchJson('/api/v1/mobile/profile', ['home_region_id' => $governorateId])->assertOk()
            ->assertJsonPath('data.user.home_region.id', $governorateId)
            ->assertJsonPath('data.user.home_region.governorate', null);
        $this->patchJson('/api/v1/mobile/profile', ['home_region_id' => $regionId])->assertOk()
            ->assertJsonPath('data.user.home_region.governorate.id', $governorateId);
        $this->patchJson('/api/v1/mobile/profile', ['home_region_id' => null])->assertOk()
            ->assertJsonPath('data.user.home_region', null);
    }

    public function test_otp_is_bound_to_device_and_cannot_be_replayed(): void
    {
        [$challenge, $device, $code] = $this->challenge();

        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, fake()->uuid(), $code))
            ->assertUnprocessable();
        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, $device, $code))
            ->assertOk();
        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, $device, $code))
            ->assertUnprocessable();
    }

    public function test_five_wrong_codes_lock_the_phone_across_challenges(): void
    {
        [$challenge, $device] = $this->challenge();
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            // A wrong code says how many tries are left; details.code stays for older clients.
            $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, $device, '000000'))
                ->assertUnprocessable()
                ->assertJsonPath('error.code', 'OTP_CODE_INCORRECT')
                ->assertJsonPath('error.details.attempts_remaining', 5 - $attempt)
                ->assertJsonPath('error.details.attempt_limit', 5)
                ->assertJsonValidationErrors(['code'], 'error.details');
        }
        // The fifth wrong code locks the phone: OTP_LOCKED, not a plain rate limit.
        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, $device, '000000'))
            ->assertTooManyRequests()->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'OTP_LOCKED')
            ->assertJsonPath('error.details.attempt_limit', 5)
            ->assertJsonStructure(['error' => ['details' => ['retry_after_seconds', 'locked_until']]]);
        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, $device, '000000'))
            ->assertTooManyRequests()->assertJsonPath('error.code', 'OTP_LOCKED');

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertTooManyRequests()->assertHeader('Retry-After')->assertJsonPath('error.code', 'OTP_LOCKED');
    }

    public function test_an_expired_or_replaced_challenge_is_not_counted_as_a_wrong_code(): void
    {
        [$challenge, $device] = $this->challenge();
        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, fake()->uuid(), '000000'))
            ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['code'], 'error.details');
        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload(fake()->uuid(), $device, '000000'))
            ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_the_challenge_says_how_many_tries_the_phone_has_left(): void
    {
        $device = fake()->uuid();
        $first = $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])->assertAccepted()
            ->assertJsonPath('data.attempt_limit', 5)
            ->assertJsonPath('data.attempts_remaining', 5)
            ->json('data.challenge_id');
        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($first, $device, '000000'))->assertUnprocessable();

        // A cooldown is a plain rate limit, not a lock; it says which limit applied.
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])
            ->assertTooManyRequests()->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertJsonPath('error.details.scope', 'resend_cooldown')
            ->assertJsonPath('error.details.limit', null)
            ->assertJsonPath('error.details.window_seconds', 60);
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])->assertAccepted()
            ->assertJsonPath('data.attempts_remaining', 4);
    }

    /** Screen «تجاوز حد الرموز»: «طلبت 3 رموز خلال ساعة. يمكنك طلب رمز جديد بعد …». */
    public function test_the_hourly_code_quota_says_its_limit_and_when_a_code_is_available_again(): void
    {
        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])->assertAccepted();
            $this->travel(61)->seconds();
        }

        $refused = $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertTooManyRequests()->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertJsonPath('error.details.scope', 'phone_hourly')
            ->assertJsonPath('error.details.limit', 3)
            ->assertJsonPath('error.details.window_seconds', 3600);
        $retryAfter = (int) $refused->json('error.details.retry_after_seconds');
        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(3600, $retryAfter);
        $this->assertNotNull($refused->json('error.details.available_at'));
    }

    public function test_customer_auth_has_its_own_rate_limit_counter(): void
    {
        // Public reads from the same address do not use up the sign-in budget.
        for ($request = 1; $request <= 25; $request++) {
            $this->getJson('/api/v1/public/exchange-rates/current');
        }
        $this->postJson('/api/v1/mobile/auth/login/otp/request', ['phone' => '+963944123499', 'device_id' => fake()->uuid()])
            ->assertStatus(404)->assertJsonPath('error.code', 'PHONE_NOT_REGISTERED');
    }

    public function test_resend_cooldown_and_hourly_limit_are_enforced(): void
    {
        $device = fake()->uuid();
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])->assertAccepted();
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])->assertAccepted();
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])->assertAccepted();
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])->assertTooManyRequests();
    }

    public function test_profile_rejects_privileged_fields_and_inactive_customer_is_denied(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['customer']);

        $this->patchJson('/api/v1/mobile/profile', ['display_name' => 'Updated', 'status' => 'active', 'roles' => ['administrator']])
            ->assertUnprocessable();
        $this->assertNotSame('Updated', $user->fresh()->display_name);

        $user->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspension_user_message' => 'Account paused'])->save();
        $this->getJson('/api/v1/mobile/profile')->assertForbidden()
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED')
            ->assertJsonPath('error.details.reason', 'Account paused');
    }

    public function test_device_revocation_is_scoped_to_the_authenticated_customer(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $deviceId = fake()->uuid();
        DB::table('user_devices')->insert([
            'id' => $deviceId, 'user_id' => $owner->id, 'device_identifier' => fake()->uuid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($attacker, ['customer']);

        $this->deleteJson('/api/v1/mobile/auth/devices/'.$deviceId)->assertNotFound();
        $this->assertNull(DB::table('user_devices')->where('id', $deviceId)->value('revoked_at'));
    }

    public function test_the_device_list_reports_dates_in_iso_format(): void
    {
        $user = User::factory()->create();
        DB::table('user_devices')->insert([
            'id' => fake()->uuid(), 'user_id' => $user->id, 'device_identifier' => fake()->uuid(),
            'last_seen_at' => '2026-12-15 09:30:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Sanctum::actingAs($user, ['customer']);

        $this->getJson('/api/v1/mobile/auth/devices')->assertOk()
            ->assertJsonPath('data.devices.0.last_seen_at', '2026-12-15T09:30:00.000000Z')
            ->assertJsonPath('data.devices.0.revoked_at', null);
    }

    public function test_deletion_confirmation_marks_pending_and_revokes_tokens_without_claiming_completion(): void
    {
        $user = User::factory()->create(['phone' => '+963944123456']);
        $token = $user->createToken('phone', ['customer']);
        Sanctum::actingAs($user, ['customer']);
        $device = fake()->uuid();
        $request = $this->postJson('/api/v1/mobile/account/deletion/request', ['device_id' => $device, 'confirmation' => true])->assertAccepted();

        $response = $this->postJson('/api/v1/mobile/account/deletion/confirm', [
            'challenge_id' => $request->json('data.challenge_id'), 'device_id' => $device,
            'code' => $this->sms->codeFor('+963944123456'), 'confirmation' => true,
        ]);
        $response->assertAccepted()
            ->assertJsonPath('data.account_status', 'deletion_pending')
            ->assertJsonPath('data.integration_status', 'pending');

        $this->assertSame('deletion_pending', $user->fresh()->status);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
        $this->assertDatabaseHas('account_deletion_requests', ['user_id' => $user->id, 'status' => 'awaiting_integrations']);
    }

    /** @return array{string, string, string} */
    private function challenge(): array
    {
        $device = fake()->uuid();
        $response = $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => $device])->assertAccepted();

        return [$response->json('data.challenge_id'), $device, $this->sms->codeFor('+963944123456')];
    }

    /**
     * A region inside the Damascus governorate, written by table name as
     * Identity does not depend on the Catalog module.
     *
     * @return array{string, string} governorate id and region id
     */
    private function region(bool $active = true, string $code = 'test-mazzeh'): array
    {
        $governorateId = DB::table('catalog_regions')->where('code', 'damascus')->value('id');
        if (! is_string($governorateId)) {
            $governorateId = fake()->uuid();
            DB::table('catalog_regions')->insert([
                'id' => $governorateId, 'parent_id' => null, 'code' => 'damascus', 'name_ar' => 'دمشق', 'name_en' => 'Damascus',
                'kind' => 'governorate', 'display_order' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $regionId = fake()->uuid();
        DB::table('catalog_regions')->insert([
            'id' => $regionId, 'parent_id' => $governorateId, 'code' => $code,
            'name_ar' => $active ? 'منطقة تجريبية' : 'منطقة مغلقة', 'name_en' => $active ? 'Mazzeh' : 'Kafr Sousa',
            'kind' => 'region', 'display_order' => 10, 'is_active' => $active, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$governorateId, $regionId];
    }

    /** @return array<string, mixed> */
    private function registrationPayload(string $challenge, string $device, string $code): array
    {
        return [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => $code,
            'display_name' => 'Identity User', 'accepted_privacy_version' => 'privacy-v1',
            'accepted_terms_version' => 'terms-v1',
        ];
    }
}
