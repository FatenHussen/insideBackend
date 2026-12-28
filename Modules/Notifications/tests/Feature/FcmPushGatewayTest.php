<?php

namespace Modules\Notifications\Tests\Feature;

use App\Shared\Contracts\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Application\Services\NotificationTemplates;
use Modules\Notifications\Domain\Contracts\PushGateway;
use Modules\Notifications\Infrastructure\Integrations\FcmPushGateway;
use Modules\Notifications\Infrastructure\Integrations\UnavailablePushGateway;
use Modules\Notifications\Infrastructure\Persistence\Models\DeviceToken;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Notifications\Infrastructure\Persistence\Models\NotificationDelivery;
use RuntimeException;
use Tests\TestCase;

/**
 * Push through Firebase Cloud Messaging HTTP v1, switched on by configuration
 * only. The service account is a throwaway RSA key and every Google endpoint
 * is faked: these tests prove the signed token exchange, the per-device send,
 * token caching, dead-token revocation and provider errors, and that only the
 * unavailable gateway is bound until FCM is fully configured.
 */
class FcmPushGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const PROJECT = 'inside-test';

    private const CLIENT_EMAIL = 'push@inside-test.iam.gserviceaccount.com';

    private const SEND_URL = 'https://fcm.googleapis.com/v1/projects/inside-test/messages:send';

    private const ACCESS_TOKEN = 'ya29.test-access-token';

    private const MESSAGE_NAME = 'projects/inside-test/messages/0:1';

    /** @var array{private: string, public: string}|null */
    private static ?array $keyPair = null;

    /** @var array<string, string> */
    private array $serviceAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->serviceAccount = [
            'type' => 'service_account', 'project_id' => self::PROJECT, 'private_key_id' => 'key-1',
            'private_key' => self::keyPair()['private'], 'client_email' => self::CLIENT_EMAIL,
            'token_uri' => FcmPushGateway::TOKEN_URL,
        ];
        config([
            'notifications.push.driver' => 'fcm',
            'notifications.push.fcm.project_id' => self::PROJECT,
            'notifications.push.fcm.credentials' => base64_encode((string) json_encode($this->serviceAccount)),
        ]);
        app(NotificationTemplates::class)->register(['test.push' => [
            'category' => 'operational', 'screen' => 'my_requests',
            'title_ar' => 'طلب جديد', 'title_en' => 'New request', 'body_ar' => ':count عروض', 'body_en' => ':count offers',
        ]]);
    }

    public function test_a_notification_is_pushed_after_a_signed_service_account_token_exchange(): void
    {
        $this->fakeGoogle();
        $user = User::factory()->create();
        $this->registerDevice($user, 'android', $this->deviceToken('phone'));

        app(NotificationDispatcher::class)->toCustomer($user->id, 'test.push', ['count' => 3, 'urgent' => true], 'push-1');

        $delivery = NotificationDelivery::query()->sole();
        $this->assertSame(NotificationDelivery::STATUS_SENT, $delivery->status);
        $this->assertSame(self::MESSAGE_NAME, $delivery->provider_reference);
        $this->assertNull($delivery->last_error);

        $requests = $this->recordedRequests();
        $this->assertCount(2, $requests);
        [$exchange, $send] = $requests;

        $this->assertSame(FcmPushGateway::TOKEN_URL, $exchange->url());
        $this->assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $exchange['grant_type']);
        [$header, $claims, $signature] = explode('.', $exchange['assertion']);
        $this->assertSame(1, openssl_verify($header.'.'.$claims, $this->base64UrlDecode($signature), self::keyPair()['public'], OPENSSL_ALGO_SHA256));
        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'key-1'], json_decode($this->base64UrlDecode($header), true));
        $claims = json_decode($this->base64UrlDecode($claims), true);
        $this->assertSame(self::CLIENT_EMAIL, $claims['iss']);
        $this->assertSame(FcmPushGateway::SCOPE, $claims['scope']);
        $this->assertSame(FcmPushGateway::TOKEN_URL, $claims['aud']);
        $this->assertSame(3600, $claims['exp'] - $claims['iat']);

        $this->assertSame(self::SEND_URL, $send->url());
        $this->assertSame(['Bearer '.self::ACCESS_TOKEN], $send->header('Authorization'));
        $this->assertSame($this->deviceToken('phone'), $send['message']['token']);
        $this->assertSame(['title' => 'طلب جديد', 'body' => '3 عروض'], $send['message']['notification']);
        $this->assertSame([
            'notification_id' => InboxNotification::query()->sole()->id, 'type' => 'test.push', 'category' => 'operational',
            'screen' => 'my_requests', 'count' => '3', 'urgent' => 'true',
        ], $send['message']['data']);
        $this->assertSame('HIGH', $send['message']['android']['priority']);
    }

    public function test_a_question_with_inline_answers_carries_them_on_the_push(): void
    {
        $this->fakeGoogle();
        $user = User::factory()->create();
        $this->registerDevice($user, 'ios', $this->deviceToken('iphone'));
        $this->registerDevice($user, 'android', $this->deviceToken('phone'));

        app(NotificationDispatcher::class)->toCustomer($user->id, 'listing.availability_question', [
            'listing_id' => (string) Str::uuid7(), 'reference' => 'LST-00000001', 'title' => 'شقة بإطلالة مفتوحة', 'check_id' => (string) Str::uuid7(),
        ], 'availability-1');
        app(NotificationDispatcher::class)->toCustomer($user->id, 'test.push', ['count' => 1], 'push-1');

        $sends = array_values(array_filter($this->recordedRequests(), fn (Request $request): bool => $request->url() === self::SEND_URL));
        $this->assertCount(4, $sends);
        $find = fn (string $device, string $type): Request => collect($sends)->sole(
            fn (Request $send): bool => $send['message']['token'] === $this->deviceToken($device) && $send['message']['data']['type'] === $type,
        );
        $iphone = $find('iphone', 'listing.availability_question');
        $phone = $find('phone', 'listing.availability_question');
        $plainIphone = $find('iphone', 'test.push');

        $this->assertSame(['title' => 'هل ما زال «شقة بإطلالة مفتوحة» متاحًا؟', 'body' => 'أكّد إتاحة الإعلان LST-00000001 أو علّمه «بيع» أو «أُجّر».'], $iphone['message']['notification']);
        $this->assertSame('listing.availability_question', $iphone['message']['apns']['payload']['aps']['category']);
        $this->assertSame('available,sold,rented', $iphone['message']['data']['actions']);
        $this->assertSame('listing.availability_question', $phone['message']['data']['type']);
        $this->assertSame('available,sold,rented', $phone['message']['data']['actions']);

        $this->assertArrayNotHasKey('category', $plainIphone['message']['apns']['payload']['aps']);
        $this->assertArrayNotHasKey('actions', $plainIphone['message']['data']);
    }

    public function test_the_access_token_is_cached_until_shortly_before_it_expires(): void
    {
        $this->fakeGoogle();
        $devices = [['platform' => 'ios', 'token' => $this->deviceToken('tablet')]];

        $this->assertTrue($this->gateway()->send($devices, 'Title', 'Body', ['id' => 'a'])['sent']);
        $this->assertTrue($this->gateway()->send($devices, 'Title', 'Body', ['id' => 'b'])['sent']);

        $this->assertSame(1, $this->tokenRequestCount());
        $this->assertCount(2, $this->sentDeviceTokens());
        Http::assertSent(fn (Request $request): bool => $request->url() === self::SEND_URL
            && $request['message']['apns']['headers']['apns-priority'] === '10');

        $this->travel(3599 - FcmPushGateway::TOKEN_REFRESH_MARGIN + 1)->seconds();
        $this->gateway()->send($devices, 'Title', 'Body', []);

        $this->assertSame(2, $this->tokenRequestCount());
    }

    public function test_an_access_token_fcm_rejects_is_renewed_once_and_cached(): void
    {
        Http::fake([
            FcmPushGateway::TOKEN_URL => Http::sequence()
                ->push(['access_token' => 'ya29.revoked-token', 'expires_in' => 3599, 'token_type' => 'Bearer'])
                ->push(['access_token' => self::ACCESS_TOKEN, 'expires_in' => 3599, 'token_type' => 'Bearer']),
            self::SEND_URL => fn (Request $request) => $request->header('Authorization') === ['Bearer ya29.revoked-token']
                ? Http::response(['error' => ['code' => 401, 'status' => 'UNAUTHENTICATED', 'message' => 'Request had invalid authentication credentials.']], 401)
                : Http::response(['name' => self::MESSAGE_NAME]),
        ]);
        $devices = [['platform' => 'android', 'token' => $this->deviceToken('phone')]];

        $this->assertSame(['sent' => true, 'reference' => self::MESSAGE_NAME, 'error' => null], $this->gateway()->send($devices, 'Title', 'Body', []));
        $this->assertTrue($this->gateway()->send($devices, 'Second title', 'Body', [])['sent']);

        $requests = $this->recordedRequests();
        $this->assertSame(
            [FcmPushGateway::TOKEN_URL, self::SEND_URL, FcmPushGateway::TOKEN_URL, self::SEND_URL, self::SEND_URL],
            array_map(fn (Request $request): string => $request->url(), $requests),
        );
        $this->assertSame(['Bearer '.self::ACCESS_TOKEN], $requests[4]->header('Authorization'));
    }

    public function test_dead_tokens_are_revoked_while_live_devices_still_receive(): void
    {
        $user = User::factory()->create();
        $live = $this->registerDevice($user, 'android', $this->deviceToken('live'));
        $unregistered = $this->registerDevice($user, 'ios', $this->deviceToken('uninstalled'));
        $invalid = $this->registerDevice($user, 'web', $this->deviceToken('malformed'));
        $this->fakeGoogle([
            $this->deviceToken('uninstalled') => [404, $this->fcmError(404, 'NOT_FOUND', 'Requested entity was not found.', 'UNREGISTERED')],
            $this->deviceToken('malformed') => [400, $this->fcmError(400, 'INVALID_ARGUMENT', 'The registration token is not a valid FCM registration token', 'INVALID_ARGUMENT', 'message.token')],
        ]);

        app(NotificationDispatcher::class)->toCustomer($user->id, 'test.push', ['count' => 1], 'push-1');

        $delivery = NotificationDelivery::query()->sole();
        $this->assertSame(NotificationDelivery::STATUS_SENT, $delivery->status);
        $this->assertStringStartsWith('fcm 2/3 failed: ', (string) $delivery->last_error);
        $this->assertStringContainsString('UNREGISTERED', (string) $delivery->last_error);
        $this->assertStringContainsString('INVALID_ARGUMENT', (string) $delivery->last_error);
        $this->assertStringEndsWith('; 2 dead tokens revoked', (string) $delivery->last_error);
        $this->assertNull($live->fresh()?->revoked_at);
        $this->assertNotNull($unregistered->fresh()?->revoked_at);
        $this->assertNotNull($invalid->fresh()?->revoked_at);

        app(NotificationDispatcher::class)->toCustomer($user->id, 'test.push', ['count' => 2], 'push-2');

        $sends = array_count_values($this->sentDeviceTokens());
        $this->assertSame(2, $sends[$this->deviceToken('live')]);
        $this->assertSame(1, $sends[$this->deviceToken('uninstalled')]);
        $this->assertSame(1, $sends[$this->deviceToken('malformed')]);
    }

    public function test_provider_errors_fail_the_delivery_without_revoking_tokens(): void
    {
        $user = User::factory()->create();
        $busy = $this->registerDevice($user, 'android', $this->deviceToken('busy'));
        $rejected = $this->registerDevice($user, 'ios', $this->deviceToken('rejected'));
        $this->fakeGoogle([
            $this->deviceToken('busy') => [503, ['error' => ['code' => 503, 'status' => 'UNAVAILABLE', 'message' => 'The service is currently unavailable.']]],
            $this->deviceToken('rejected') => [400, $this->fcmError(400, 'INVALID_ARGUMENT', "Invalid value at 'message.data[0].value'", 'INVALID_ARGUMENT', 'message.data[0].value')],
        ]);

        app(NotificationDispatcher::class)->toCustomer($user->id, 'test.push', ['count' => 1], 'push-1');

        $delivery = NotificationDelivery::query()->sole();
        $this->assertSame(NotificationDelivery::STATUS_FAILED, $delivery->status);
        $this->assertNull($delivery->provider_reference);
        $this->assertStringStartsWith('fcm 2/2 failed: ', (string) $delivery->last_error);
        $this->assertStringContainsString('UNAVAILABLE', (string) $delivery->last_error);
        $this->assertStringContainsString('INVALID_ARGUMENT', (string) $delivery->last_error);
        $this->assertStringNotContainsString('revoked', (string) $delivery->last_error);
        $this->assertStringNotContainsString($this->deviceToken('busy'), (string) $delivery->last_error);
        $this->assertNull($busy->fresh()?->revoked_at);
        $this->assertNull($rejected->fresh()?->revoked_at);
    }

    public function test_a_rejected_token_exchange_sends_nothing_and_reports_why_without_secrets(): void
    {
        Http::fake([FcmPushGateway::TOKEN_URL => Http::response(['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'], 400)]);

        $result = $this->gateway()->send([['platform' => 'android', 'token' => $this->deviceToken('phone')]], 'Title', 'Body', []);

        $this->assertSame(['sent' => false, 'reference' => null, 'error' => 'fcm_auth_failed: HTTP 400 invalid_grant'], $result);
        $this->assertSame(1, $this->tokenRequestCount());
        $this->assertSame([], $this->sentDeviceTokens());
    }

    public function test_fcm_is_bound_only_when_selected_and_its_credentials_parse(): void
    {
        $this->assertInstanceOf(FcmPushGateway::class, $this->gateway());

        $relativePath = 'storage/framework/testing/fcm-'.Str::random(8).'.json';
        file_put_contents(base_path($relativePath), json_encode($this->serviceAccount));
        try {
            foreach ([$relativePath, base_path($relativePath)] as $path) {
                config(['notifications.push.fcm.credentials' => $path]);
                $this->assertInstanceOf(FcmPushGateway::class, $this->gateway(), $path);
            }
        } finally {
            unlink(base_path($relativePath));
        }

        $withoutKey = $this->serviceAccount;
        unset($withoutKey['private_key']);
        $unusable = [
            'driver left unavailable' => ['notifications.push.driver' => 'unavailable'],
            'no credentials' => ['notifications.push.fcm.credentials' => null],
            'no project id' => ['notifications.push.fcm.project_id' => ''],
            'missing key file' => ['notifications.push.fcm.credentials' => base_path('storage/framework/testing/missing-firebase.json')],
            'not json' => ['notifications.push.fcm.credentials' => base64_encode('not json')],
            'no private key' => ['notifications.push.fcm.credentials' => base64_encode((string) json_encode($withoutKey))],
            'unusable private key' => ['notifications.push.fcm.credentials' => base64_encode((string) json_encode(['private_key' => 'not a key'] + $this->serviceAccount))],
        ];
        foreach ($unusable as $case => $override) {
            config([
                'notifications.push.driver' => 'fcm',
                'notifications.push.fcm.project_id' => self::PROJECT,
                'notifications.push.fcm.credentials' => base64_encode((string) json_encode($this->serviceAccount)),
            ]);
            config($override);
            $this->assertInstanceOf(UnavailablePushGateway::class, $this->gateway(), $case);
        }

        Http::fake();
        $user = User::factory()->create();
        $this->registerDevice($user, 'android', $this->deviceToken('phone'));

        app(NotificationDispatcher::class)->toCustomer($user->id, 'test.push', ['count' => 1], 'push-1');

        $this->assertDatabaseHas('notification_deliveries', ['status' => NotificationDelivery::STATUS_SKIPPED, 'last_error' => 'provider_not_configured']);
        Http::assertNothingSent();
    }

    /**
     * Fakes the OAuth token endpoint and FCM. A device token listed here gets
     * its [status, body]; any other device token is accepted.
     *
     * @param  array<string, array{0: int, 1: array<string, mixed>}>  $deviceResponses
     */
    private function fakeGoogle(array $deviceResponses = []): void
    {
        Http::fake(function (Request $request) use ($deviceResponses) {
            if ($request->url() === FcmPushGateway::TOKEN_URL) {
                return Http::response(['access_token' => self::ACCESS_TOKEN, 'expires_in' => 3599, 'token_type' => 'Bearer']);
            }

            [$status, $body] = $deviceResponses[$request['message']['token']] ?? [200, ['name' => self::MESSAGE_NAME]];

            return Http::response($body, $status);
        });
    }

    /** @return array<string, mixed> FCM v1's error body, with the FCM error code and an optional field violation */
    private function fcmError(int $code, string $status, string $message, string $fcmErrorCode, ?string $violatedField = null): array
    {
        $details = [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => $fcmErrorCode]];
        if ($violatedField !== null) {
            $details[] = ['@type' => 'type.googleapis.com/google.rpc.BadRequest', 'fieldViolations' => [['field' => $violatedField, 'description' => $message]]];
        }

        return ['error' => ['code' => $code, 'message' => $message, 'status' => $status, 'details' => $details]];
    }

    /** The gateway as the delivery job resolves it, freshly bound from the current configuration. */
    private function gateway(): PushGateway
    {
        return app(PushGateway::class);
    }

    /** @return list<Request> every faked request, in the order it was sent */
    private function recordedRequests(): array
    {
        return Http::recorded()->map(fn (array $exchange): Request => $exchange[0])->values()->all();
    }

    private function tokenRequestCount(): int
    {
        return count(array_filter($this->recordedRequests(), fn (Request $request): bool => $request->url() === FcmPushGateway::TOKEN_URL));
    }

    /** @return list<string> the device tokens posted to FCM, in order */
    private function sentDeviceTokens(): array
    {
        $sends = array_filter($this->recordedRequests(), fn (Request $request): bool => $request->url() === self::SEND_URL);

        return array_values(array_map(fn (Request $request): string => $request['message']['token'], $sends));
    }

    private function registerDevice(User $user, string $platform, string $token): DeviceToken
    {
        return DeviceToken::query()->create([
            'user_id' => $user->id, 'platform' => $platform, 'token_hash' => hash('sha256', $token),
            'token' => $token, 'last_registered_at' => now(),
        ]);
    }

    private function deviceToken(string $name): string
    {
        return 'fcm-'.$name.':'.str_repeat('A1b2', 35);
    }

    private function base64UrlDecode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'));
    }

    /**
     * A throwaway 2048-bit RSA service-account key, generated once per run.
     * The empty config file lets OpenSSL generate keys on hosts without a
     * system openssl.cnf, such as Windows PHP builds.
     *
     * @return array{private: string, public: string}
     */
    private static function keyPair(): array
    {
        if (self::$keyPair !== null) {
            return self::$keyPair;
        }

        $config = (string) tempnam(sys_get_temp_dir(), 'openssl');
        try {
            $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config];
            $key = openssl_pkey_new($options);
            if ($key === false || ! openssl_pkey_export($key, $privateKey, null, $options)) {
                throw new RuntimeException('A throwaway RSA key could not be generated.');
            }
            $details = openssl_pkey_get_details($key);
            if ($details === false) {
                throw new RuntimeException('A throwaway RSA key could not be read.');
            }

            return self::$keyPair = ['private' => (string) $privateKey, 'public' => (string) $details['key']];
        } finally {
            unlink($config);
        }
    }
}
