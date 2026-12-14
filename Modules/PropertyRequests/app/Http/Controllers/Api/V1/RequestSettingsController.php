<?php

namespace Modules\PropertyRequests\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\PropertyRequests\Application\Services\RequestSettings;
use Modules\PropertyRequests\Http\Requests\UpdateRequestSettingsRequest;

/**
 * FR-REQ-04 AC-1 adjustable matching margin. A change applies to matching
 * from now on and to existing lists at the next daily refresh.
 */
final class RequestSettingsController extends Controller
{
    public function __construct(private RequestSettings $settings, private AuditRecorder $audit) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success($request, ['settings' => $this->settings->all()]);
    }

    public function update(UpdateRequestSettingsRequest $request): JsonResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        /** @var array<string, int> $values */
        $values = $request->validated();
        $change = $this->settings->update($values, $staff->id);
        $this->audit->record('property_request_settings.updated', $staff, 'property_request_settings', null, [], $change['before'], $change['after']);

        return ApiResponse::success($request, ['settings' => $change['after']]);
    }
}
