<?php

namespace Modules\Brokerage\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Brokerage\Domain\Exceptions\InquiryException;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiryActivity;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * FR-SRCH-06 / UC-09: a signed-in seeker contacts the INSIDE team about an
 * owner listing, which records an inquiry (seeker, listing, time, channel)
 * without exposing anything about the owner.
 *
 * UC-09 A2: a repeated contact by the same seeker on the same listing while an
 * inquiry is still open is attached to that inquiry as a recontact instead of
 * opening a second one. The unique `open_key` makes this safe under concurrent
 * taps: the losing insert retries and lands as a recontact.
 *
 * A new inquiry goes to a follow-up staff member when automatic distribution
 * is switched on (InquiryAutoAssignment); otherwise it waits unassigned.
 */
final class InquiryIntake
{
    public function __construct(
        private AuditRecorder $audit,
        private AnalyticsRecorder $analytics,
        private NotificationDispatcher $notifications,
        private InquiryAutoAssignment $autoAssignment,
    ) {}

    /**
     * @return array{inquiry: BrokerageInquiry, recontact: bool}
     */
    public function contact(User $seeker, string $listingId, string $channel, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $listing = Listing::query()->publiclyVisible($now)->whereKey($listingId)->firstOrFail();
        if ($listing->publisher_type !== Listing::PUBLISHER_OWNER) {
            throw InquiryException::listingNotBrokered();
        }
        if ($listing->owner_user_id === $seeker->id) {
            throw InquiryException::ownListing();
        }

        try {
            $result = $this->attempt($seeker, $listing, $channel, $now);
        } catch (UniqueConstraintViolationException) {
            try {
                $result = $this->attempt($seeker, $listing, $channel, $now);
            } catch (UniqueConstraintViolationException) {
                throw InquiryException::inquiryNotRecorded();
            }
        }

        $inquiry = $result['inquiry'];
        if ($result['recontact']) {
            if ($inquiry->assigned_staff_id !== null) {
                $this->notifications->toStaff($inquiry->assigned_staff_id, 'inquiry.recontacted', [
                    'inquiry_id' => $inquiry->id,
                    'listing_reference' => $inquiry->listing_reference,
                    'channel' => $channel,
                ], 'inquiry.recontacted:'.$result['activity']->id);
            }
        } else {
            $this->audit->record('inquiry.created', $seeker, 'brokerage_inquiry', $inquiry->id, [
                'listing_id' => $listing->id,
                'channel' => $channel,
            ]);
            $this->analytics->record('inquiry.created', 'inquiry:'.$inquiry->id, [
                'channel' => $channel,
                'listing_id' => $listing->id,
            ], $inquiry->id, $now);
            $this->notifications->toCustomer($seeker->id, 'inquiry.received', [
                'inquiry_id' => $inquiry->id,
                'listing_reference' => $inquiry->listing_reference,
            ], 'inquiry.received:'.$inquiry->id);
            $this->autoAssignment->assignNew($inquiry, $now);
        }

        return ['inquiry' => $inquiry, 'recontact' => $result['recontact']];
    }

    /**
     * @return array{inquiry: BrokerageInquiry, recontact: bool, activity: BrokerageInquiryActivity}
     */
    private function attempt(User $seeker, Listing $listing, string $channel, CarbonImmutable $now): array
    {
        return DB::transaction(function () use ($seeker, $listing, $channel, $now): array {
            $openKey = BrokerageInquiry::openKeyFor($seeker->id, $listing->id);

            $existing = BrokerageInquiry::query()->where('open_key', $openKey)->lockForUpdate()->first();
            if ($existing instanceof BrokerageInquiry) {
                $existing->forceFill([
                    'contact_count' => $existing->contact_count + 1,
                    'last_contacted_at' => $now,
                ])->save();
                $activity = BrokerageInquiryActivity::record($existing, BrokerageInquiryActivity::TYPE_RECONTACT,
                    BrokerageInquiryActivity::ACTOR_CUSTOMER, $seeker->id, ['channel' => $channel], $now);

                return ['inquiry' => $existing, 'recontact' => true, 'activity' => $activity];
            }

            $inquiry = new BrokerageInquiry;
            $inquiry->forceFill([
                'seeker_user_id' => $seeker->id,
                'listing_id' => $listing->id,
                'listing_reference' => $listing->reference,
                'channel' => $channel,
                'stage' => BrokerageInquiry::STAGE_NEW,
                'open_key' => $openKey,
                'contact_count' => 1,
                'last_contacted_at' => $now,
                'stage_changed_at' => $now,
            ]);
            $inquiry->save();
            $activity = BrokerageInquiryActivity::record($inquiry, BrokerageInquiryActivity::TYPE_CREATED,
                BrokerageInquiryActivity::ACTOR_CUSTOMER, $seeker->id,
                ['channel' => $channel, 'to_stage' => BrokerageInquiry::STAGE_NEW], $now);

            return ['inquiry' => $inquiry, 'recontact' => false, 'activity' => $activity];
        });
    }
}
