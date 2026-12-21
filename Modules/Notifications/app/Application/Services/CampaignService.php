<?php

namespace Modules\Notifications\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Notifications\Domain\Contracts\CampaignAudienceSource;
use Modules\Notifications\Domain\Exceptions\NotificationException;
use Modules\Notifications\Infrastructure\Persistence\Models\CampaignRecipient;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Notifications\Infrastructure\Persistence\Models\NotificationCampaign;

/**
 * FR-ADM-09 targeted notifications.
 *
 * The audience is resolved twice: once for the preview count (AC-1) and again
 * at send time, so a customer who switched marketing off after the preview is
 * still excluded (AC-2). Recipients are unique per campaign, so a resumed or
 * repeated dispatch never notifies the same customer twice.
 *
 * @phpstan-type Audience array{account_types?: list<string>, region_ids?: list<string>, purpose_ids?: list<string>, property_type_ids?: list<string>, languages?: list<string>}
 */
final class CampaignService
{
    public function __construct(private Container $container, private DatabaseNotificationDispatcher $dispatcher) {}

    /** @param Audience $audience */
    public function previewCount(array $audience, string $category): int
    {
        return $this->audienceQuery($audience, $category)->count();
    }

    public function schedule(NotificationCampaign $campaign, StaffUser $staff, ?CarbonImmutable $at = null): NotificationCampaign
    {
        return DB::transaction(function () use ($campaign, $staff, $at): NotificationCampaign {
            $locked = NotificationCampaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== NotificationCampaign::STATUS_DRAFT) {
                throw NotificationException::campaignNotDraft();
            }
            $locked->forceFill([
                'status' => NotificationCampaign::STATUS_SCHEDULED,
                'scheduled_at' => $at ?? CarbonImmutable::now(),
                'sent_by' => $staff->id,
            ])->save();

            return $locked;
        });
    }

    public function cancel(NotificationCampaign $campaign): NotificationCampaign
    {
        return DB::transaction(function () use ($campaign): NotificationCampaign {
            $locked = NotificationCampaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [NotificationCampaign::STATUS_DRAFT, NotificationCampaign::STATUS_SCHEDULED], true)) {
                throw NotificationException::campaignNotCancellable();
            }
            $locked->forceFill(['status' => NotificationCampaign::STATUS_CANCELLED, 'cancelled_at' => CarbonImmutable::now()])->save();

            return $locked;
        });
    }

    /**
     * Send every scheduled campaign whose time has come. A campaign left in
     * `sending` by an interrupted run is resumed; the unique recipient row
     * skips customers already notified.
     */
    public function dispatchDue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sent = 0;

        $due = NotificationCampaign::query()
            ->where(function ($query) use ($now): void {
                $query->where('status', NotificationCampaign::STATUS_SCHEDULED)->where('scheduled_at', '<=', $now);
            })
            ->orWhere('status', NotificationCampaign::STATUS_SENDING)
            ->orderBy('scheduled_at')->get();

        foreach ($due as $campaign) {
            if ($this->dispatch($campaign, $now)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Send one campaign now, as the immediate "send" action does: other due
     * campaigns stay with the scheduled run, so the request only carries the
     * audience of the campaign it sends. Returns false when the campaign was
     * no longer waiting to be sent.
     */
    public function dispatch(NotificationCampaign $campaign, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $claimed = DB::transaction(function () use ($campaign, $now): bool {
            $locked = NotificationCampaign::query()->whereKey($campaign->id)->lockForUpdate()->first();
            if (! $locked instanceof NotificationCampaign || ! in_array($locked->status, [NotificationCampaign::STATUS_SCHEDULED, NotificationCampaign::STATUS_SENDING], true)) {
                return false;
            }
            $locked->forceFill(['status' => NotificationCampaign::STATUS_SENDING, 'dispatch_started_at' => $locked->dispatch_started_at ?? $now])->save();

            return true;
        });
        if (! $claimed) {
            return false;
        }

        $this->sendTo($campaign->refresh(), $now);

        return true;
    }

    /**
     * Recipients are the customers resolved at send time; a recipient is
     * skipped when the delivery-time checks refuse them (marketing opt-out or
     * an account that is no longer active), so only delivered ones got the
     * notification.
     *
     * @return array{recipients: int, delivered: int, skipped: int, opened: int}
     */
    public function statistics(NotificationCampaign $campaign): array
    {
        $recipients = CampaignRecipient::query()->where('campaign_id', $campaign->id);
        $resolved = (clone $recipients)->count();
        $delivered = (clone $recipients)->whereNotNull('notification_id')->count();
        $opened = InboxNotification::query()->where('campaign_id', $campaign->id)->whereNotNull('read_at')->count();

        return ['recipients' => $resolved, 'delivered' => $delivered, 'skipped' => $resolved - $delivered, 'opened' => $opened];
    }

    private function sendTo(NotificationCampaign $campaign, CarbonImmutable $now): void
    {
        /** @var Audience $audience */
        $audience = $campaign->audience;
        $content = [
            'category' => $campaign->category,
            'screen' => (string) ($campaign->deep_link['screen'] ?? 'notifications'),
            'title_ar' => $campaign->title_ar, 'title_en' => $campaign->title_en,
            'body_ar' => $campaign->body_ar, 'body_en' => $campaign->body_en,
        ];
        $data = array_filter(['campaign_id' => $campaign->id, 'target_id' => $campaign->deep_link['target_id'] ?? null], fn ($value): bool => $value !== null);

        $this->audienceQuery($audience, $campaign->category)
            ->whereNotIn('id', CampaignRecipient::query()->where('campaign_id', $campaign->id)->select('user_id')->toBase())
            ->orderBy('id')
            ->chunk(500, function ($users) use ($campaign, $content, $data, $now): void {
                foreach ($users as $user) {
                    $userId = (string) $user->id;
                    $notification = $this->dispatcher->deliverContent($userId, 'campaign', $content, $data, 'campaign:'.$campaign->id, $campaign->id);
                    // A resumed dispatch finds the notification an interrupted run already created.
                    $notificationId = $notification->id ?? InboxNotification::query()->where('campaign_id', $campaign->id)
                        ->where('recipient_type', InboxNotification::RECIPIENT_CUSTOMER)->where('recipient_id', $userId)->value('id');
                    CampaignRecipient::query()->insertOrIgnore([
                        'id' => (string) str()->uuid(),
                        'campaign_id' => $campaign->id,
                        'user_id' => $userId,
                        'notification_id' => $notificationId,
                        'delivered_at' => $now,
                    ]);
                }
            });

        $campaign->forceFill([
            'status' => NotificationCampaign::STATUS_SENT,
            'sent_at' => $now,
            'recipients_count' => CampaignRecipient::query()->where('campaign_id', $campaign->id)->whereNotNull('notification_id')->count(),
        ])->save();
    }

    /** @param Audience $audience */
    private function audienceQuery(array $audience, string $category): Builder
    {
        $query = DB::table('identity_users')->select('id')->where('status', 'active');

        if ($category === InboxNotification::CATEGORY_MARKETING) {
            $query->where('marketing_opt_in', true);
        }

        if (! empty($audience['languages'])) {
            $query->whereIn('preferred_language', $audience['languages']);
        }

        if (! empty($audience['account_types'])) {
            $query->where(function (Builder $types) use ($audience): void {
                foreach ($audience['account_types'] as $type) {
                    if ($type === 'office') {
                        // An office account is an owner of a verified, active office.
                        $types->orWhereIn('id', DB::table('organizations')->select('owner_user_id')
                            ->where('verification_status', 'verified')->where('account_status', 'active'));

                        continue;
                    }
                    $types->orWhere('requested_account_types', 'like', '%"'.addcslashes($type, '%_\\').'"%');
                }
            });
        }

        $interest = array_filter([
            'region_ids' => $audience['region_ids'] ?? [],
            'purpose_ids' => $audience['purpose_ids'] ?? [],
            'property_type_ids' => $audience['property_type_ids'] ?? [],
        ]);

        if ($interest !== []) {
            $subqueries = [];
            foreach ($this->container->tagged('inside.campaign_audience_sources') as $source) {
                if ($source instanceof CampaignAudienceSource && ($subquery = $source->userIdsMatching($interest)) !== null) {
                    $subqueries[] = $subquery;
                }
            }

            if ($subqueries === []) {
                // No module can resolve this interest: target nobody rather than everybody.
                $query->whereRaw('1 = 0');
            } else {
                $union = array_shift($subqueries);
                foreach ($subqueries as $subquery) {
                    $union->union($subquery);
                }
                $query->whereIn('id', DB::query()->fromSub($union, 'interested')->select('user_id'));
            }
        }

        return $query;
    }
}
