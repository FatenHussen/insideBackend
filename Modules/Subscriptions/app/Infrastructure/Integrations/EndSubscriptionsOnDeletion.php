<?php

namespace Modules\Subscriptions\Infrastructure\Integrations;

use App\Shared\Contracts\CustomerDeletionParticipant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SocialPublicationRequest;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionEvent;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionScheduledChange;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionSpecialDiscount;

/**
 * FR-AUTH-07: when an office owner deletes the account, the office's running
 * and scheduled subscriptions end (`cancelled`, kept for the record), and so
 * do its pending downgrade, its promotions, its open social publication
 * requests and its unused special discounts. Nothing is deleted. Running it
 * again changes nothing.
 */
final class EndSubscriptionsOnDeletion implements CustomerDeletionParticipant
{
    public function key(): string
    {
        return 'subscriptions.end_owned';
    }

    public function handle(string $userId): void
    {
        $organizationIds = DB::table('organizations')->where('owner_user_id', $userId)->pluck('id')->all();
        if ($organizationIds === []) {
            return;
        }
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($organizationIds, $now): void {
            $subscriptions = Subscription::query()->whereIn('organization_id', $organizationIds)
                ->whereIn('status', [Subscription::STATUS_SCHEDULED, Subscription::STATUS_ACTIVE])->lockForUpdate()->get();
            foreach ($subscriptions as $subscription) {
                $subscription->forceFill(['status' => Subscription::STATUS_CANCELLED, 'cancelled_at' => $now])->save();
                SubscriptionEvent::query()->create([
                    'subscription_id' => $subscription->id,
                    'event' => 'subscription.cancelled',
                    'metadata' => ['reason' => 'account_deleted'],
                    'occurred_at' => $now,
                ]);
            }

            SubscriptionScheduledChange::query()->whereIn('subscription_id', $subscriptions->modelKeys())
                ->where('status', SubscriptionScheduledChange::STATUS_PENDING)
                ->update(['status' => SubscriptionScheduledChange::STATUS_CANCELLED, 'cancelled_at' => $now]);

            $listingIds = DB::table('listings')->whereIn('organization_id', $organizationIds)->pluck('id')->all();
            SubscriptionPromotion::query()->whereNull('cancelled_at')->where('ends_at', '>', $now)
                ->where(fn ($targets) => $targets
                    ->where(fn ($office) => $office->where('target_type', 'organization')->whereIn('target_id', $organizationIds))
                    ->orWhere(fn ($listing) => $listing->where('target_type', 'listing')->whereIn('target_id', $listingIds)))
                ->update(['cancelled_at' => $now, 'cancellation_reason' => 'account_deleted']);

            SocialPublicationRequest::query()->whereIn('organization_id', $organizationIds)
                ->whereIn('status', [SocialPublicationRequest::STATUS_NEW, SocialPublicationRequest::STATUS_SCHEDULED])
                ->update(['status' => SocialPublicationRequest::STATUS_CANCELLED, 'cancelled_at' => $now]);

            SubscriptionSpecialDiscount::query()->whereIn('organization_id', $organizationIds)->whereNull('revoked_at')
                ->update(['revoked_at' => $now]);
        });
    }
}
