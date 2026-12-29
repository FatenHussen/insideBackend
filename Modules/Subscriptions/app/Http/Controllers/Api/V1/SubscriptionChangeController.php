<?php

namespace Modules\Subscriptions\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionChanges;
use Modules\Subscriptions\Domain\Contracts\OfficeListingDirectory;
use Modules\Subscriptions\Http\Requests\PackageChangeRequest;
use Modules\Subscriptions\Http\Resources\SubscriptionResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;

/**
 * D2 package changes for the office owner (BR-30/UC-26): the upgrade, renewal
 * or downgrade quote shown under the package list, and the downgrade the
 * office schedules for its next renewal, which staff may also cancel. Gated by
 * `inside.features.subscription_changes`; nothing here takes a payment.
 */
final class SubscriptionChangeController extends Controller
{
    public function __construct(private SubscriptionChanges $changes, private AuditRecorder $audit, private OfficeListingDirectory $listings) {}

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

        $target = $this->changes->offeredVersion($versionId);
        $keep = $this->keptListings($request, $organization, $target->listing_limit);
        $change = $this->changes->scheduleDowngrade($organization, $target, $user, keepListingIds: $keep);
        $this->audit->record('subscription.downgrade_scheduled', $user, 'subscription', $change->subscription_id, [
            'organization_id' => $organization->id,
            'target_package_version_id' => $change->target_package_version_id,
            'effective_at' => $change->effective_at->toISOString(),
            'kept_listings' => $keep === null ? null : count($keep),
        ]);

        return ApiResponse::success($request, ['subscription' => $this->subscriptionPayload($request, $change->subscription_id)], 201);
    }

    /**
     * «اختر العقارات الظاهرة» (Figma 1:15335): the office's own listings, no
     * more than the new package allows. Null when the office did not choose;
     * the newest then stay visible.
     *
     * @return list<string>|null
     */
    private function keptListings(PackageChangeRequest $request, Organization $organization, int $limit): ?array
    {
        $chosen = $request->validated('keep_listing_ids');
        if (! is_array($chosen)) {
            return null;
        }
        $chosen = array_values(array_map('strval', $chosen));
        if (count($chosen) > $limit) {
            throw ValidationException::withMessages(['keep_listing_ids' => "The new package keeps at most {$limit} listings visible."]);
        }
        if (count($this->listings->ownedOfficeListingIds($organization->id, $chosen)) !== count($chosen)) {
            throw ValidationException::withMessages(['keep_listing_ids' => 'Choose only your office\'s own listings.']);
        }

        return $chosen;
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

    /** The team cancels an office's pending downgrade from the dashboard; the event records the staff actor. */
    public function staffCancelScheduledChange(Request $request, Subscription $subscription): JsonResponse
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);

        $change = $this->changes->cancelScheduledChangeAsStaff($subscription, $staff);
        $this->audit->record('subscription.downgrade_cancelled', $staff, 'subscription', $subscription->id, [
            'organization_id' => $subscription->organization_id,
            'scheduled_change_id' => $change->id,
            'reason' => $request->string('reason')->toString(),
        ]);

        return ApiResponse::success($request, ['subscription' => $this->subscriptionPayload($request, $subscription->id)]);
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
