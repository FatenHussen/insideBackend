<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Integrations\HttpGatewaySmsProvider;
use Modules\Identity\Infrastructure\Integrations\UnavailableSmsProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * OTP SMS through an operator gateway (Syriatel / MTN Syria). The gateway is
 * described only by configuration; these tests prove the request is built
 * from it, failures are detected without leaking secrets, and nothing is sent
 * when the configuration is incomplete.
 */
class SmsGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://sms.operator.test/api/send';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'identity.sms.driver' => 'http',
            'identity.sms.message' => 'رمز الدخول: :code',
            'identity.sms.http' => [
                'url' => self::URL, 'method' => 'GET', 'post_format' => 'form',
                'username_param' => 'user_name', 'username' => 'inside',
                'password_param' => 'password', 'password' => 'super-secret-password',
                'sender_param' => 'sender', 'sender' => 'INSIDE',
                'to_param' => 'to', 'message_param' => 'msg',
                'phone_format' => 'international', 'extra_params' => 'unicode=1&job_name=otp',
                'success_contains' => null, 'timeout' => 5,
            ],
        ]);
    }

    public function test_the_configured_driver_selects_the_gateway_and_defaults_to_refusing(): void
    {
        $this->assertInstanceOf(HttpGatewaySmsProvider::class, app(SmsProviderInterface::class));

        config(['identity.sms.driver' => 'unavailable']);
        $this->assertInstanceOf(UnavailableSmsProvider::class, app(SmsProviderInterface::class));
    }

    public function test_get_request_is_built_entirely_from_configuration(): void
    {
        Http::fake([self::URL.'*' => Http::response('OK', 200)]);

        app(SmsProviderInterface::class)->sendVerificationCode('+963944123456', '482915');

        Http::assertSent(function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $request->method() === 'GET'
                && str_starts_with($request->url(), self::URL)
                && $query === [
                    'unicode' => '1', 'job_name' => 'otp', 'user_name' => 'inside', 'password' => 'super-secret-password',
                    'sender' => 'INSIDE', 'to' => '963944123456', 'msg' => 'رمز الدخول: 482915',
                ];
        });
    }

    public function test_post_json_and_local_phone_format(): void
    {
        config(['identity.sms.http.method' => 'POST', 'identity.sms.http.post_format' => 'json', 'identity.sms.http.phone_format' => 'local']);
        Http::fake([self::URL => Http::response(['status' => 'ok'], 200)]);

        app(SmsProviderInterface::class)->sendVerificationCode('+963944123456', '000111');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->isJson() && $request['to'] === '0944123456' && $request['msg'] === 'رمز الدخول: 000111');
    }

    public function test_rejection_is_detected_by_status_or_success_marker_without_leaking_secrets(): void
    {
        config(['identity.sms.http.success_contains' => 'SENT']);
        Http::fakeSequence(self::URL.'*')->push('ERROR: invalid credentials', 200)->push('', 500);

        foreach ([1, 2] as $attempt) {
            try {
                app(SmsProviderInterface::class)->sendVerificationCode('+963944123456', '123456');
                $this->fail('A rejected message must raise.');
            } catch (RuntimeException $exception) {
                $this->assertStringNotContainsString('super-secret-password', $exception->getMessage());
                $this->assertStringNotContainsString('123456', $exception->getMessage());
                $this->assertStringNotContainsString(self::URL, $exception->getMessage());
            }
        }
    }

    public function test_incomplete_or_insecure_configuration_sends_nothing(): void
    {
        Http::fake();

        foreach ([['identity.sms.http.url' => null], ['identity.sms.http.url' => 'http://sms.operator.test/send'], ['identity.sms.http.to_param' => null]] as $override) {
            config($override);
            try {
                app(SmsProviderInterface::class)->sendVerificationCode('+963944123456', '123456');
                $this->fail('Incomplete configuration must refuse to send.');
            } catch (RuntimeException) {
                // Expected.
            }
            config(['identity.sms.http.url' => self::URL, 'identity.sms.http.to_param' => 'to']);
        }

        Http::assertNothingSent();
    }

    public function test_otp_request_delivers_through_the_gateway_and_fails_closed_when_it_rejects(): void
    {
        Http::fakeSequence(self::URL.'*')->push('OK', 200)->push('', 503);
        $device = (string) Str::uuid();

        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '0944 123 456', 'device_id' => $device])->assertStatus(202);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('otp_challenges', ['delivery_status' => 'sent']);

        $this->travel(2)->minutes();
        // A gateway rejection is a 503: the app never claims a code was sent.
        $this->postJson('/api/v1/mobile/auth/otp/request', ['phone' => '0944 123 456', 'device_id' => $device])
            ->assertStatus(503)->assertJsonPath('error.code', 'SERVICE_UNAVAILABLE');
        $this->assertDatabaseHas('otp_challenges', ['delivery_status' => 'failed']);
    }
}
