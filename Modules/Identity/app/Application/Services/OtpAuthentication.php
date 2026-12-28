<?php

namespace Modules\Identity\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Domain\Exceptions\CustomerAuthException;
use Modules\Identity\Infrastructure\Persistence\Models\OtpChallenge;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class OtpAuthentication
{
    public function __construct(private AuthenticationSettings $settings, private SmsProviderInterface $sms, private AuditRecorder $audit, private PhoneNormalizer $normalizer, private DemoAccounts $demoAccounts) {}

    public function digest(string $value): string
    {
        $key = config('identity.otp_secret') ?: config('app.key');
        if (! is_string($key) || strlen($key) < 32) {
            throw new HttpException(503);
        }

        return hash_hmac('sha256', 'inside.identity.'.$value, $key);
    }

    /**
     * Issues a login or confirmation code. A demo phone ({@see DemoAccounts})
     * gets the fixed demo code without an SMS; every limit still applies.
     * A phone locked by wrong codes gets OTP_LOCKED; a cooldown or quota gets
     * RATE_LIMITED, both with Retry-After.
     *
     * @return array{challenge_id: string, expires_in: int, resend_after: int, attempt_limit: int, attempts_remaining: int}
     *
     * @throws CustomerAuthException
     */
    public function request(string $input, string $device, string $ip, string $purpose = 'login', ?User $owner = null): array
    {
        $phone = $this->normalizer->normalize($input);
        $phoneHash = $this->digest('phone:'.$phone);
        $deviceHash = $this->digest('device:'.$device);
        $ipHash = $this->digest('ip:'.$ip);
        $settings = $this->settings->all();
        $demoCode = $this->demoAccounts->fixedCodeFor($phone);
        $fixedCode = $demoCode ?? $this->temporaryFixedCode();
        $code = $fixedCode ?? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challengeId = (string) Str::uuid();
        $result = $this->transaction(function () use ($phone, $phoneHash, $deviceHash, $ipHash, $purpose, $owner, $settings, $code, $challengeId): array {
            $keys = [$phoneHash, $deviceHash, $ipHash];
            sort($keys);
            foreach ($keys as $key) {
                DB::table('authentication_rate_locks')->insertOrIgnore(['key' => $key]);
                DB::table('authentication_rate_locks')->where('key', $key)->lockForUpdate()->first();
            }
            DB::table('otp_phone_states')->insertOrIgnore(['phone_hash' => $phoneHash, 'created_at' => now(), 'updated_at' => now()]);
            $state = DB::table('otp_phone_states')->where('phone_hash', $phoneHash)->lockForUpdate()->first();
            if ($state->locked_until && CarbonImmutable::parse($state->locked_until)->isFuture()) {
                return ['locked' => max(1, CarbonImmutable::parse($state->locked_until)->timestamp - now()->timestamp)];
            }
            $failed = (int) $state->failed_attempts;
            if ($state->locked_until) {
                DB::table('otp_phone_states')->where('phone_hash', $phoneHash)->update(['failed_attempts' => 0, 'locked_until' => null]);
                $failed = 0;
            }
            if ($state->last_sent_at) {
                $next = CarbonImmutable::parse($state->last_sent_at)->addSeconds($settings['otp_resend_cooldown_seconds']);
                if ($next->isFuture()) {
                    return ['retry' => max(1, $next->timestamp - now()->timestamp), 'scope' => 'resend_cooldown', 'limit' => null, 'window' => (int) $settings['otp_resend_cooldown_seconds']];
                }
            }
            foreach ([
                ['phone_hourly', 'phone_hash', $phoneHash, 3600, $settings['otp_hourly_limit']],
                ['phone_daily', 'phone_hash', $phoneHash, 86400, $settings['otp_daily_limit']],
                ['device_hourly', 'device_hash', $deviceHash, 3600, $settings['otp_device_hourly_limit']],
                ['ip_hourly', 'ip_hash', $ipHash, 3600, $settings['otp_ip_hourly_limit']],
            ] as [$scope, $column, $value, $seconds, $limit]) {
                $events = DB::table('otp_request_events')->where($column, $value)->where('created_at', '>', now()->subSeconds($seconds));
                if ((clone $events)->count() >= $limit) {
                    $first = (clone $events)->min('created_at');

                    return ['retry' => max(1, CarbonImmutable::parse($first)->addSeconds($seconds)->timestamp - now()->timestamp), 'scope' => $scope, 'limit' => (int) $limit, 'window' => $seconds];
                }
            }
            OtpChallenge::query()->where('phone_hash', $phoneHash)->where('purpose', $purpose)->whereNull('consumed_at')->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
            (new OtpChallenge)->forceFill([
                'id' => $challengeId, 'phone_hash' => $phoneHash, 'phone' => $phone,
                'code_hash' => $this->digest('code:'.$challengeId.':'.$code), 'device_hash' => $deviceHash,
                'purpose' => $purpose, 'user_id' => $owner?->id, 'expires_at' => now()->addSeconds($settings['otp_expiration_seconds']),
                'delivery_status' => 'pending',
            ])->save();
            DB::table('otp_request_events')->insert(['id' => (string) Str::uuid(), 'phone_hash' => $phoneHash, 'device_hash' => $deviceHash, 'ip_hash' => $ipHash, 'created_at' => now()]);
            DB::table('otp_phone_states')->where('phone_hash', $phoneHash)->update(['last_sent_at' => now(), 'updated_at' => now()]);

            return ['failed' => $failed];
        });
        if (isset($result['locked'])) {
            $this->audit->record('otp.rate_limit_exceeded', $owner, metadata: ['retry_after' => $result['locked']]);
            throw CustomerAuthException::otpLocked($result['locked'], $settings['otp_attempt_limit']);
        }
        if (isset($result['retry'])) {
            $this->audit->record('otp.rate_limit_exceeded', $owner, metadata: ['retry_after' => $result['retry'], 'scope' => $result['scope']]);
            throw CustomerAuthException::otpRequestLimit($result['scope'], $result['limit'], $result['window'], $result['retry']);
        }
        $challenge = [
            'challenge_id' => $challengeId,
            'expires_in' => $settings['otp_expiration_seconds'],
            'resend_after' => $settings['otp_resend_cooldown_seconds'],
            'attempt_limit' => $settings['otp_attempt_limit'],
            'attempts_remaining' => max(0, $settings['otp_attempt_limit'] - (int) ($result['failed'] ?? 0)),
        ];
        if ($fixedCode !== null) {
            OtpChallenge::whereKey($challengeId)->update(['delivery_status' => 'sent']);
            $this->audit->record($demoCode !== null ? 'otp.demo_code_issued' : 'otp.fixed_code_issued', $owner, metadata: ['purpose' => $purpose]);

            return $challenge;
        }
        try {
            $this->sms->sendVerificationCode($phone, $code);
            OtpChallenge::whereKey($challengeId)->update(['delivery_status' => 'sent']);
        } catch (Throwable) {
            OtpChallenge::whereKey($challengeId)->update(['delivery_status' => 'failed', 'invalidated_at' => now()]);
            $this->audit->record('otp.delivery_unavailable', $owner);
            throw new HttpException(503);
        }

        return $challenge;
    }

    /** Local/dev bootstrap code. Production always returns null. */
    private function temporaryFixedCode(): ?string
    {
        if (app()->isProduction()) {
            return null;
        }
        $code = config('identity.fixed_otp_code');

        return is_string($code) && preg_match('/^\d{6}$/', $code) === 1 ? $code : null;
    }

    /**
     * A wrong code on a valid challenge is OTP_CODE_INCORRECT with the tries
     * left; the try that reaches the limit, and any try while locked, is
     * OTP_LOCKED. An unknown, expired, replaced or foreign challenge stays a
     * VALIDATION_ERROR on `code`.
     *
     * @param  Closure(OtpChallenge): array<string, mixed>  $onVerified
     * @return array<string, mixed>
     *
     * @throws CustomerAuthException
     */
    public function verify(string $challengeId, string $code, string $device, string $purpose, ?User $owner, Closure $onVerified): array
    {
        $settings = $this->settings->all();
        $result = $this->transaction(function () use ($challengeId, $code, $device, $purpose, $owner, $onVerified, $settings): array {
            $lookup = OtpChallenge::find($challengeId);
            if (! $lookup) {
                return ['invalid' => true];
            }
            $state = DB::table('otp_phone_states')->where('phone_hash', $lookup->phone_hash)->lockForUpdate()->first();
            $challenge = OtpChallenge::whereKey($challengeId)->lockForUpdate()->firstOrFail();
            if ($state->locked_until && CarbonImmutable::parse($state->locked_until)->isFuture()) {
                return ['locked' => max(1, CarbonImmutable::parse($state->locked_until)->timestamp - now()->timestamp)];
            }
            if ($challenge->purpose !== $purpose || $challenge->user_id !== $owner?->id
                || ! hash_equals($challenge->device_hash, $this->digest('device:'.$device))
                || $challenge->delivery_status !== 'sent' || $challenge->consumed_at || $challenge->invalidated_at || ! $challenge->expires_at->isFuture()) {
                return ['invalid' => true];
            }
            if (! hash_equals($challenge->code_hash, $this->digest('code:'.$challengeId.':'.$code))) {
                $attempts = ($state->locked_until ? 0 : $state->failed_attempts) + 1;
                $locked = $attempts >= $settings['otp_attempt_limit'];
                DB::table('otp_phone_states')->where('phone_hash', $challenge->phone_hash)->update([
                    'failed_attempts' => $attempts,
                    'locked_until' => $locked ? now()->addSeconds($settings['otp_lockout_seconds']) : null,
                    'updated_at' => now(),
                ]);

                return $locked ? ['locked' => $settings['otp_lockout_seconds']] : ['incorrect' => $settings['otp_attempt_limit'] - $attempts];
            }
            $payload = $onVerified($challenge);
            $challenge->forceFill(['consumed_at' => now()])->save();
            DB::table('otp_phone_states')->where('phone_hash', $challenge->phone_hash)->update(['failed_attempts' => 0, 'locked_until' => null, 'updated_at' => now()]);

            return ['payload' => $payload];
        });
        // Thrown after the transaction so the failed-attempt count is kept.
        if (isset($result['locked'])) {
            $this->audit->record('otp.verification_locked', $owner);
            throw CustomerAuthException::otpLocked($result['locked'], $settings['otp_attempt_limit']);
        }
        if (isset($result['incorrect'])) {
            throw CustomerAuthException::otpCodeIncorrect($result['incorrect'], $settings['otp_attempt_limit']);
        }
        if (isset($result['invalid'])) {
            throw ValidationException::withMessages(['code' => 'The verification challenge is invalid or expired.']);
        }

        return $result['payload'];
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    private function transaction(Closure $callback): array
    {
        return DB::connection()->transaction($callback, 3);
    }
}
