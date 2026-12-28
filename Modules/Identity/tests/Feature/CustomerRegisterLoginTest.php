<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\OtpChallenge;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Regular customer flow: register a new phone first, then sign in on later visits.
 */
#[Group('customer-identity')]
class CustomerRegisterLoginTest extends TestCase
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

    public function test_a_new_phone_registers_then_signs_in_on_the_next_visit(): void
    {
        $device = fake()->uuid();
        $register = $this->postJson('/api/v1/mobile/auth/register/otp/request', ['phone' => '0944 123 456', 'device_id' => $device])
            ->assertAccepted();
        $this->postJson('/api/v1/mobile/auth/register/otp/verify', [
            'challenge_id' => $register->json('data.challenge_id'),
            'device_id' => $device,
            'code' => $this->sms->codeFor('+963944123456'),
            'display_name' => 'Faten User',
            'accepted_privacy_version' => 'privacy-v1',
            'accepted_terms_version' => 'terms-v1',
        ])->assertOk()
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.user.display_name', 'Faten User')
            ->assertJsonPath('data.user.profile_completed', false);

        $this->assertDatabaseHas('identity_users', ['phone' => '+963944123456', 'status' => 'active']);
        $this->assertDatabaseCount('consent_records', 2);

        $this->travel(61)->seconds();
        $loginDevice = fake()->uuid();
        $login = $this->postJson('/api/v1/mobile/auth/login/otp/request', ['phone' => '+963944123456', 'device_id' => $loginDevice])
            ->assertAccepted();
        $this->postJson('/api/v1/mobile/auth/login/otp/verify', [
            'challenge_id' => $login->json('data.challenge_id'),
            'device_id' => $loginDevice,
            'code' => $this->sms->codeFor('+963944123456'),
        ])->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.profile_completed', false);
    }

    public function test_login_is_refused_until_the_phone_has_registered(): void
    {
        $this->postJson('/api/v1/mobile/auth/login/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'PHONE_NOT_REGISTERED');
        $this->assertSame([], $this->sms->codes);
        $this->assertDatabaseCount('otp_challenges', 0);
        $this->assertDatabaseCount('identity_users', 0);
    }

    public function test_register_is_refused_when_the_phone_already_has_an_account(): void
    {
        User::factory()->create(['phone' => '+963944123456']);

        $this->postJson('/api/v1/mobile/auth/register/otp/request', ['phone' => '+963944123456', 'device_id' => fake()->uuid()])
            ->assertConflict()
            ->assertJsonPath('error.code', 'PHONE_ALREADY_REGISTERED');
        $this->assertSame([], $this->sms->codes);
        $this->assertDatabaseCount('otp_challenges', 0);
    }

    public function test_a_register_code_cannot_be_used_to_sign_in_and_a_login_code_cannot_register(): void
    {
        $device = fake()->uuid();
        $registerId = $this->postJson('/api/v1/mobile/auth/register/otp/request', ['phone' => '+963944123456', 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');
        $code = $this->sms->codeFor('+963944123456');

        $this->postJson('/api/v1/mobile/auth/login/otp/verify', [
            'challenge_id' => $registerId, 'device_id' => $device, 'code' => $code,
        ])->assertUnprocessable();
        $this->assertDatabaseCount('identity_users', 0);

        $this->postJson('/api/v1/mobile/auth/register/otp/verify', [
            'challenge_id' => $registerId, 'device_id' => $device, 'code' => $code,
            'accepted_privacy_version' => 'privacy-v1', 'accepted_terms_version' => 'terms-v1',
        ])->assertOk()->assertJsonPath('data.is_new_user', true);

        $this->travel(61)->seconds();
        $loginDevice = fake()->uuid();
        $loginId = $this->postJson('/api/v1/mobile/auth/login/otp/request', ['phone' => '+963944123456', 'device_id' => $loginDevice])
            ->assertAccepted()->json('data.challenge_id');
        $this->postJson('/api/v1/mobile/auth/register/otp/verify', [
            'challenge_id' => $loginId, 'device_id' => $loginDevice, 'code' => $this->sms->codeFor('+963944123456'),
            'accepted_privacy_version' => 'privacy-v1', 'accepted_terms_version' => 'terms-v1',
        ])->assertUnprocessable();
        $this->assertSame('register', OtpChallenge::findOrFail($registerId)->purpose);
        $this->assertSame('login', OtpChallenge::findOrFail($loginId)->purpose);
    }

    public function test_register_still_requires_the_published_legal_versions(): void
    {
        $device = fake()->uuid();
        $challenge = $this->postJson('/api/v1/mobile/auth/register/otp/request', ['phone' => '+963944123456', 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');

        $this->postJson('/api/v1/mobile/auth/register/otp/verify', [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => $this->sms->codeFor('+963944123456'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['accepted_privacy_version'], 'error.details');
        $this->assertDatabaseCount('identity_users', 0);
    }
}
