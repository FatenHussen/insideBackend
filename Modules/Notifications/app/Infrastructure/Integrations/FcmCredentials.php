<?php

namespace Modules\Notifications\Infrastructure\Integrations;

use SensitiveParameter;

/**
 * The Google service account FCM HTTP v1 authenticates with, read from
 * `notifications.push.fcm.credentials`: either the base64 of the service
 * account JSON, or a path to that JSON file (absolute or relative to the
 * project root).
 *
 * Anything that does not yield a client email and a usable RSA private key
 * gives null, so the caller keeps the unavailable push gateway bound. The key
 * is never part of a dump or a stack trace.
 */
final readonly class FcmCredentials
{
    public function __construct(
        public string $projectId,
        public string $clientEmail,
        #[SensitiveParameter] public string $privateKey,
        public ?string $privateKeyId,
    ) {}

    public static function fromConfiguration(#[SensitiveParameter] string $credentials, string $projectId): ?self
    {
        $credentials = trim($credentials);
        $projectId = trim($projectId);
        if ($credentials === '' || $projectId === '') {
            return null;
        }

        $account = self::decodeBase64($credentials) ?? self::readFile($credentials);
        $clientEmail = $account['client_email'] ?? null;
        $privateKey = $account['private_key'] ?? null;
        if (! is_string($clientEmail) || $clientEmail === '' || ! is_string($privateKey) || openssl_pkey_get_private($privateKey) === false) {
            return null;
        }

        $privateKeyId = $account['private_key_id'] ?? null;

        return new self($projectId, $clientEmail, $privateKey, is_string($privateKeyId) && $privateKeyId !== '' ? $privateKeyId : null);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['projectId' => $this->projectId, 'clientEmail' => $this->clientEmail, 'privateKeyId' => $this->privateKeyId];
    }

    /** @return array<mixed>|null */
    private static function decodeBase64(#[SensitiveParameter] string $credentials): ?array
    {
        $json = base64_decode((string) preg_replace('/\s+/', '', $credentials), true);
        $account = $json === false ? null : json_decode($json, true);

        return is_array($account) ? $account : null;
    }

    /** @return array<mixed>|null */
    private static function readFile(string $path): ?array
    {
        if (strlen($path) >= PHP_MAXPATHLEN) {
            return null;
        }

        foreach ([$path, base_path($path)] as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $account = json_decode((string) file_get_contents($candidate), true);

                return is_array($account) ? $account : null;
            }
        }

        return null;
    }
}
