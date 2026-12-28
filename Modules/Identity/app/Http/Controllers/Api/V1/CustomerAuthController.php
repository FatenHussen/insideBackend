<?php

namespace Modules\Identity\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Application\Actions\CustomerIdentity;
use Modules\Identity\Application\Services\OtpAuthentication;
use Modules\Identity\Application\Services\PhoneNormalizer;
use Modules\Identity\Http\Requests\CustomerDeletionRequest;
use Modules\Identity\Http\Requests\CustomerOtpRequest;
use Modules\Identity\Http\Requests\CustomerProfileRequest;
use Modules\Identity\Http\Requests\CustomerVerifyRequest;
use Modules\Identity\Http\Resources\CustomerResource;
use Modules\Identity\Infrastructure\Persistence\Models\OtpChallenge;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CustomerAuthController extends Controller
{
    public function __construct(private OtpAuthentication $otp, private CustomerIdentity $identity, private AuditRecorder $audit, private PhoneNormalizer $normalizer) {}

    public function requestOtp(CustomerOtpRequest $request): JsonResponse
    {
        $this->identity->assertPhoneIntent($this->normalizer->normalize($request->validated('phone')), null);

        return ApiResponse::success($request, $this->otp->request($request->validated('phone'), $request->validated('device_id'), $request->ip() ?? 'unknown'), 202);
    }

    /** Help and contact-support buttons: unset numbers are null and the app hides them. */
    public function support(Request $request): JsonResponse
    {
        $phone = config('inside.contact.phone');
        $whatsapp = config('inside.contact.whatsapp');

        return ApiResponse::success($request, [
            'phone' => is_string($phone) && $phone !== '' ? $phone : null,
            'whatsapp' => is_string($whatsapp) && $whatsapp !== '' ? $whatsapp : null,
        ]);
    }

    public function verify(CustomerVerifyRequest $request): JsonResponse
    {
        return $this->verifiedSession($request, 'login', fn (OtpChallenge $challenge, array $input): array => $this->identity->login($challenge, $input));
    }

    public function requestRegisterOtp(CustomerOtpRequest $request): JsonResponse
    {
        $this->identity->assertPhoneIntent($this->normalizer->normalize($request->validated('phone')), 'register');

        return ApiResponse::success($request, $this->otp->request($request->validated('phone'), $request->validated('device_id'), $request->ip() ?? 'unknown', 'register'), 202);
    }

    public function verifyRegister(CustomerVerifyRequest $request): JsonResponse
    {
        return $this->verifiedSession($request, 'register', fn (OtpChallenge $challenge, array $input): array => $this->identity->register($challenge, $input));
    }

    public function requestLoginOtp(CustomerOtpRequest $request): JsonResponse
    {
        $this->identity->assertPhoneIntent($this->normalizer->normalize($request->validated('phone')), 'login');

        return ApiResponse::success($request, $this->otp->request($request->validated('phone'), $request->validated('device_id'), $request->ip() ?? 'unknown', 'login'), 202);
    }

    public function verifyLogin(CustomerVerifyRequest $request): JsonResponse
    {
        return $this->verifiedSession($request, 'login', fn (OtpChallenge $challenge, array $input): array => $this->identity->loginExisting($challenge, $input));
    }

    /**
     * @param  \Closure(OtpChallenge, array<string, mixed>): array<string, mixed>  $complete
     */
    private function verifiedSession(CustomerVerifyRequest $request, string $purpose, \Closure $complete): JsonResponse
    {
        $input = $request->validated();
        $result = $this->otp->verify($input['challenge_id'], $input['code'], $input['device_id'], $purpose, null, fn (OtpChallenge $challenge): array => $complete($challenge, $input));

        return ApiResponse::success($request, [
            'token' => $result['token'], 'token_type' => 'Bearer', 'expires_at' => $result['expires_at'],
            'user' => (new CustomerResource($result['user']))->resolve($request), 'is_new_user' => $result['is_new_user'],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success($request, ['user' => (new CustomerResource($this->customer($request)))->resolve($request)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $token = $user->currentAccessToken();
        $device = DB::table('user_devices')->where('user_id', $user->id)->where('token_id', $token->id)->first();
        if ($device) {
            $this->identity->revokeDevice($user, $device->id);
        } else {
            $token->delete();
        }

        return ApiResponse::success($request, ['logged_out' => true]);
    }

    public function devices(Request $request): JsonResponse
    {
        $devices = DB::table('user_devices')->where('user_id', $this->customer($request)->id)
            ->orderByDesc('last_seen_at')->limit(100)
            ->get(['id', 'device_identifier', 'name', 'last_seen_at', 'revoked_at']);

        // Dates are stored in UTC; the API speaks ISO-8601 everywhere.
        $iso = fn (mixed $value): ?string => is_string($value) ? CarbonImmutable::parse($value, 'UTC')->toISOString() : null;

        return ApiResponse::success($request, ['devices' => $devices->map(fn (object $device): array => [
            'id' => $device->id,
            'device_identifier' => $device->device_identifier,
            'name' => $device->name,
            'last_seen_at' => $iso($device->last_seen_at),
            'revoked_at' => $iso($device->revoked_at),
        ])->values()->all()]);
    }

    public function revokeDevice(Request $request, string $id): JsonResponse
    {
        $this->identity->revokeDevice($this->customer($request), $id);

        return ApiResponse::success($request, ['revoked' => true]);
    }

    public function updateProfile(CustomerProfileRequest $request): JsonResponse
    {
        $user = $this->customer($request);
        $data = $request->safe()->except('profile_image');
        $oldPath = $user->profile_image_path;
        $newPath = $request->hasFile('profile_image') ? $request->file('profile_image')->store('profiles/'.$user->id, 'local') : null;
        try {
            $user = DB::transaction(function () use ($user, $data, $newPath): User {
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->identity->assertAccountCanAuthenticate($locked);
                $locked->fill($data);
                if ($newPath) {
                    $locked->forceFill(['profile_image_path' => $newPath]);
                }
                $locked->save();
                $this->audit->record('customer.profile_updated', $locked, 'customer', $locked->id, ['changed_fields' => array_keys($data)]);

                return $locked;
            });
        } catch (\Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }
        if ($newPath && $oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return ApiResponse::success($request, ['user' => (new CustomerResource($user))->resolve($request)]);
    }

    public function profileImage(Request $request): StreamedResponse
    {
        $path = $this->customer($request)->profile_image_path;
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function requestPhoneChange(CustomerOtpRequest $request, PhoneNormalizer $normalizer): JsonResponse
    {
        $phone = $normalizer->normalize($request->validated('phone'));
        if (User::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'This phone number cannot be used.']);
        }

        return ApiResponse::success($request, $this->otp->request($phone, $request->validated('device_id'), $request->ip() ?? 'unknown', 'phone_change', $this->customer($request)), 202);
    }

    public function confirmPhoneChange(CustomerVerifyRequest $request): JsonResponse
    {
        $user = $this->customer($request);
        $input = $request->validated();
        $result = $this->otp->verify($input['challenge_id'], $input['code'], $input['device_id'], 'phone_change', $user, function (OtpChallenge $challenge) use ($user, $request): array {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->identity->assertAccountCanAuthenticate($locked);
            if (User::where('phone', $challenge->phone)->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['phone' => 'This phone number cannot be used.']);
            }
            $locked->forceFill(['phone' => $challenge->phone, 'phone_verified_at' => now()])->save();
            $this->audit->record('customer.phone_changed', $locked, 'customer', $locked->id);

            return ['user' => (new CustomerResource($locked))->resolve($request)];
        });

        return ApiResponse::success($request, $result);
    }

    public function requestDeletion(CustomerDeletionRequest $request): JsonResponse
    {
        $user = $this->customer($request);

        return ApiResponse::success($request, $this->otp->request($user->phone, $request->validated('device_id'), $request->ip() ?? 'unknown', 'deletion', $user), 202);
    }

    public function confirmDeletion(CustomerVerifyRequest $request): JsonResponse
    {
        $request->validate(['confirmation' => ['required', 'accepted']]);
        $user = $this->customer($request);
        $input = $request->validated();
        $result = $this->otp->verify($input['challenge_id'], $input['code'], $input['device_id'], 'deletion', $user, function () use ($user): array {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->identity->assertAccountCanAuthenticate($locked);

            return $this->identity->requestDeletion($locked);
        });

        return ApiResponse::success($request, $result, 202);
    }

    public function legalDocuments(Request $request): JsonResponse
    {
        return ApiResponse::success($request, $this->identity->legalDocuments());
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
