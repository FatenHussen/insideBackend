<?php

namespace Modules\Settings\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Settings\Application\Actions\UpdateAuthenticationSettings;
use Modules\Settings\Application\Services\AuthenticationSettingsService;
use Modules\Settings\Http\Requests\UpdateAuthenticationSettingsRequest;

class AuthenticationSettingsController extends Controller
{
    public function show(Request $request, AuthenticationSettingsService $settings): JsonResponse
    {
        return ApiResponse::success($request, $settings->all());
    }

    public function update(UpdateAuthenticationSettingsRequest $request, UpdateAuthenticationSettings $action): JsonResponse
    {
        $actor = $request->user('staff');
        abort_if($actor === null, 401);

        return ApiResponse::success($request, $action->execute($request->validated(), $actor));
    }
}
