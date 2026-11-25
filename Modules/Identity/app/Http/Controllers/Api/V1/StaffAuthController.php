<?php

namespace Modules\Identity\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Application\Services\StaffAuthentication;
use Modules\Identity\Http\Requests\StaffEnrollmentConfirmRequest;
use Modules\Identity\Http\Requests\StaffLoginRequest;
use Modules\Identity\Http\Requests\StaffMfaRequest;
use Modules\Identity\Http\Requests\StaffPasswordChangeRequest;
use Modules\Identity\Http\Resources\StaffProfileResource;

final class StaffAuthController extends Controller
{
    public function __construct(private StaffAuthentication $authentication) {}

    public function login(StaffLoginRequest $request): JsonResponse
    {
        return $this->respond($request, $this->authentication->login($request, $request->string('username')->toString(), $request->string('password')->toString()));
    }

    public function enroll(Request $request): JsonResponse
    {
        return $this->respond($request, $this->authentication->enroll($request));
    }

    public function confirm(StaffEnrollmentConfirmRequest $request): JsonResponse
    {
        $result = $this->authentication->verify($request, $request->string('code')->toString(), null, true);

        return $this->respond($request, [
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

        return $this->respond($request, ['staff' => StaffProfileResource::make($result['staff'])->resolve($request)]);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->respond($request, StaffProfileResource::make(Auth::guard('staff')->user())->resolve($request));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authentication->logout($request);

        return $this->respond($request, ['logged_out' => true]);
    }

    public function changePassword(StaffPasswordChangeRequest $request): JsonResponse
    {
        $this->authentication->changePassword($request, $request->string('current_password')->toString(), $request->string('password')->toString());

        return $this->respond($request, ['password_changed' => true, 'reauthentication_required' => true]);
    }

    /** @param array<string, mixed> $data */
    private function respond(Request $request, array $data): JsonResponse
    {
        return ApiResponse::success($request, $data)->header('Cache-Control', 'no-store');
    }
}
