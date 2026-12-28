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
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Http\Requests\ManualPromotionRequest;
use Modules\Subscriptions\Http\Resources\PromotionResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;

/**
 * FR-ADM-07 AC-2 / UC-43 A1: manual promotion of an office on the home page or
 * in search, and the public read that shows it with a "promoted" marker.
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
            'items' => PromotionResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /**
     * Only a verified, active office can be promoted, and one target cannot
     * hold two overlapping promotions in the same placement.
     */
    public function store(ManualPromotionRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        /** @var array{target_type: string, target_id: string, placement: string, starts_at?: string, duration_days: int, reason: string} $data */
        $data = $request->validated();
        $startsAt = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at']) : CarbonImmutable::now();
        $endsAt = $startsAt->addDays($data['duration_days']);

        $promotion = DB::transaction(function () use ($staff, $data, $startsAt, $endsAt): SubscriptionPromotion {
            $organization = Organization::query()->whereKey($data['target_id'])->lockForUpdate()->first();

            if ($organization === null || $organization->verification_status !== 'verified' || $organization->account_status !== 'active') {
                throw ValidationException::withMessages(['target_id' => ['Only a verified, active office can be promoted.']]);
            }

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
        return ApiResponse::success($request, ['promotion' => (new PromotionResource($promotion))->resolve($request)]);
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

        return ApiResponse::success($request, ['items' => $promotions
            ->filter(fn (SubscriptionPromotion $promotion): bool => $organizations->has($promotion->target_id))
            ->map(function (SubscriptionPromotion $promotion) use ($organizations): array {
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
                    ],
                ];
            })->values()->all()]);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
