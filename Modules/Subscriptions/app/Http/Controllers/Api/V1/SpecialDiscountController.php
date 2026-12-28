<?php

namespace Modules\Subscriptions\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Http\Requests\SpecialDiscountRequest;
use Modules\Subscriptions\Http\Resources\SpecialDiscountResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionSpecialDiscount;

/**
 * FR-ADM-06 special discount offers. AC-2 requires the offer to be visible to
 * the targeted office only, which the office-facing query enforces by scoping
 * to the authenticated owner's organization.
 */
final class SpecialDiscountController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate(['organization_id' => ['sometimes', 'uuid']]);
        $query = SubscriptionSpecialDiscount::query()->latest('created_at');
        if (isset($filters['organization_id'])) {
            $query->where('organization_id', $filters['organization_id']);
        }

        return ApiResponse::success($request, ['items' => SpecialDiscountResource::collection($query->paginate(PageSize::from($request, 25)))->toResponse($request)->getData(true)]);
    }

    public function store(SpecialDiscountRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();

        // Both references must exist before an offer is recorded against them.
        Organization::query()->findOrFail($data['organization_id']);

        // created_by is guarded against mass assignment, so it is set
        // explicitly from the authenticated staff member.
        $discount = new SubscriptionSpecialDiscount;
        $discount->fill($data);
        $discount->forceFill(['created_by' => $staff->id]);
        $discount->save();
        $this->audit->record('special_discount.created', $staff, 'special_discount', (string) $discount->id, [
            'organization_id' => $discount->organization_id,
            'package_version_id' => $discount->package_version_id,
            'discount_type' => $discount->discount_type,
        ]);

        return ApiResponse::success($request, ['special_discount' => (new SpecialDiscountResource($discount->refresh()))->resolve($request)], 201);
    }

    public function adminShow(Request $request, SubscriptionSpecialDiscount $discount): JsonResponse
    {
        return ApiResponse::success($request, ['special_discount' => (new SpecialDiscountResource($discount))->resolve($request)]);
    }

    public function revoke(Request $request, SubscriptionSpecialDiscount $discount): JsonResponse
    {
        $staff = $this->staff($request);
        if ($discount->revoked_at === null) {
            $discount->forceFill(['revoked_at' => now()])->save();
            $this->audit->record('special_discount.revoked', $staff, 'special_discount', (string) $discount->id, [],
                ['revoked_at' => null], ['revoked_at' => $discount->revoked_at?->toISOString()]);
        }

        return ApiResponse::success($request, ['special_discount' => (new SpecialDiscountResource($discount->refresh()))->resolve($request)]);
    }

    /** The office sees only redeemable offers addressed to it (AC-2). */
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);
        $organization = Organization::query()->where('owner_user_id', $user->id)->firstOrFail();

        $discounts = SubscriptionSpecialDiscount::query()
            ->where('organization_id', $organization->id)
            ->whereNull('revoked_at')
            ->where('valid_until', '>', now())
            ->whereColumn('used_count', '<', 'max_uses')
            ->orderBy('valid_until')
            ->get();

        return ApiResponse::success($request, ['items' => SpecialDiscountResource::collection($discounts)->resolve($request)]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
