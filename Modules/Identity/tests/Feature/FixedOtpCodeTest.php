<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Temporary bootstrap OTP: every phone uses the configured six-digit code and
 * no SMS is sent, except in production where the setting is ignored.
 */
#[Group('customer-identity')]
class FixedOtpCodeTest extends TestCase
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
            'identity.fixed_otp_code' => '000000',
        ]);
        $this->sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $this->sms);
    }

    public function test_every_phone_registers_and_signs_in_with_the_temporary_zero_code(): void
    {
        $device = fake()->uuid();
        $challenge = $this->postJson('/api/v1/mobile/auth/register/otp/request', ['phone' => '0944 123 456', 'device_id' => $device])
            ->assertAccepted()
            ->assertJsonMissing(['code' => '000000'])
            ->json('data.challenge_id');

        $this->assertSame([], $this->sms->codes);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'otp.fixed_code_issued']);

        $this->postJson('/api/v1/mobile/auth/register/otp/verify', [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => '000000',
            'accepted_privacy_version' => 'privacy-v1', 'accepted_terms_version' => 'terms-v1',
        ])->assertOk()->assertJsonPath('data.is_new_user', true);

        $this->travel(61)->seconds();
        $loginDevice = fake()->uuid();
        $login = $this->postJson('/api/v1/mobile/auth/login/otp/request', ['phone' => '+963944123456', 'device_id' => $loginDevice])
            ->assertAccepted()->json('data.challenge_id');
        $this->postJson('/api/v1/mobile/auth/login/otp/verify', [
            'challenge_id' => $login, 'device_id' => $loginDevice, 'code' => '000000',
        ])->assertOk()->assertJsonPath('data.is_new_user', false);
        $this->assertSame([], $this->sms->codes);
    }

    public function test_production_ignores_the_temporary_code_and_keeps_the_sms_path(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        User::factory()->create(['phone' => '+963944123456']);
        $device = fake()->uuid();

        $challenge = $this->postJson('/api/v1/mobile/auth/login/otp/request', ['phone' => '+963944123456', 'device_id' => $device])
            ->assertAccepted()->json('data.challenge_id');
        $sent = $this->sms->codeFor('+963944123456');

        $this->assertNotSame('000000', $sent);
        $this->postJson('/api/v1/mobile/auth/login/otp/verify', [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => '000000',
        ])->assertUnprocessable();
        $this->postJson('/api/v1/mobile/auth/login/otp/verify', [
            'challenge_id' => $challenge, 'device_id' => $device, 'code' => $sent,
        ])->assertOk();
        $this->assertDatabaseMissing('audit_logs', ['event_type' => 'otp.fixed_code_issued']);
    }
}
