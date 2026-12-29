<?php

namespace Modules\Subscriptions\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Domain\NotificationDates;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Http\Requests\SpecialDiscountRequest;
use Modules\Subscriptions\Http\Resources\OrganizationSummaries;
use Modules\Subscriptions\Http\Resources\SpecialDiscountResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionSpecialDiscount;

/**
 * FR-ADM-06 special discount offers. AC-2 requires the offer to be visible to
 * the targeted office only, which the office-facing query enforces by scoping
 * to the authenticated owner's organization. UC-42 step 4: the office owner
 * is told about a new offer.
 */
final class SpecialDiscountController extends Controller
{
    public function __construct(private AuditRecorder $audit, private NotificationDispatcher $notifications) {}

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate(['organization_id' => ['sometimes', 'uuid']]);
        $query = SubscriptionSpecialDiscount::query()->latest('created_at');
        if (isset($filters['organization_id'])) {
            $query->where('organization_id', $filters['organization_id']);
        }

        $page = $query->paginate(PageSize::from($request, 25));
        $items = SpecialDiscountResource::collection($page)->toResponse($request)->getData(true);
        $organizations = OrganizationSummaries::of($page->getCollection()->pluck('organization_id'));
        $items['data'] = array_map(fn (array $item): array => $item + ['organization' => $organizations[$item['organization_id']] ?? null], $items['data']);

        return ApiResponse::success($request, ['items' => $items]);
    }

    public function store(SpecialDiscountRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validated();

        // Both references must exist before an offer is recorded against them.
        $organization = Organization::query()->findOrFail($data['organization_id']);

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
        $discount->refresh();
        $this->notifyOffice($organization, $discount);

        return ApiResponse::success($request, ['special_discount' => (new SpecialDiscountResource($discount))->resolve($request)], 201);
    }

    /** UC-42 step 4: "15% off the Professional package until 31 Jan", once per offer. */
    private function notifyOffice(Organization $organization, SubscriptionSpecialDiscount $discount): void
    {
        $version = SubscriptionPackageVersion::query()->find($discount->package_version_id);
        if (! $version instanceof SubscriptionPackageVersion) {
            return;
        }

        $value = $discount->discount_type === SubscriptionSpecialDiscount::TYPE_PERCENTAGE
            ? $this->plain((string) $discount->percentage).'%'
            : $this->plain((string) $discount->amount).' '.$discount->getAttribute('amount_currency');

        $validUntil = NotificationDates::dayMonth($discount->valid_until);
        $this->notifications->toCustomer($organization->owner_user_id, 'subscription.special_discount_offered', [
            'special_discount_id' => $discount->id,
            'package_version_id' => $version->id,
            'package_ar' => $version->name_ar,
            'package_en' => $version->name_en,
            'discount' => $value,
            'valid_until' => $discount->valid_until->toDateString(),
            'valid_until_ar' => $validUntil['ar'],
            'valid_until_en' => $validUntil['en'],
        ], 'subscription.special_discount_offered:'.$discount->id);
    }

    /** A stored decimal without its trailing zeros: 15.00 → 15, 12.50 → 12.5. */
    private function plain(string $decimal): string
    {
        return str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;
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
