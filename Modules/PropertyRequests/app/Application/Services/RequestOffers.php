<?php

namespace Modules\PropertyRequests\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Domain\Exceptions\PropertyRequestException;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestOffer;

/**
 * FR-REQ-05 / FR-ADM-02 AC-3 / UC-14 / UC-38: offers sent by the team and the
 * seeker's response to each.
 *
 * An offer is unique per request and listing, so re-sending the same batch
 * returns the existing offers and changes nothing (safe retry).
 */
final class RequestOffers
{
    public function __construct(
        private RequestTimeline $timeline,
        private NotificationDispatcher $notifications,
        private AnalyticsRecorder $analytics,
        private AuditRecorder $audit,
    ) {}

    /**
     * Send one or several publicly visible listings as offers with an
     * optional note. Searching → offers received; a request already in
     * offers received or viewing keeps its status.
     *
     * @param  list<string>  $listingIds
     * @return Collection<int, PropertyRequestOffer> The offers for the given listings (new and pre-existing).
     *
     * @throws PropertyRequestException
     */
    public function send(StaffUser $staff, PropertyRequest $request, array $listingIds, ?string $note, ?CarbonImmutable $now = null): Collection
    {
        $now ??= CarbonImmutable::now();
        $listingIds = array_values(array_unique($listingIds));

        return DB::transaction(function () use ($staff, $request, $listingIds, $note, $now): Collection {
            $locked = PropertyRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isAccepted()) {
                throw PropertyRequestException::offersNotAllowed();
            }

            $existing = PropertyRequestOffer::query()->where('request_id', $locked->id)->whereIn('listing_id', $listingIds)->get()->keyBy('listing_id');
            $newListingIds = array_values(array_diff($listingIds, $existing->keys()->all()));

            if ($newListingIds === []) {
                return $this->offersFor($locked, $listingIds);
            }

            $publicIds = Listing::query()->publiclyVisible($now)->whereIn('id', $newListingIds)->pluck('id')->all();
            if (count($publicIds) !== count($newListingIds)) {
                throw PropertyRequestException::listingNotOfferable();
            }

            $batchId = (string) Str::uuid();
            $created = [];
            foreach ($newListingIds as $listingId) {
                $created[] = PropertyRequestOffer::query()->create([
                    'request_id' => $locked->id,
                    'listing_id' => $listingId,
                    'batch_id' => $batchId,
                    'note' => $note,
                    'sent_by' => $staff->id,
                    'sent_at' => $now,
                ]);
            }

            $from = $locked->status;
            $isFirstOffer = $locked->first_offer_at === null;
            if ($from === PropertyRequest::STATUS_SEARCHING) {
                $locked->status = PropertyRequest::STATUS_OFFERS_RECEIVED;
            }
            if ($isFirstOffer) {
                $locked->first_offer_at = $now;
            }
            $locked->recordActivity($now);
            $locked->save();

            $offerIds = array_map(fn (PropertyRequestOffer $offer): string => $offer->id, $created);
            $this->timeline->record($locked, 'offer.sent', PropertyRequestEvent::ACTOR_STAFF, $staff->id, [
                'batch_id' => $batchId,
                'offer_ids' => $offerIds,
                'listing_ids' => $newListingIds,
                'note' => $note,
            ], $from, $locked->status, true, $now);

            foreach ($created as $offer) {
                $this->analytics->record('offer.sent', 'offer.sent:'.$offer->id, [
                    'request_id' => $locked->id,
                    'listing_id' => $offer->listing_id,
                    'sent_by' => $staff->id,
                ], $offer->id, $now);
            }

            /**
             * FR-ADM-02 AC-5: first-offer latency from the first acceptance.
             * The deduplication key keeps it to one fact per request.
             */
            if ($isFirstOffer && $locked->accepted_at !== null) {
                $this->analytics->record('request.first_offer_sent', 'request.first_offer_sent:'.$locked->id, [
                    'seconds_since_acceptance' => max(0, (int) $locked->accepted_at->diffInSeconds($now)),
                    'sent_by' => $staff->id,
                ], $locked->id, $now);
            }

            $this->notifications->toCustomer($locked->seeker_user_id, 'offer.received', [
                'request_id' => $locked->id,
                'reference' => $locked->reference,
                'count' => count($created),
                ...$this->offersNotice($locked, count($created)),
            ], 'offer.batch:'.$batchId);

            $this->audit->record('property_request.offers_sent', $staff, 'property_request', $locked->id, [
                'batch_id' => $batchId,
                'listing_ids' => $newListingIds,
            ]);

            return $this->offersFor($locked, $listingIds);
        });
    }

    /**
     * The notification card names the batch and the request the way the
     * approved notifications screen does: «وصلك عرضان جديدان على طلبك» over
     * «شقة للشراء في المزة». Missing catalog rows are left out.
     *
     * @return array{offers_ar: string, offers_en: string, summary_ar: string, summary_en: string}
     */
    private function offersNotice(PropertyRequest $request, int $count): array
    {
        $type = DB::table('catalog_property_types')->where('id', $request->property_type_id)->first(['name_ar', 'name_en']);
        $purpose = DB::table('catalog_property_purposes')->where('id', $request->purpose_id)->first(['code', 'name_ar', 'name_en']);
        $region = $request->region_id === null ? null
            : DB::table('catalog_regions')->where('id', $request->region_id)->first(['name_ar', 'name_en']);

        $summary = static function (?string $type, ?string $purpose, ?string $region, string $in, string $fallback): string {
            $text = implode(' ', array_filter([$type, $purpose], static fn (?string $part): bool => $part !== null && $part !== ''));
            if ($region !== null && $region !== '') {
                $text = trim($text.' '.$in.' '.$region);
            }

            return $text === '' ? $fallback : $text;
        };

        return [
            'offers_ar' => match (true) {
                $count === 1 => 'وصلك عرض جديد',
                $count === 2 => 'وصلك عرضان جديدان',
                $count <= 10 => 'وصلتك '.$count.' عروض جديدة',
                default => 'وصلك '.$count.' عرضًا جديدًا',
            },
            'offers_en' => $count === 1 ? '1 new offer' : $count.' new offers',
            'summary_ar' => $summary($type?->name_ar, match ($purpose?->code) {
                'sale' => 'للشراء',
                'rent' => 'للإيجار',
                default => $purpose?->name_ar,
            }, $region?->name_ar, 'في', 'طلب عقار'),
            'summary_en' => $summary($type?->name_en, match ($purpose?->code) {
                'sale' => 'to buy',
                'rent' => 'to rent',
                default => $purpose?->name_en,
            }, $region?->name_en, 'in', 'Property request'),
        ];
    }

    /**
     * The seeker's response (UC-14). "Want viewing" moves the request to
     * viewing; "not suitable" keeps its status. Either notifies the assigned
     * employee (falling back to the employee who sent the offer). Repeating
     * the same response is a no-op; changing it is refused. The reason code
     * and text are kept only with "not suitable".
     *
     * @throws PropertyRequestException
     */
    public function respond(
        User $seeker,
        string $requestId,
        string $offerId,
        string $response,
        ?string $reason,
        ?string $reasonCode = null,
        ?CarbonImmutable $now = null,
    ): PropertyRequestOffer {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($seeker, $requestId, $offerId, $response, $reason, $reasonCode, $now): PropertyRequestOffer {
            $request = PropertyRequest::query()->where('seeker_user_id', $seeker->id)->whereKey($requestId)->lockForUpdate()->firstOrFail();
            $offer = PropertyRequestOffer::query()->where('request_id', $request->id)->whereKey($offerId)->lockForUpdate()->firstOrFail();

            if ($offer->response !== null) {
                if ($offer->response === $response) {
                    return $offer;
                }
                throw PropertyRequestException::offerAlreadyAnswered();
            }
            if (! $request->isAccepted()) {
                throw PropertyRequestException::invalidTransition();
            }
            if (! $offer->isAvailable()) {
                throw PropertyRequestException::offerUnavailable();
            }

            $notSuitable = $response === PropertyRequestOffer::RESPONSE_NOT_SUITABLE;
            $offer->forceFill([
                'response' => $response,
                'response_reason_code' => $notSuitable ? $reasonCode : null,
                'response_reason' => $notSuitable ? $reason : null,
                'responded_at' => $now,
            ])->save();

            $from = $request->status;
            if ($response === PropertyRequestOffer::RESPONSE_WANT_VIEWING) {
                $request->status = PropertyRequest::STATUS_VIEWING;
            }
            $request->recordActivity($now);
            $request->save();

            $this->timeline->record($request, 'offer.responded', PropertyRequestEvent::ACTOR_SEEKER, $seeker->id, [
                'offer_id' => $offer->id,
                'listing_id' => $offer->listing_id,
                'response' => $response,
                'reason_code' => $offer->response_reason_code,
                'reason' => $offer->response_reason,
            ], $from, $request->status, true, $now);

            $this->analytics->record('offer.responded', 'offer.responded:'.$offer->id, [
                'request_id' => $request->id,
                'response' => $response,
            ], $offer->id, $now);

            $recipient = $request->assigned_staff_id ?? $offer->sent_by;
            $type = $response === PropertyRequestOffer::RESPONSE_WANT_VIEWING ? 'offer.want_viewing' : 'offer.not_suitable';
            $this->notifications->toStaff($recipient, $type, [
                'request_id' => $request->id,
                'reference' => $request->reference,
                'offer_id' => $offer->id,
                'listing_reference' => $offer->listing?->reference,
                'reason_code' => $offer->response_reason_code,
            ], 'offer.responded:'.$offer->id);

            return $offer;
        });
    }

    /**
     * @param  list<string>  $listingIds
     * @return Collection<int, PropertyRequestOffer>
     */
    private function offersFor(PropertyRequest $request, array $listingIds): Collection
    {
        return PropertyRequestOffer::query()->with('listing')
            ->where('request_id', $request->id)->whereIn('listing_id', $listingIds)
            ->orderBy('sent_at')->orderBy('id')->get();
    }
}
