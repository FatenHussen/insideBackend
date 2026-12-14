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
        $this->assertDatabaseHas('identity_users', ['phone' => '+963944123456', 'status' => 'active']);
        $this->assertDatabaseCount('consent_records', 2);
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
            $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, $device, '000000'))
                ->assertUnprocessable();
        }
        $this->postJson('/api/v1/mobile/auth/otp/verify', $this->registrationPayload($challenge, $device, '000000'))
            ->assertTooManyRequests()->assertHeader('Retry-After');

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertTooManyRequests();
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

        $user->forceFill(['status' => 'suspended'])->save();
        $this->getJson('/api/v1/mobile/profile')->assertForbidden();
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
