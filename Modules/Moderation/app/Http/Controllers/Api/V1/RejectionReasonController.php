<?php

namespace Modules\Moderation\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Moderation\Infrastructure\Persistence\Models\RejectionReason;

/**
 * FR-LST-04 AC-2: the editable rejection reason list. Reasons are deactivated
 * rather than deleted, so historic decisions keep a readable code.
 */
final class RejectionReasonController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($request, ['items' => RejectionReason::query()->orderBy('display_order')->orderBy('code')->get()
            ->map(fn (RejectionReason $reason): array => $this->payload($reason))->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('moderation_rejection_reasons', 'code')],
            'label_ar' => ['required', 'string', 'max:200'],
            'label_en' => ['required', 'string', 'max:200'],
            'display_order' => ['sometimes', 'integer', 'between:0,10000'],
        ]);
        $reason = RejectionReason::query()->create($data + ['is_active' => true]);
        $this->audit->record('rejection_reason.created', $staff, 'moderation_rejection_reason', $reason->id, ['code' => $reason->code]);

        return ApiResponse::success($request, ['reason' => $this->payload($reason->refresh())], 201);
    }

    public function update(Request $request, RejectionReason $reason): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate([
            'label_ar' => ['sometimes', 'string', 'max:200'],
            'label_en' => ['sometimes', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'between:0,10000'],
            'code' => ['prohibited'],
        ]);
        $before = $this->payload($reason);
        $reason->forceFill($data)->save();
        $this->audit->record('rejection_reason.updated', $staff, 'moderation_rejection_reason', $reason->id, [], $before, $this->payload($reason));

        return ApiResponse::success($request, ['reason' => $this->payload($reason)]);
    }

    /** @return array<string, mixed> */
    private function payload(RejectionReason $reason): array
    {
        return [
            'id' => $reason->id, 'code' => $reason->code,
            'label' => ['ar' => $reason->label_ar, 'en' => $reason->label_en],
            'is_active' => $reason->is_active, 'display_order' => $reason->display_order,
        ];
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
