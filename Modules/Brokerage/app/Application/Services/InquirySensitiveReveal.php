<?php

namespace Modules\Brokerage\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * UC-39 step 2 / BR-34: the assigned employee (or an `inquiries.view_all`
 * holder) may reveal the seeker's or the listing owner's number with a stated
 * purpose. The access record and audit entry are written in the same
 * transaction that releases the number, so no number leaves without a log.
 */
final class InquirySensitiveReveal
{
    public const PARTY_SEEKER = 'seeker';

    public const PARTY_OWNER = 'owner';

    public function __construct(private AuditRecorder $audit) {}

    public function revealSeekerPhone(StaffUser $actor, BrokerageInquiry $inquiry, string $purpose): string
    {
        $seeker = User::query()->findOrFail($inquiry->seeker_user_id);

        return $this->reveal($actor, $inquiry, $seeker, self::PARTY_SEEKER, $purpose);
    }

    public function revealOwnerPhone(StaffUser $actor, BrokerageInquiry $inquiry, string $purpose): string
    {
        $listing = Listing::query()->findOrFail($inquiry->listing_id);
        $owner = User::query()->findOrFail($listing->owner_user_id);

        return $this->reveal($actor, $inquiry, $owner, self::PARTY_OWNER, $purpose);
    }

    private function reveal(StaffUser $actor, BrokerageInquiry $inquiry, User $person, string $party, string $purpose): string
    {
        return DB::transaction(function () use ($actor, $inquiry, $person, $party, $purpose): string {
            $record = new SensitiveAccessLog;
            $record->forceFill([
                'actor_type' => $actor->getMorphClass(),
                'actor_id' => $actor->id,
                'target_type' => 'customer',
                'target_id' => $person->id,
                'field' => 'phone',
                'purpose' => $purpose,
                'request_id' => ApiResponse::requestId(request()),
                'metadata' => ['inquiry_id' => $inquiry->id, 'party' => $party],
                'occurred_at' => now(),
            ])->save();
            $this->audit->record('inquiry.'.$party.'_phone_revealed', $actor, 'brokerage_inquiry', $inquiry->id, [
                'purpose' => $purpose,
                'customer_id' => $person->id,
            ]);

            return $person->phone;
        });
    }
}
