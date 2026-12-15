<?php

namespace Modules\Subscriptions\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionChanges;
use Modules\Subscriptions\Http\Requests\PackageChangeRequest;
use Modules\Subscriptions\Http\Resources\SubscriptionResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;

/**
 * D2 package changes for the office owner (BR-30/UC-26): the upgrade, renewal
 * or downgrade quote shown under the package list, and the downgrade the
 * office schedules for its next renewal. Gated by
 * `inside.features.subscription_changes`; nothing here takes a payment.
 */
final class SubscriptionChangeController extends Controller
{
    public function __construct(private SubscriptionChanges $changes, private AuditRecorder $audit) {}

    public function quote(PackageChangeRequest $request): JsonResponse
    {
        $organization = $this->ownedOrganization($request);
        /** @var string $versionId */
        $versionId = $request->validated('package_version_id');

        return ApiResponse::success($request, [
            'quote' => $this->changes->quote($organization, $this->changes->offeredVersion($versionId)),
        ]);
    }

    public function scheduleDowngrade(PackageChangeRequest $request): JsonResponse
    {
        $user = $this->customer($request);
        $organization = $this->ownedOrganization($request);
        /** @var string $versionId */
        $versionId = $request->validated('package_version_id');

        $change = $this->changes->scheduleDowngrade($organization, $this->changes->offeredVersion($versionId), $user);
        $this->audit->record('subscription.downgrade_scheduled', $user, 'subscription', $change->subscription_id, [
            'organization_id' => $organization->id,
            'target_package_version_id' => $change->target_package_version_id,
            'effective_at' => $change->effective_at->toISOString(),
        ]);

        return ApiResponse::success($request, ['subscription' => $this->subscriptionPayload($request, $change->subscription_id)], 201);
    }

    public function cancelScheduledChange(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $organization = $this->ownedOrganization($request);

        $change = $this->changes->cancelScheduledChange($organization, $user);
        $this->audit->record('subscription.downgrade_cancelled', $user, 'subscription', $change->subscription_id, [
            'organization_id' => $organization->id,
            'scheduled_change_id' => $change->id,
        ]);

        return ApiResponse::success($request, ['subscription' => $this->subscriptionPayload($request, $change->subscription_id)]);
    }

    /** @return array<string, mixed> */
    private function subscriptionPayload(Request $request, string $subscriptionId): array
    {
        $subscription = Subscription::query()->with('pendingChange.targetVersion')->findOrFail($subscriptionId);

        return (new SubscriptionResource($subscription))->resolve($request);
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
}
