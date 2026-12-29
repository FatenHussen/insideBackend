<?php

namespace Modules\Subscriptions\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Http\Requests\ManualPromotionRequest;
use Modules\Subscriptions\Http\Resources\OrganizationSummaries;
use Modules\Subscriptions\Http\Resources\PromotionResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;

/**
 * FR-ADM-07 AC-2 / UC-43 A1: manual promotion of an office or a listing on the
 * home page or in search, and the public read that shows a promoted office
 * with a "promoted" marker. A promoted listing carries the marker in the
 * listing reads themselves (is_promoted).
 */
final class PromotionController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'target_id' => ['sometimes', 'uuid'],
            'placement' => ['sometimes', Rule::in(SubscriptionPromotion::PLACEMENTS)],
            // FR-OFC-09: tell manual promotions from those an office paid for.
            'source' => ['sometimes', Rule::in([SubscriptionPromotion::SOURCE_MANUAL, SubscriptionPromotion::SOURCE_PAID])],
            'target_type' => ['sometimes', Rule::in(SubscriptionPromotion::TARGETS)],
            'payment_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', Rule::in(SubscriptionPromotion::STATUSES)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = SubscriptionPromotion::query()->latest('starts_at')->orderByDesc('id');

        foreach (['target_id', 'placement', 'source', 'target_type', 'payment_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (isset($filters['status'])) {
            $query->inStatus($filters['status']);
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 20));

        return ApiResponse::success($request, [
            'items' => $this->withTargets(PromotionResource::collection($page->items())->resolve($request)),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * Only a verified, active office or a publicly visible listing can be
     * promoted, and one target cannot hold two overlapping promotions in the
     * same placement. A manual promotion is an administrative decision, so the
     * paid placement capacity does not limit it.
     */
    public function store(ManualPromotionRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        /** @var array{target_type: string, target_id: string, placement: string, starts_at?: string, duration_days: int, reason: string} $data */
        $data = $request->validated();
        $startsAt = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at']) : CarbonImmutable::now();
        $endsAt = $startsAt->addDays($data['duration_days']);

        $promotion = DB::transaction(function () use ($staff, $data, $startsAt, $endsAt): SubscriptionPromotion {
            $this->assertPromotable($data['target_type'], $data['target_id']);

            $overlaps = SubscriptionPromotion::query()->where('target_type', $data['target_type'])
                ->where('target_id', $data['target_id'])->where('placement', $data['placement'])
                ->whereNull('cancelled_at')->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)->exists();

            if ($overlaps) {
                throw ValidationException::withMessages(['starts_at' => ['This target already has a promotion in this placement for the selected period.']]);
            }

            $promotion = new SubscriptionPromotion;
            $promotion->forceFill([
                'target_type' => $data['target_type'], 'target_id' => $data['target_id'],
                'placement' => $data['placement'], 'source' => 'manual', 'reason' => $data['reason'],
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'created_by' => $staff->id,
            ])->save();
            $this->audit->record('promotion.activated_manually', $staff, 'promotion', $promotion->id, [
                'target_type' => $data['target_type'], 'target_id' => $data['target_id'],
                'placement' => $data['placement'], 'duration_days' => $data['duration_days'], 'reason' => $data['reason'],
            ]);

            return $promotion;
        });

        return ApiResponse::success($request, ['promotion' => (new PromotionResource($promotion->refresh()))->resolve($request)], 201);
    }

    public function adminShow(Request $request, SubscriptionPromotion $promotion): JsonResponse
    {
        return ApiResponse::success($request, ['promotion' => $this->withTargets([(new PromotionResource($promotion))->resolve($request)])[0]]);
    }

    /**
     * Names what each promoted row points at, for the admin lists: the office
     * (the target itself, or the office that published the listing) and, for
     * a listing, its reference and title. One query per kind for the page.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function withTargets(array $items): array
    {
        $listingIds = array_values(array_unique(array_map(fn (array $item): string => (string) $item['target_id'],
            array_filter($items, fn (array $item): bool => $item['target_type'] === SubscriptionPromotion::TARGET_LISTING))));
        $listings = $listingIds === [] ? collect() : Listing::query()->whereIn('id', $listingIds)
            ->get(['id', 'reference', 'title_ar', 'title_en', 'organization_id'])->keyBy('id');
        $organizationIds = array_map(fn (array $item): ?string => $item['target_type'] === SubscriptionPromotion::TARGET_LISTING
            ? $listings->get($item['target_id'])?->organization_id
            : (string) $item['target_id'], $items);
        $organizations = OrganizationSummaries::of($organizationIds);

        return array_map(function (array $item, ?string $organizationId) use ($listings, $organizations): array {
            $listing = $item['target_type'] === SubscriptionPromotion::TARGET_LISTING ? $listings->get($item['target_id']) : null;

            return $item + [
                'organization' => $organizationId === null ? null : ($organizations[$organizationId] ?? null),
                'listing' => $listing === null ? null : [
                    'id' => $listing->id, 'reference' => $listing->reference,
                    'title_ar' => $listing->title_ar, 'title_en' => $listing->title_en,
                ],
            ];
        }, $items, $organizationIds);
    }

    public function cancel(Request $request, SubscriptionPromotion $promotion): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);

        $cancelled = DB::transaction(function () use ($staff, $promotion, $data): SubscriptionPromotion {
            $locked = SubscriptionPromotion::query()->whereKey($promotion->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status(), ['scheduled', 'active'], true)) {
                throw SubscriptionException::promotionNotCancellable();
            }
            $statusBefore = $locked->status();
            $locked->forceFill(['cancelled_at' => now(), 'cancelled_by' => $staff->id, 'cancellation_reason' => $data['reason']])->save();
            $this->audit->record('promotion.cancelled', $staff, 'promotion', $locked->id, ['reason' => $data['reason'], 'source' => $locked->source],
                ['status' => $statusBefore, 'cancelled_at' => null], ['status' => $locked->status(), 'cancelled_at' => $locked->cancelled_at?->toISOString()]);

            return $locked;
        });

        return ApiResponse::success($request, ['promotion' => (new PromotionResource($cancelled))->resolve($request)]);
    }

    /**
     * Currently promoted offices for one placement. Offices suspended or no
     * longer verified drop out immediately, without editing the promotion.
     */
    public function publicIndex(Request $request): JsonResponse
    {
        $filters = $request->validate(['placement' => ['required', Rule::in(SubscriptionPromotion::PLACEMENTS)]]);
        $promotions = SubscriptionPromotion::query()->inStatus('active')
            ->where('placement', $filters['placement'])->where('target_type', SubscriptionPromotion::TARGET_ORGANIZATION)
            ->orderBy('starts_at')->orderBy('id')->limit(50)->get();
        $organizations = Organization::query()->whereIn('id', $promotions->pluck('target_id'))
            ->where('verification_status', 'verified')->where('account_status', 'active')->get()->keyBy('id');
        $regions = $this->regionLabels($organizations->pluck('region_id')->filter()->unique()->values()->all());
        /** The home office card shows «12 عقار»: public office listings, counted in one grouped query. */
        $listingCounts = Listing::query()->publiclyVisible()->where('publisher_type', Listing::PUBLISHER_OFFICE)
            ->whereIn('organization_id', $organizations->keys())->groupBy('organization_id')
            ->selectRaw('organization_id, count(*) as aggregate')->pluck('aggregate', 'organization_id');
        $entitlements = app(OrganizationEntitlements::class);

        return ApiResponse::success($request, ['items' => $promotions
            ->filter(fn (SubscriptionPromotion $promotion): bool => $organizations->has($promotion->target_id))
            ->map(function (SubscriptionPromotion $promotion) use ($organizations, $regions, $listingCounts, $entitlements): array {
                $organization = $organizations->get($promotion->target_id);

                return [
                    'promotion_id' => $promotion->id,
                    'placement' => $promotion->placement,
                    'promoted' => true,
                    'ends_at' => $promotion->ends_at->toISOString(),
                    'organization' => [
                        'id' => $organization?->id,
                        'slug' => $organization?->getAttribute('slug'),
                        'commercial_name' => $organization?->commercial_name,
                        'logo_url' => $organization?->logo_path ? route('api.v1.public.organizations.logo', $organization->id) : null,
                        // The home office card shows the office photo and «دمشق، المالكي».
                        'cover_url' => $organization?->cover_path ? route('api.v1.public.organizations.cover', $organization->id) : null,
                        'region' => $regions[(string) $organization?->region_id] ?? null,
                        // FR-OFC-06: verified, and the live package includes the badge.
                        'verified_badge' => $organization !== null && $entitlements->includesVerifiedBadge((string) $organization->id),
                        'listings_count' => (int) ($listingCounts[(string) $organization?->id] ?? 0),
                    ],
                ];
            })->values()->all()]);
    }

    /**
     * Region names with their governorate, as the public office card shows them.
     *
     * @param  list<string>  $regionIds
     * @return array<string, array{id: string, name_ar: string, name_en: string, governorate: array{id: string, name_ar: string, name_en: string}|null}>
     */
    private function regionLabels(array $regionIds): array
    {
        if ($regionIds === []) {
            return [];
        }

        $regions = DB::table('catalog_regions')->whereIn('id', $regionIds)->get(['id', 'name_ar', 'name_en', 'parent_id'])->keyBy('id');
        $parents = DB::table('catalog_regions')->whereIn('id', $regions->pluck('parent_id')->filter()->unique()->all())
            ->get(['id', 'name_ar', 'name_en'])->keyBy('id');

        $labels = [];
        foreach ($regions as $id => $region) {
            $parent = $region->parent_id === null ? null : $parents->get($region->parent_id);
            $labels[(string) $id] = [
                'id' => (string) $region->id,
                'name_ar' => (string) $region->name_ar,
                'name_en' => (string) $region->name_en,
                'governorate' => $parent === null ? null : ['id' => (string) $parent->id, 'name_ar' => (string) $parent->name_ar, 'name_en' => (string) $parent->name_en],
            ];
        }

        return $labels;
    }

    /** Locks the target row for the overlap check and refuses one that cannot be shown. */
    private function assertPromotable(string $targetType, string $targetId): void
    {
        if ($targetType === SubscriptionPromotion::TARGET_LISTING) {
            $listing = Listing::query()->whereKey($targetId)->lockForUpdate()->first();
            if ($listing === null || ! $listing->isPubliclyVisible()) {
                throw ValidationException::withMessages(['target_id' => ['Only a published listing visible to the public can be promoted.']]);
            }

            return;
        }

        $organization = Organization::query()->whereKey($targetId)->lockForUpdate()->first();
        if ($organization === null || $organization->verification_status !== 'verified' || $organization->account_status !== 'active') {
            throw ValidationException::withMessages(['target_id' => ['Only a verified, active office can be promoted.']]);
        }
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
