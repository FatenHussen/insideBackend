<?php

namespace Modules\Organizations\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Organizations\Domain\Exceptions\OrganizationException;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationProfileChange;

/**
 * The review queue for a verified office's new name or registration number
 * (Figma 1:16180). Approval puts the new value on the office page; refusal
 * keeps the current one and tells the office why.
 */
final class StaffProfileChangeController extends Controller
{
    public function __construct(private AuditRecorder $audit, private NotificationDispatcher $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(OrganizationProfileChange::STATUSES)],
            'organization_id' => ['sometimes', 'uuid'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = OrganizationProfileChange::query()->with('organization')
            ->where('status', $filters['status'] ?? OrganizationProfileChange::STATUS_PENDING)
            ->when($filters['organization_id'] ?? null, fn ($query, $id) => $query->where('organization_id', $id))
            ->orderBy('created_at')->orderBy('id')->paginate(20);

        return ApiResponse::success($request, [
            'items' => $page->getCollection()->map(fn (OrganizationProfileChange $change): array => $this->present($change))->values()->all(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function decide(Request $request, Organization $organization, OrganizationProfileChange $change): JsonResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        abort_unless($change->organization_id === $organization->id, 404);
        $approving = $request->input('decision') === OrganizationProfileChange::STATUS_APPROVED;
        $data = $request->validate([
            'decision' => ['required', Rule::in([OrganizationProfileChange::STATUS_APPROVED, OrganizationProfileChange::STATUS_REJECTED])],
            'reason' => [Rule::requiredIf(! $approving), 'nullable', 'string', 'min:3', 'max:2000'],
        ]);

        try {
            [$decided, $office] = DB::transaction(function () use ($staff, $change, $data, $approving): array {
                $locked = OrganizationProfileChange::query()->whereKey($change->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== OrganizationProfileChange::STATUS_PENDING) {
                    throw OrganizationException::profileChangeAlreadyDecided();
                }
                $office = Organization::query()->whereKey($locked->organization_id)->lockForUpdate()->firstOrFail();
                $before = $office->only(OrganizationProfileChange::REVIEWED_FIELDS);

                if ($approving) {
                    $updates = $locked->changes;
                    if (array_key_exists('commercial_registration_number', $updates)) {
                        $number = $updates['commercial_registration_number'];
                        $updates['commercial_registration_hash'] = $number === null ? null : Organization::registrationHash($number);
                        $taken = $number !== null && Organization::query()->where('commercial_registration_hash', $updates['commercial_registration_hash'])
                            ->whereKeyNot($office->id)->exists();
                        if ($taken) {
                            throw ValidationException::withMessages(['commercial_registration_number' => 'This commercial registration is already in use.']);
                        }
                    }
                    $office->forceFill($updates)->save();
                }

                $locked->forceFill([
                    'status' => $data['decision'], 'decided_by' => $staff->id, 'decided_at' => CarbonImmutable::now(),
                    'decision_reason' => $data['reason'] ?? null,
                ])->save();
                $this->audit->record('organization.profile_change_decided', $staff, 'organization_profile_change', $locked->id,
                    ['decision' => $data['decision'], 'organization_id' => $office->id], $before, $office->only(OrganizationProfileChange::REVIEWED_FIELDS));

                return [$locked, $office];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['commercial_registration_number' => 'This commercial registration is already in use.']);
        }

        $this->notifications->toCustomer($office->owner_user_id, 'organization.profile_change_'.$decided->status, [
            'target_id' => $office->id,
            'commercial_name' => $office->commercial_name,
            'reason' => $decided->decision_reason,
        ], 'organization.profile_change:'.$decided->id);

        return ApiResponse::success($request, ['change' => $this->present($decided->load('organization'))]);
    }

    /** @return array<string, mixed> */
    private function present(OrganizationProfileChange $change): array
    {
        $office = $change->organization;

        return [
            'id' => $change->id,
            'organization' => [
                'id' => $office->id,
                'commercial_name' => $office->commercial_name,
                'commercial_registration_number' => $office->commercial_registration_number,
            ],
            'changes' => (object) $change->changes,
            'status' => $change->status,
            'requested_at' => $change->created_at?->toISOString(),
            'decided_at' => $change->decided_at?->toISOString(),
            'decision_reason' => $change->decision_reason,
        ];
    }
}
