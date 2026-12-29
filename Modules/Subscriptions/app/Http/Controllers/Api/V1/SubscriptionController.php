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
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Http\Requests\ManualActivationRequest;
use Modules\Subscriptions\Http\Requests\TrialClaimRequest;
use Modules\Subscriptions\Http\Resources\OrganizationSummaries;
use Modules\Subscriptions\Http\Resources\PackageVersionResource;
use Modules\Subscriptions\Http\Resources\SubscriptionResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionEvent;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackage;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;

final class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionLifecycle $lifecycle, private AuditRecorder $audit, private NotificationDispatcher $notifications) {}

    /**
     * Packages an office can subscribe to: published versions of active
     * packages only. A deactivated package disappears from this list without
     * affecting existing subscriptions (FR-ADM-05 AC-3). The version the
     * caller's office is entitled under right now is marked current.
     */
    public function availablePackages(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $organization = Organization::query()->where('owner_user_id', $user->id)->first();
        $current = $organization === null ? null : $this->lifecycle->entitledSubscriptionFor($organization->id);

        $versions = SubscriptionPackageVersion::query()->with('package')
            ->where('status', SubscriptionPackageVersion::STATUS_PUBLISHED)
            ->whereIn('package_id', SubscriptionPackage::query()->where('is_active', true)->select('id'))
            ->orderBy('price_amount')
            ->get();

        return ApiResponse::success($request, ['items' => $versions
            ->map(fn (SubscriptionPackageVersion $version): array => (new PackageVersionResource($version, $current?->package_version_id))->resolve($request))
            ->values()->all()]);
    }

    /**
     * FR-OFC-03: the office's current package, expiry and counters. The
     * package the office is entitled under comes first, so a paid renewal
     * waiting to start does not hide the running period; that renewal is
     * `next_subscription`. Without an entitled package, a scheduled one (a
     * prelaunch trial) or else the latest one is shown.
     */
    public function mine(Request $request): JsonResponse
    {
        $organization = $this->ownedOrganization($request);

        $entitled = $this->lifecycle->entitledSubscriptionFor($organization->id);
        $scheduled = Subscription::query()
            ->where('organization_id', $organization->id)
            ->where('status', Subscription::STATUS_SCHEDULED)
            ->orderBy('starts_at')
            ->first();
        $subscription = $entitled
            ?? $scheduled
            ?? Subscription::query()->where('organization_id', $organization->id)->latest('created_at')->first();
        $next = $entitled !== null ? $scheduled : null;

        return ApiResponse::success($request, [
            'subscription' => $subscription === null ? null : (new SubscriptionResource($subscription))->resolve($request),
            'next_subscription' => $next === null ? null : (new SubscriptionResource($next))->resolve($request),
        ]);
    }

    /** FR-OFC-02: claim the one-time free trial for this commercial registration. */
    public function claimTrial(TrialClaimRequest $request): JsonResponse
    {
        $user = $this->customer($request);
        $organization = $this->ownedOrganization($request);
        /** @var string $versionId */
        $versionId = $request->validated('package_version_id');
        $version = SubscriptionPackageVersion::query()->findOrFail($versionId);

        $subscription = $this->lifecycle->claimTrial($organization, $version);
        $this->audit->record('subscription.trial_claimed', $user, 'subscription', (string) $subscription->id, [
            'organization_id' => $organization->id,
            'package_version_id' => $version->id,
            'status' => $subscription->status,
        ]);

        return ApiResponse::success($request, ['subscription' => (new SubscriptionResource($subscription))->resolve($request)], 201);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'organization_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', 'string', 'in:scheduled,active,expired,cancelled'],
        ]);

        $query = Subscription::query()->with('pendingChange.targetVersion')->latest('created_at');
        foreach ($filters as $column => $value) {
            $query->where($column, $value);
        }

        $page = $query->paginate(PageSize::from($request, 25));
        $items = SubscriptionResource::collection($page)->toResponse($request)->getData(true);
        // The list names the office, as the subscription record does.
        $organizations = OrganizationSummaries::of($page->getCollection()->pluck('organization_id'));
        $items['data'] = array_map(fn (array $item): array => $item + ['organization' => $organizations[$item['organization_id']] ?? null], $items['data']);

        return ApiResponse::success($request, ['items' => $items]);
    }

    /**
     * FR-ADM-07 "with a record": one subscription, its office, and its
     * lifecycle timeline (trial claimed, started at launch, manual activation,
     * downgrade scheduled or cancelled, expiry), newest first. The actor of a
     * staff action is in the audit log; the timeline names it when recorded.
     */
    public function adminShow(Request $request, Subscription $subscription): JsonResponse
    {
        $subscription->load('pendingChange.targetVersion');
        $organization = Organization::query()->find($subscription->organization_id);
        $events = SubscriptionEvent::query()->where('subscription_id', $subscription->id)
            ->orderByDesc('occurred_at')->orderByDesc('id')->get();

        return ApiResponse::success($request, [
            'subscription' => (new SubscriptionResource($subscription))->resolve($request),
            'organization' => $organization === null ? null : [
                'id' => $organization->id,
                'commercial_name' => $organization->commercial_name,
                'verification_status' => $organization->verification_status,
                'account_status' => $organization->account_status,
            ],
            'events' => $events->map(fn (SubscriptionEvent $event): array => [
                'id' => $event->id,
                'event' => $event->event,
                'metadata' => $event->metadata ?? [],
                'actor_type' => $event->getAttribute('actor_type'),
                'actor_id' => $event->getAttribute('actor_id'),
                'occurred_at' => $event->occurred_at->toISOString(),
            ])->values()->all(),
        ]);
    }

    /** FR-ADM-07: manual activation recording package, duration and reason. */
    public function activateManually(ManualActivationRequest $request): JsonResponse
    {
        $staff = $this->staff($request);
        /** @var array{organization_id: string, package_version_id: string, duration_days: int, reason: string} $data */
        $data = $request->validated();

        $organization = Organization::query()->findOrFail($data['organization_id']);
        $version = SubscriptionPackageVersion::query()->findOrFail($data['package_version_id']);

        $subscription = $this->lifecycle->activateManually($organization, $version, $data['duration_days'], $data['reason'], $staff);
        $this->audit->record('subscription.activated_manually', $staff, 'subscription', (string) $subscription->id, [
            'organization_id' => $organization->id,
            'package_version_id' => $version->id,
            'duration_days' => $data['duration_days'],
            'reason' => $data['reason'],
        ]);
        // FR-NTF-03: the office is told its package is active.
        $this->notifications->toCustomer($organization->owner_user_id, 'subscription.activated', [
            'subscription_id' => $subscription->id,
            'ends_at' => $subscription->ends_at?->toDateString(),
        ], 'subscription.activated:'.$subscription->id);

        return ApiResponse::success($request, ['subscription' => (new SubscriptionResource($subscription))->resolve($request)], 201);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->status === 'active', 401);

        return $user;
    }

    private function ownedOrganization(Request $request): Organization
    {
        return Organization::query()->where('owner_user_id', $this->customer($request)->id)->firstOrFail();
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
