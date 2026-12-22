<?php

namespace Modules\Identity\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\NewAccessToken;
use Modules\Identity\Application\Services\StaffAuthentication;
use Modules\Identity\Application\Services\StaffInvitations;
use Modules\Identity\Application\Services\StaffTokens;
use Modules\Identity\Http\Requests\StaffEnrollmentConfirmRequest;
use Modules\Identity\Http\Requests\StaffInvitationAcceptRequest;
use Modules\Identity\Http\Requests\StaffLoginRequest;
use Modules\Identity\Http\Requests\StaffMfaRequest;
use Modules\Identity\Http\Requests\StaffPasswordChangeRequest;
use Modules\Identity\Http\Resources\StaffProfileResource;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class StaffAuthController extends Controller
{
    public function __construct(private StaffAuthentication $authentication, private StaffInvitations $invitations) {}

    public function login(StaffLoginRequest $request): JsonResponse
    {
        return $this->respond($request, $this->authentication->login($request, $request->identifier(), $request->string('password')->toString()));
    }

    public function enroll(Request $request): JsonResponse
    {
        return $this->respond($request, $this->authentication->enroll($request));
    }

    public function confirm(StaffEnrollmentConfirmRequest $request): JsonResponse
    {
        $result = $this->authentication->verify($request, $request->string('code')->toString(), null, true);

        return $this->respond($request, [
            ...$this->accessToken($result['token']),
            'staff' => StaffProfileResource::make($result['staff'])->resolve($request),
            'recovery_codes' => $result['recovery_codes'],
        ]);
    }

    public function verify(StaffMfaRequest $request): JsonResponse
    {
        $result = $this->authentication->verify(
            $request,
            $request->filled('code') ? $request->string('code')->toString() : null,
            $request->filled('recovery_code') ? $request->string('recovery_code')->toString() : null,
        );

        return $this->respond($request, [
            ...$this->accessToken($result['token']),
            'staff' => StaffProfileResource::make($result['staff'])->resolve($request),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->respond($request, StaffProfileResource::make(Auth::guard('staff')->user())->resolve($request));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authentication->logout($this->staff());

        return $this->respond($request, ['logged_out' => true]);
    }

    public function changePassword(StaffPasswordChangeRequest $request): JsonResponse
    {
        $this->authentication->changePassword($this->staff(), $request->string('current_password')->toString(), $request->string('password')->toString());

        return $this->respond($request, ['password_changed' => true, 'reauthentication_required' => true]);
    }

    /** UC-48: sets the first password from an emailed invitation; the member then signs in and enrolls MFA. */
    public function acceptInvitation(StaffInvitationAcceptRequest $request): JsonResponse
    {
        $staff = $this->invitations->accept($request->string('token')->toString(), $request->string('password')->toString());

        return $this->respond($request, [
            'invitation_accepted' => true,
            'username' => $staff->username,
            'mfa_enrollment_required' => $staff->mfa_confirmed_at === null,
        ]);
    }

    private function staff(): StaffUser
    {
        $staff = Auth::guard('staff')->user();
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }

    /** @return array{token: string, token_type: string, expires_at: string|null} */
    private function accessToken(NewAccessToken $token): array
    {
        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => StaffTokens::expiresAt($token),
        ];
    }

    /** @param array<string, mixed> $data */
    private function respond(Request $request, array $data): JsonResponse
    {
        return ApiResponse::success($request, $data)->header('Cache-Control', 'no-store');
    }
}
