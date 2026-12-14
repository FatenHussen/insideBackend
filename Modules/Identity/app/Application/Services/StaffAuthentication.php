<?php

namespace Modules\Identity\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Application\DTOs\StaffAuthenticationResult;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use OTPHP\InternalClock;
use OTPHP\TOTP;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class StaffAuthentication
{
    public const PENDING_TTL = 300;

    public function __construct(private AuthenticationSettings $settings, private AuditRecorder $audit) {}

    /** @return array{mfa_required: bool, enrollment_required: bool, expires_in: int} */
    public function login(Request $request, string $username, string $password): array
    {
        $username = strtolower($username);
        $configuration = $this->settings->all();
        $limit = (int) $configuration['staff_login_attempt_limit'];
        $duration = (int) $configuration['staff_login_lockout_seconds'];
        $keys = [hash('sha256', 'staff-account:'.$username), hash('sha256', 'staff-ip:'.$request->ip())];
        sort($keys);

        $passwordAttempt = function () use ($keys, $username, $password, $limit, $duration): StaffAuthenticationResult {
            foreach ($keys as $key) {
                DB::table('staff_auth_throttles')->insertOrIgnore(['key' => $key, 'failures' => 0]);
            }
            $throttles = DB::table('staff_auth_throttles')->whereIn('key', $keys)->orderBy('key')->lockForUpdate()->get();
            foreach ($throttles as $throttle) {
                if ($throttle->locked_until && Carbon::parse($throttle->locked_until)->isFuture()) {
                    return StaffAuthenticationResult::locked(max(1, Carbon::parse($throttle->locked_until)->timestamp - now()->timestamp));
                }
            }

            // The identifier is a username or an email address; both are unique.
            $staff = StaffUser::query()
                ->when(str_contains($username, '@'), fn ($query) => $query->whereRaw('lower(email) = ?', [$username]), fn ($query) => $query->where('username', $username))
                ->lockForUpdate()->first();
            $passwordHash = $staff->password ?? Hash::make(bin2hex(random_bytes(32)));
            $valid = Hash::check($password, $passwordHash) && $staff?->status === 'active';
            if (! $valid) {
                foreach ($throttles as $throttle) {
                    $expired = $throttle->last_attempt_at && Carbon::parse($throttle->last_attempt_at)->addSeconds($duration)->isPast();
                    $failures = ($expired ? 0 : (int) $throttle->failures) + 1;
                    DB::table('staff_auth_throttles')->where('key', $throttle->key)->update([
                        'failures' => $failures,
                        'last_attempt_at' => now(),
                        'locked_until' => $failures >= $limit ? now()->addSeconds($duration) : null,
                    ]);
                }

                return StaffAuthenticationResult::failed($staff);
            }

            DB::table('staff_auth_throttles')->whereIn('key', $keys)->update(['failures' => 0, 'locked_until' => null, 'last_attempt_at' => now()]);

            return StaffAuthenticationResult::verified($staff);
        };
        $result = DB::transaction($passwordAttempt, 3);

        if ($result->retryAfter !== null) {
            $this->audit->record('staff.login_rate_limited');
            throw new HttpException(429, headers: ['Retry-After' => (string) $result->retryAfter]);
        }
        if ($result->invalid) {
            $staff = $result->identity;
            $this->audit->record('staff.login_failed', targetType: 'staff_user', targetId: $staff?->id);
            throw ValidationException::withMessages(['credentials' => ['The supplied credentials are invalid.']]);
        }

        $staff = $result->staff();
        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('staff.pending', [
            'id' => $staff->id,
            'auth_version' => $staff->auth_version,
            'password_verified_at' => now()->timestamp,
            'expires_at' => now()->timestamp + self::PENDING_TTL,
        ]);

        return ['mfa_required' => true, 'enrollment_required' => $staff->mfa_confirmed_at === null, 'expires_in' => self::PENDING_TTL];
    }

    /** @return array{secret: string, provisioning_uri: string} */
    public function enroll(Request $request): array
    {
        return DB::transaction(function () use ($request): array {
            $staff = $this->pendingStaff($request, true);
            if ($staff->mfa_confirmed_at !== null) {
                throw new HttpException(403);
            }
            $totp = TOTP::generate(new InternalClock, 32);
            $totp->setLabel($staff->username);
            $totp->setIssuer('INSIDE');
            $staff->forceFill(['mfa_secret' => $totp->getSecret(), 'last_totp_step' => null, 'recovery_codes' => null])->save();
            $this->audit->record('staff.mfa_enrollment_started', $staff, 'staff_user', $staff->id);

            return ['secret' => $totp->getSecret(), 'provisioning_uri' => $totp->getProvisioningUri()];
        }, 3);
    }

    /** @return array{staff: StaffUser, recovery_codes: array<int, string>} */
    public function verify(Request $request, ?string $code, ?string $recoveryCode, bool $confirmEnrollment = false): array
    {
        $mfaAttempt = function () use ($request, $code, $recoveryCode, $confirmEnrollment): StaffAuthenticationResult {
            $staff = $this->pendingStaff($request, true);
            if (! $staff->mfa_secret || ($confirmEnrollment ? $staff->mfa_confirmed_at !== null : $staff->mfa_confirmed_at === null)) {
                throw new HttpException(403);
            }
            if ($staff->mfa_locked_until?->isFuture()) {
                return StaffAuthenticationResult::locked(max(1, $staff->mfa_locked_until->timestamp - now()->timestamp));
            }

            $step = $code !== null ? $this->matchingStep($staff, $code) : null;
            $recoveryUsed = false;
            if (! $confirmEnrollment && $recoveryCode !== null) {
                $storedCodes = $staff->recovery_codes ?? [];
                foreach ($storedCodes as $index => $storedCode) {
                    if (hash_equals($storedCode, $this->recoveryHash($recoveryCode))) {
                        unset($storedCodes[$index]);
                        $staff->recovery_codes = array_values($storedCodes);
                        $recoveryUsed = true;
                        break;
                    }
                }
            }

            if ($step === null && ! $recoveryUsed) {
                $duration = (int) $this->settings->all()['staff_login_lockout_seconds'];
                $limit = (int) $this->settings->all()['staff_login_attempt_limit'];
                $failures = ($staff->mfa_locked_until?->isPast() ? 0 : $staff->mfa_failed_attempts) + 1;
                $staff->forceFill(['mfa_failed_attempts' => $failures, 'mfa_locked_until' => $failures >= $limit ? now()->addSeconds($duration) : null])->save();
                $this->audit->record('staff.mfa_verification_failed', $staff, 'staff_user', $staff->id);

                return StaffAuthenticationResult::failed();
            }

            $recoveryCodes = [];
            if ($confirmEnrollment) {
                for ($i = 0; $i < 10; $i++) {
                    $recoveryCodes[] = bin2hex(random_bytes(16));
                }
                $staff->recovery_codes = array_map($this->recoveryHash(...), $recoveryCodes);
                $staff->mfa_confirmed_at = now()->toImmutable();
            }
            if ($step !== null) {
                $staff->last_totp_step = $step;
            }
            $staff->forceFill(['mfa_failed_attempts' => 0, 'mfa_locked_until' => null, 'last_login_at' => now()])->save();
            $this->audit->record('staff.mfa_verification_succeeded', $staff, 'staff_user', $staff->id, ['recovery_used' => $recoveryUsed, 'enrollment' => $confirmEnrollment]);

            return StaffAuthenticationResult::verified($staff, $recoveryCodes);
        };
        $result = DB::transaction($mfaAttempt, 3);

        if ($result->retryAfter !== null) {
            throw new HttpException(429, headers: ['Retry-After' => (string) $result->retryAfter]);
        }
        if ($result->invalid) {
            throw ValidationException::withMessages(['code' => ['The verification code is invalid or has already been used.']]);
        }

        $staff = $result->staff();
        Auth::guard('staff')->login($staff);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
        $request->session()->forget('staff.pending');
        $request->session()->put([
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ]);
        $this->audit->record('staff.login_succeeded', $staff, 'staff_user', $staff->id);

        return ['staff' => $staff, 'recovery_codes' => $result->recoveryCodes];
    }

    public function logout(Request $request): void
    {
        $staff = Auth::guard('staff')->user();
        $this->audit->record('staff.logout', $staff, 'staff_user', $staff?->getAuthIdentifier());
        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function changePassword(Request $request, string $currentPassword, string $newPassword): void
    {
        $staffId = Auth::guard('staff')->id();
        DB::transaction(function () use ($staffId, $currentPassword, $newPassword): void {
            $staff = StaffUser::whereKey($staffId)->lockForUpdate()->firstOrFail();
            if (! Hash::check($currentPassword, $staff->password)) {
                throw ValidationException::withMessages(['current_password' => ['The current password is incorrect.']]);
            }
            if (Hash::check($newPassword, $staff->password)) {
                throw ValidationException::withMessages(['password' => ['The new password must differ from the current password.']]);
            }
            $staff->forceFill(['password' => $newPassword, 'password_changed_at' => now(), 'auth_version' => $staff->auth_version + 1])->save();
            DB::table('staff_sessions')->where('user_id', $staff->id)->delete();
            $this->audit->record('staff.password_changed', $staff, 'staff_user', $staff->id);
            $this->audit->record('staff.sessions_revoked', $staff, 'staff_user', $staff->id, ['reason' => 'password_changed']);
        }, 3);
        $this->logout($request);
    }

    private function pendingStaff(Request $request, bool $lock = false): StaffUser
    {
        $pending = $request->session()->get('staff.pending');
        if (! is_array($pending) || ! isset($pending['id'], $pending['auth_version'], $pending['password_verified_at'], $pending['expires_at'])
            || ! is_int($pending['expires_at']) || ! is_int($pending['password_verified_at'])
            || $pending['expires_at'] <= now()->timestamp || $pending['password_verified_at'] > now()->timestamp) {
            $request->session()->forget('staff.pending');
            throw new AuthenticationException(guards: ['staff']);
        }
        $query = StaffUser::whereKey($pending['id']);
        if ($lock) {
            $query->lockForUpdate();
        }
        $staff = $query->first();
        if (! $staff || $staff->status !== 'active' || $staff->auth_version !== $pending['auth_version']) {
            $request->session()->forget('staff.pending');
            throw new AuthenticationException(guards: ['staff']);
        }

        return $staff;
    }

    private function matchingStep(StaffUser $staff, string $code): ?int
    {
        $totp = TOTP::createFromSecret($staff->mfa_secret, new InternalClock);
        $currentStep = intdiv(now()->timestamp, 30);
        for ($step = $currentStep + 1; $step >= $currentStep - 1; $step--) {
            if (($staff->last_totp_step === null || $step > $staff->last_totp_step) && hash_equals($totp->at($step * 30), $code)) {
                return $step;
            }
        }

        return null;
    }

    private function recoveryHash(string $code): string
    {
        return hash_hmac('sha256', strtolower($code), 'inside:staff-recovery:'.config('app.key'));
    }
}
