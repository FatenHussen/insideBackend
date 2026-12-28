<?php

namespace Modules\Notifications\Infrastructure\Integrations;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Modules\Notifications\Domain\Contracts\PushGateway;
use Modules\Notifications\Infrastructure\Persistence\Models\DeviceToken;
use RuntimeException;

/**
 * Push delivery through Firebase Cloud Messaging HTTP v1.
 *
 * The OAuth2 access token comes from the service account through a signed
 * (RS256) JWT-bearer grant and is cached, encrypted, until shortly before it
 * expires. FCM v1 has no multicast, so each device token is its own request,
 * and the push counts as sent when at least one device accepted it.
 *
 * A token FCM reports as UNREGISTERED, or rejects as an invalid registration
 * token, will never work again: its registration is revoked exactly as if the
 * app had unregistered, so later notifications skip it. Errors carry only FCM
 * status codes and counts, never the key, the access token or a device token.
 */
final class FcmPushGateway implements PushGateway
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const SEND_URL = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';

    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** Seconds before the access token expires at which a new one is requested. */
    public const TOKEN_REFRESH_MARGIN = 300;

    public function __construct(
        private FcmCredentials $credentials,
        private HttpFactory $http,
        private CacheRepository $cache,
        private Encrypter $encrypter,
    ) {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(array $devices, string $title, string $body, array $data): array
    {
        if ($devices === []) {
            return ['sent' => false, 'reference' => null, 'error' => 'no_registered_device'];
        }

        try {
            $accessToken = $this->accessToken();
        } catch (RuntimeException $exception) {
            return ['sent' => false, 'reference' => null, 'error' => $exception->getMessage()];
        }

        $stringData = $this->stringData($data);
        $references = [];
        $failures = [];
        $deadTokens = [];
        $renewed = false;
        $authError = null;

        foreach ($devices as $device) {
            $message = $this->message($device, $title, $body, $stringData);
            $response = $this->post($accessToken, $message);

            if ($response?->status() === 401 && ! $renewed) {
                $renewed = true;
                try {
                    $accessToken = $this->accessToken(renew: true);
                } catch (RuntimeException $exception) {
                    $authError = $exception->getMessage();
                    break;
                }
                $response = $this->post($accessToken, $message);
            }

            if ($response?->successful()) {
                $references[] = (string) $response->json('name');

                continue;
            }

            $failures[] = $response === null ? 'UNREACHABLE' : $this->errorCode($response);
            if ($response !== null && $this->isDeadToken($response)) {
                $deadTokens[] = $device['token'];
            }
        }

        $this->revoke($deadTokens);

        return [
            'sent' => $references !== [],
            'reference' => $references === [] ? null : mb_substr($references[0], 0, 200),
            'error' => $authError ?? ($failures === [] ? null : $this->summary(count($devices), $failures, count($deadTokens))),
        ];
    }

    /**
     * A cached access token, or a new one from the JWT-bearer grant.
     *
     * @throws RuntimeException with a message safe to store as the delivery error
     */
    private function accessToken(bool $renew = false): string
    {
        $cacheKey = 'notifications:fcm:access-token:'.hash('sha256', $this->credentials->clientEmail.'|'.$this->credentials->privateKeyId);
        $cached = $renew ? null : $this->cache->get($cacheKey);
        if (is_string($cached)) {
            try {
                return $this->encrypter->decryptString($cached);
            } catch (DecryptException) {
                $this->cache->forget($cacheKey);
            }
        }

        try {
            $response = $this->client()->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->signedAssertion(),
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('fcm_auth_failed: UNREACHABLE');
        }

        $accessToken = $response->json('access_token');
        if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
            $reason = $response->json('error');
            $reason = is_string($reason) && preg_match('/^[a-z_]{1,40}$/', $reason) === 1 ? ' '.$reason : '';

            throw new RuntimeException('fcm_auth_failed: HTTP '.$response->status().$reason);
        }

        $lifetime = (int) $response->json('expires_in', 3600) - self::TOKEN_REFRESH_MARGIN;
        if ($lifetime > 0) {
            $this->cache->put($cacheKey, $this->encrypter->encryptString($accessToken), $lifetime);
        }

        return $accessToken;
    }

    /** The service account's RS256-signed JWT asking for the FCM scope. */
    private function signedAssertion(): string
    {
        $issuedAt = now()->getTimestamp();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'] + ($this->credentials->privateKeyId === null ? [] : ['kid' => $this->credentials->privateKeyId]);
        $claims = [
            'iss' => $this->credentials->clientEmail,
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $issuedAt,
            'exp' => $issuedAt + 3600,
        ];

        $signingInput = $this->base64Url((string) json_encode($header)).'.'.$this->base64Url((string) json_encode($claims));
        if (! openssl_sign($signingInput, $signature, $this->credentials->privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('fcm_auth_failed: SIGNING');
        }

        return $signingInput.'.'.$this->base64Url($signature);
    }

    /**
     * @param  array{platform: string, token: string}  $device
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function message(array $device, string $title, string $body, array $data): array
    {
        $message = ['token' => $device['token'], 'notification' => ['title' => $title, 'body' => $body]];
        if ($data !== []) {
            $message['data'] = $data;
        }

        /*
         * FR-NTF-02 AC-1: a notification with inline answers names its type as
         * the APNs category, so iOS shows the buttons the app registered for
         * it. Android reads `type` and `actions` from the data.
         */
        $aps = ['sound' => 'default'];
        if (($data['actions'] ?? '') !== '' && ($data['type'] ?? '') !== '') {
            $aps['category'] = $data['type'];
        }

        return $message + match ($device['platform']) {
            'android' => ['android' => ['priority' => 'HIGH', 'notification' => ['sound' => 'default']]],
            'ios' => ['apns' => [
                'headers' => ['apns-priority' => '10', 'apns-push-type' => 'alert'],
                'payload' => ['aps' => $aps],
            ]],
            'web' => ['webpush' => ['headers' => ['Urgency' => 'high']]],
            default => [],
        };
    }

    /**
     * FCM data values must be strings.
     *
     * @param  array<string, scalar|null>  $data
     * @return array<string, string>
     */
    private function stringData(array $data): array
    {
        $strings = [];
        foreach ($data as $key => $value) {
            if ($value !== null) {
                $strings[(string) $key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            }
        }

        return $strings;
    }

    /** @param array<string, mixed> $message */
    private function post(string $accessToken, array $message): ?Response
    {
        try {
            return $this->client()->withToken($accessToken)->asJson()
                ->post(sprintf(self::SEND_URL, rawurlencode($this->credentials->projectId)), ['message' => $message]);
        } catch (ConnectionException) {
            return null;
        }
    }

    private function client(): PendingRequest
    {
        return $this->http->acceptJson()
            ->timeout(max(1, (int) config('notifications.push.fcm.timeout', 10)))
            ->connectTimeout(max(1, (int) config('notifications.push.fcm.connect_timeout', 5)));
    }

    /** The FCM error code (UNREGISTERED, INVALID_ARGUMENT, ...), else the RPC status, else the HTTP status. */
    private function errorCode(Response $response): string
    {
        foreach ((array) $response->json('error.details', []) as $detail) {
            if (is_array($detail) && is_string($detail['errorCode'] ?? null) && str_ends_with((string) ($detail['@type'] ?? ''), 'FcmError')) {
                return $this->safeCode($detail['errorCode']) ?? 'HTTP '.$response->status();
            }
        }

        $status = $response->json('error.status');

        return (is_string($status) ? $this->safeCode($status) : null) ?? 'HTTP '.$response->status();
    }

    /** UNREGISTERED, or INVALID_ARGUMENT aimed at the registration token rather than the payload. */
    private function isDeadToken(Response $response): bool
    {
        $code = $this->errorCode($response);
        if ($code === 'UNREGISTERED') {
            return true;
        }
        if ($code !== 'INVALID_ARGUMENT') {
            return false;
        }

        foreach ((array) $response->json('error.details', []) as $detail) {
            foreach (is_array($detail) ? (array) ($detail['fieldViolations'] ?? []) : [] as $violation) {
                if (is_array($violation) && ($violation['field'] ?? null) === 'message.token') {
                    return true;
                }
            }
        }

        return str_contains(strtolower((string) $response->json('error.message', '')), 'registration token');
    }

    /** @param list<string> $tokens */
    private function revoke(array $tokens): void
    {
        if ($tokens === []) {
            return;
        }

        DeviceToken::query()
            ->whereIn('token_hash', array_map(fn (string $token): string => hash('sha256', $token), $tokens))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * For example "fcm 2/3 failed: UNREGISTERED, UNAVAILABLE x2; 1 dead token revoked".
     *
     * @param  list<string>  $failures
     */
    private function summary(int $devices, array $failures, int $deadTokens): string
    {
        $codes = [];
        foreach (array_count_values($failures) as $code => $count) {
            $codes[] = $count > 1 ? $code.' x'.$count : (string) $code;
        }

        $summary = 'fcm '.count($failures).'/'.$devices.' failed: '.implode(', ', $codes);

        return $deadTokens === 0 ? $summary : $summary.'; '.$deadTokens.' dead token'.($deadTokens === 1 ? '' : 's').' revoked';
    }

    private function safeCode(string $code): ?string
    {
        return preg_match('/^[A-Z_]{1,40}$/', $code) === 1 ? $code : null;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
