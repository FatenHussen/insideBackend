<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Identity\Tests\Support\FakeSmsProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Demo customer accounts: a configured demo phone logs in with the fixed
 * code and no SMS, while every other phone, and a switched-off or malformed
 * configuration, keeps the normal SMS path.
 */
#[Group('customer-identity')]
class DemoLoginTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const DEMO_CODE = '246810';

    private FakeSmsProvider $sms;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'identity.otp_secret' => str_repeat('s', 64),
            'identity.demo_accounts' => [
                'enabled' => true,
                'code' => self::DEMO_CODE,
                'phones' => ['seeker' => '0944 000 001', 'owner' => 'not a phone'],
            ],
        ]);
        $this->sms = new FakeSmsProvider;
        $this->app->instance(SmsProviderInterface::class, $this->sms);
    }

    public function test_a_demo_phone_logs_in_with_the_fixed_code_without_an_sms(): void
    {
        $seeker = User::factory()->create(['phone' => '+963944000001', 'display_name' => 'سارة (تجريبي)']);
        $device = fake()->uuid();

        $challenge = $this->requestCode('+963 944 000 001', $device)->assertAccepted()->assertJsonMissing(['code' => self::DEMO_CODE])->json('data.challenge_id');
        $this->assertSame([], $this->sms->codes);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'otp.demo_code_issued']);

        $this->postJson('/api/v1/mobile/auth/otp/verify', ['challenge_id' => $challenge, 'device_id' => $device, 'code' => '135790'])
            ->assertUnprocessable();
        $this->postJson('/api/v1/mobile/auth/otp/verify', ['challenge_id' => $challenge, 'device_id' => $device, 'code' => self::DEMO_CODE])
            ->assertOk()
            ->assertJsonPath('data.is_new_user', false)
            ->assertJsonPath('data.user.id', $seeker->id);
    }

    public function test_other_phones_keep_the_sms_path_and_cannot_use_the_demo_code(): void
    {
        User::factory()->create(['phone' => '+963944000002']);
        $device = fake()->uuid();

        $challenge = $this->requestCode('+963944000002', $device)->assertAccepted()->json('data.challenge_id');
        $sent = $this->sms->codeFor('+963944000002');

        if ($sent !== self::DEMO_CODE) {
            $this->postJson('/api/v1/mobile/auth/otp/verify', ['challenge_id' => $challenge, 'device_id' => $device, 'code' => self::DEMO_CODE])
                ->assertUnprocessable();
        }
        $this->postJson('/api/v1/mobile/auth/otp/verify', ['challenge_id' => $challenge, 'device_id' => $device, 'code' => $sent])->assertOk();
    }

    public function test_a_switched_off_or_malformed_configuration_sends_an_sms_to_demo_phones_too(): void
    {
        config(['identity.demo_accounts.enabled' => false]);
        $this->requestCode('+963944000001', fake()->uuid())->assertAccepted();
        $this->assertArrayHasKey('+963944000001', $this->sms->codes);

        $this->sms->codes = [];
        $this->travel(5)->minutes();
        config(['identity.demo_accounts.enabled' => true, 'identity.demo_accounts.code' => '12345']);
        $this->requestCode('+963944000001', fake()->uuid())->assertAccepted();
        $this->assertArrayHasKey('+963944000001', $this->sms->codes);
        $this->assertDatabaseMissing('audit_logs', ['event_type' => 'otp.demo_code_issued']);
    }

    /** @return TestResponse<Response> */
    private function requestCode(string $phone, string $device): TestResponse
    {
        return $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => $phone, 'device_id' => $device]);
    }
}
