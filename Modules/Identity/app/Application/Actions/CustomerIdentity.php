<?php

namespace Modules\Identity\Application\Actions;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Exceptions\CustomerAuthException;
use Modules\Identity\Infrastructure\Persistence\Models\OtpChallenge;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CustomerIdentity
{
    public function __construct(private AuditRecorder $audit) {}

    /** @return array<string, string> */
    public function legalDocuments(): array
    {
        $values = [];
        foreach (['privacy_policy_version', 'privacy_policy_url', 'terms_version', 'terms_url'] as $key) {
            $value = config('identity.'.$key);
            if (! is_string($value) || $value === '') {
                throw new HttpException(503);
            }
            if (str_ends_with($key, '_url') && (! filter_var($value, FILTER_VALIDATE_URL) || ! in_array(parse_url($value, PHP_URL_SCHEME), ['https', 'http'], true))) {
                throw new HttpException(503);
            }
            if (app()->isProduction() && str_ends_with($key, '_url') && parse_url($value, PHP_URL_SCHEME) !== 'https') {
                throw new HttpException(503);
            }
            $values[$key] = $value;
        }

        return $values;
    }

    /**
     * Register is only for a new phone; login is only for a phone that already
     * has an account. A suspended or deleting account is refused here, before
     * an SMS is sent. `$intent` null is the legacy unified OTP path.
     */
    public function assertPhoneIntent(string $phone, ?string $intent): void
    {
        $user = User::query()->where('phone', $phone)->first();
        if ($user instanceof User && $user->status !== 'active') {
            throw $user->status === 'deletion_pending'
                ? CustomerAuthException::accountDeletionPending()
                : CustomerAuthException::accountSuspended($user->suspension_user_message, $user->suspended_at);
        }
        if ($intent === 'register' && $user instanceof User) {
            throw CustomerAuthException::phoneAlreadyRegistered();
        }
        if ($intent === 'login' && $user === null) {
            throw CustomerAuthException::phoneNotRegistered();
        }
    }

    /** @throws CustomerAuthException */
    public function assertAccountCanAuthenticate(User $user): void
    {
        if ($user->status === 'deletion_pending') {
            throw CustomerAuthException::accountDeletionPending();
        }
        if ($user->status !== 'active') {
            throw CustomerAuthException::accountSuspended($user->suspension_user_message, $user->suspended_at);
        }
    }

    /** @param array<string, mixed> $input
     * @return array{user: User, token: string, expires_at: string|null, is_new_user: bool}
     */
    public function login(OtpChallenge $challenge, array $input): array
    {
        return $this->authenticate($challenge, $input, 'unified');
    }

    /**
     * Creates the account for a verified register challenge. Never signs in an existing phone.
     *
     * @param  array<string, mixed>  $input
     * @return array{user: User, token: string, expires_at: string|null, is_new_user: bool}
     */
    public function register(OtpChallenge $challenge, array $input): array
    {
        return $this->authenticate($challenge, $input, 'register');
    }

    /**
     * Signs in an existing account. Never creates a user for a new phone.
     *
     * @param  array<string, mixed>  $input
     * @return array{user: User, token: string, expires_at: string|null, is_new_user: bool}
     */
    public function loginExisting(OtpChallenge $challenge, array $input): array
    {
        return $this->authenticate($challenge, $input, 'login');
    }

    /** @param array<string, mixed> $input
     * @return array{user: User, token: string, expires_at: string|null, is_new_user: bool}
     */
    private function authenticate(OtpChallenge $challenge, array $input, string $intent): array
    {
        $user = User::query()->where('phone', $challenge->phone)->lockForUpdate()->first();
        if ($intent === 'register' && $user !== null) {
            throw CustomerAuthException::phoneAlreadyRegistered();
        }
        if ($intent === 'login' && $user === null) {
            throw CustomerAuthException::phoneNotRegistered();
        }
        $isNew = $user === null;
        if ($isNew) {
            $legal = $this->legalDocuments();
            foreach (['privacy_policy_version' => 'accepted_privacy_version', 'terms_version' => 'accepted_terms_version'] as $key => $field) {
                if (($input[$field] ?? null) !== $legal[$key]) {
                    throw ValidationException::withMessages([$field => 'Acceptance of the current published document version is required.']);
                }
            }
            /** The name may follow on the profile screen after the phone is verified. */
            $user = (new User)->forceFill([
                'phone' => $challenge->phone, 'display_name' => $input['display_name'] ?? null,
                'preferred_language' => 'ar', 'status' => 'active', 'phone_verified_at' => now(),
                'requested_account_types' => ['individual'], 'marketing_opt_in' => false,
            ]);
            $user->save();
            foreach (['privacy' => $legal['privacy_policy_version'], 'terms' => $legal['terms_version']] as $type => $version) {
                DB::table('consent_records')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'document_type' => $type, 'document_version' => $version, 'accepted_at' => now()]);
            }
            $this->audit->record('customer.account_created', $user, 'customer', $user->id);
        }
        $this->assertAccountCanAuthenticate($user);
        $device = DB::table('user_devices')->where('user_id', $user->id)->where('device_identifier', $input['device_id'])->lockForUpdate()->first();
        $storedDeviceId = $device === null ? (string) Str::uuid() : (string) $device->id;
        $deviceCreatedAt = $device === null ? now() : $device->created_at;
        if ($device?->token_id) {
            $user->tokens()->whereKey($device->token_id)->delete();
        }
        $token = $user->createToken('mobile-device', ['customer'], now()->addDays((int) config('sanctum.customer_token_ttl_days')));
        DB::table('user_devices')->updateOrInsert(['user_id' => $user->id, 'device_identifier' => $input['device_id']], [
            'id' => $storedDeviceId, 'token_id' => $token->accessToken->id,
            'last_seen_at' => now(), 'revoked_at' => null, 'created_at' => $deviceCreatedAt, 'updated_at' => now(),
        ]);
        $this->audit->record('customer.login_success', $user, 'customer', $user->id);

        $expiresAt = $token->accessToken->getAttribute('expires_at');

        return ['user' => $user, 'token' => $token->plainTextToken, 'expires_at' => $expiresAt instanceof CarbonInterface ? $expiresAt->toIso8601String() : null, 'is_new_user' => $isNew];
    }

    public function revokeDevice(User $user, string $deviceId): void
    {
        DB::transaction(function () use ($user, $deviceId): void {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedUser->status === 'active', 403);
            $device = DB::table('user_devices')->where('user_id', $lockedUser->id)->where('id', $deviceId)->lockForUpdate()->first();
            abort_unless($device !== null, 404);
            $lockedUser->tokens()->whereKey($device->token_id)->delete();
            DB::table('user_devices')->where('id', $deviceId)->update(['revoked_at' => now(), 'token_id' => null, 'updated_at' => now()]);
            $this->audit->record('customer.session_revoked', $lockedUser, 'customer_device', $deviceId);
        });
    }

    /** @return array<string, mixed> */
    public function requestDeletion(User $user): array
    {
        $id = (string) Str::uuid();
        $pending = ['property_requests.close', 'listings.archive', 'subscriptions.end_owned', 'organizations.close_owned', 'notifications.deregister', 'financial_records.anonymize', 'privacy_policy.retention'];
        $user->forceFill(['status' => 'deletion_pending'])->save();
        $user->tokens()->delete();
        DB::table('user_devices')->where('user_id', $user->id)->update(['revoked_at' => now(), 'token_id' => null, 'updated_at' => now()]);
        DB::table('account_deletion_requests')->insert(['id' => $id, 'user_id' => $user->id, 'status' => 'awaiting_integrations', 'pending_integrations' => json_encode($pending, JSON_THROW_ON_ERROR), 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('identity_outbox_events')->insert(['id' => (string) Str::uuid(), 'event_type' => 'customer.account_deletion_requested.v1', 'aggregate_id' => $user->id, 'payload' => json_encode(['user_id' => $user->id, 'deletion_request_id' => $id], JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
        $this->audit->record('customer.deletion_requested', $user, 'account_deletion_request', $id);

        return ['deletion_request_id' => $id, 'account_status' => 'deletion_pending', 'integration_status' => 'pending', 'pending_integrations' => $pending];
    }
}
