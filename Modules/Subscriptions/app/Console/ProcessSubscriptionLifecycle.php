<?php

namespace Modules\Subscriptions\Console;

use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionExpiryNotice;

/**
 * Scheduled subscription lifecycle (BR-14, FR-OFC-04/05, FR-NTF-03): start
 * launch-day trials, expire ended subscriptions and send the 7-day, 1-day and
 * expired notices. Every step is idempotent, so the command is safe to rerun:
 * each notice is claimed once per subscription and kind before it is sent.
 */
final class ProcessSubscriptionLifecycle extends Command
{
    protected $signature = 'subscriptions:process-lifecycle';

    protected $description = 'Start due trials, expire ended subscriptions and send expiry notices.';

    public function handle(SubscriptionLifecycle $lifecycle, NotificationDispatcher $notifications): int
    {
        $now = CarbonImmutable::now();

        $started = $lifecycle->startDueScheduledSubscriptions($now);
        $expired = $lifecycle->expireDueSubscriptions($now);
        $notices = $lifecycle->claimDueExpiryNotices($now);

        foreach ($notices as $notice) {
            $this->notifyOwner($notifications, $notice['subscription_id'], 'subscription.expiring_'.$notice['notice_kind']);
        }

        // Expired notices: claimed through the same unique key as the others.
        $justExpired = Subscription::query()->where('status', Subscription::STATUS_EXPIRED)
            ->whereNotIn('id', SubscriptionExpiryNotice::query()->where('notice_kind', SubscriptionExpiryNotice::KIND_EXPIRED)->select('subscription_id'))
            ->get();
        foreach ($justExpired as $subscription) {
            try {
                SubscriptionExpiryNotice::query()->create([
                    'subscription_id' => $subscription->id,
                    'notice_kind' => SubscriptionExpiryNotice::KIND_EXPIRED,
                    'dispatched_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
            $this->notifyOwner($notifications, $subscription->id, 'subscription.expired');
        }

        $this->info(sprintf('started=%d expired=%d notices=%d', $started, $expired, count($notices) + $justExpired->count()));

        return self::SUCCESS;
    }

    private function notifyOwner(NotificationDispatcher $notifications, string $subscriptionId, string $type): void
    {
        $subscription = Subscription::query()->find($subscriptionId);
        $ownerId = $subscription === null ? null : Organization::query()->whereKey($subscription->organization_id)->value('owner_user_id');
        if (! is_string($ownerId)) {
            return;
        }

        // is_trial lets the app word a trial ending differently from a paid package.
        $notifications->toCustomer($ownerId, $type, [
            'subscription_id' => $subscriptionId,
            'ends_at' => $subscription->ends_at?->toDateString(),
            'is_trial' => $subscription->origin === Subscription::ORIGIN_TRIAL,
        ], $type.':'.$subscriptionId);
    }
}
