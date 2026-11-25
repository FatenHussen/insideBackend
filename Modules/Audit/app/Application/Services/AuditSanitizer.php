<?php

namespace Modules\Audit\Application\Services;

final class AuditSanitizer
{
    private const SENSITIVE_KEYS = [
        'password', 'passwordhash', 'passwordconfirmation', 'hashedpassword',
        'otp', 'otpcode', 'otphash', 'code', 'codehash', 'mfa', 'mfacode',
        'mfasecret', 'totp', 'totpcode', 'totpsecret', 'secret', 'clientsecret',
        'recoverycode', 'recoverycodes', 'recoveryhash', 'recoverycodeshash',
        'token', 'tokens', 'accesstoken', 'refreshtoken', 'plaintexttoken',
        'remembertoken', 'authorization', 'proxyauthorization', 'cookie', 'cookies',
        'session', 'sessionid', 'sessioncookie', 'csrftoken', 'xsrftoken',
        'apikey', 'smscredentials', 'credentials',
    ];

    /** @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    public function sanitize(array $values, int $depth = 0): array
    {
        if ($depth >= 12) {
            return ['redacted' => '[MAX_DEPTH]'];
        }

        $safe = [];

        foreach ($values as $key => $value) {
            $normalized = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $key) ?? '');

            if (in_array($normalized, self::SENSITIVE_KEYS, true)
                || str_contains($normalized, 'password')
                || str_contains($normalized, 'secret')
                || str_contains($normalized, 'recoverycode')) {
                continue;
            }

            if (is_array($value)) {
                $safe[$key] = $this->sanitize($value, $depth + 1);
            } elseif (is_string($value)) {
                $value = preg_replace('/\bBearer\s+[^\s,;]+/i', 'Bearer [REDACTED]', $value) ?? '[REDACTED]';
                $value = preg_replace('/([?&](?:token|access_token|api_key|password|code|secret)=)[^&#\s]*/i', '$1[REDACTED]', $value) ?? '[REDACTED]';
                $safe[$key] = mb_substr($value, 0, 2048);
            } elseif ($value === null || is_bool($value) || is_int($value) || (is_float($value) && is_finite($value))) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }
}
