<?php

namespace Modules\PropertyRequests\Application\Services;

use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestMatch;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestMatchDigest;

/**
 * BR-32 / FR-REQ-04 AC-3 / UC-53 steps 3–4: at most one new-match
 * notification per seeker per calendar day (application timezone).
 *
 * The per-day digest row is written before the matches are marked notified,
 * under a lock on the seeker's row and a unique (seeker, date) index. A second
 * run on the same day therefore skips the seeker entirely and leaves matches
 * found later that day for tomorrow's digest instead of silently marking them
 * as announced.
 */
final class MatchDigest
{
    public function __construct(private NotificationDispatcher $notifications) {}

    /** @return int Number of seekers notified. */
    public function send(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $date = $now->toDateString();
        $sent = 0;

        $seekerIds = $this->pendingMatches($now)
            ->join('property_requests', 'property_requests.id', '=', 'property_request_matches.request_id')
            ->distinct()
            ->pluck('property_requests.seeker_user_id')
            ->all();

        foreach ($seekerIds as $seekerId) {
            try {
                $notified = DB::transaction(function () use ($seekerId, $date, $now): bool {
                    User::query()->whereKey($seekerId)->lockForUpdate()->first();
                    if (PropertyRequestMatchDigest::query()->where('seeker_user_id', $seekerId)->whereDate('digest_date', $date)->exists()) {
                        return false;
                    }

                    $matches = $this->pendingMatches($now)
                        ->whereHas('request', fn (Builder $request) => $request->where('seeker_user_id', $seekerId))
                        ->get(['property_request_matches.id', 'property_request_matches.request_id', 'property_request_matches.listing_id']);
                    if ($matches->isEmpty()) {
                        return false;
                    }
                    $matchIds = $matches->modelKeys();

                    PropertyRequestMatchDigest::query()->create([
                        'seeker_user_id' => $seekerId,
                        'digest_date' => $date,
                        'matches_count' => count($matchIds),
                        'sent_at' => $now,
                    ]);
                    PropertyRequestMatch::query()->whereKey($matchIds)->update(['notified_at' => $now, 'updated_at' => $now]);

                    $requestIds = $matches->pluck('request_id')->unique()->sort()->values()->all();
                    $this->notifications->toCustomer((string) $seekerId, 'request.matches_digest',
                        ['count' => count($matchIds)]
                        + $this->headline($matches->pluck('listing_id')->unique()->count(), count($requestIds) > 1)
                        + $this->requestLinks($requestIds),
                        'request.matches_digest:'.$seekerId.':'.$date);

                    return true;
                });
            } catch (UniqueConstraintViolationException) {
                // A concurrent run already sent today's digest to this seeker.
                $notified = false;
            }
            if ($notified) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * The approved notification screen's line, "3 عقارات جديدة تطابق طلبك",
     * with the Arabic number agreement for one, two, three to ten and more.
     *
     * @return array{matches_ar: string, matches_en: string}
     */
    private function headline(int $listings, bool $severalRequests): array
    {
        $requestsAr = $severalRequests ? 'طلباتك' : 'طلبك';
        $requestsEn = $severalRequests ? 'your requests' : 'your request';

        $arabic = match (true) {
            $listings === 1 => 'عقار جديد يطابق '.$requestsAr,
            $listings === 2 => 'عقاران جديدان يطابقان '.$requestsAr,
            $listings <= 10 => $listings.' عقارات جديدة تطابق '.$requestsAr,
            default => $listings.' عقارًا جديدًا يطابق '.$requestsAr,
        };

        return [
            'matches_ar' => $arabic,
            'matches_en' => $listings === 1 ? '1 new property matches '.$requestsEn : $listings.' new properties match '.$requestsEn,
        ];
    }

    /**
     * Where the digest opens: every request it covers, and the request itself
     * (with its reference) when it covers exactly one.
     *
     * @param  list<string>  $requestIds
     * @return array{request_ids: list<string>, request_id?: string, reference?: string}
     */
    private function requestLinks(array $requestIds): array
    {
        $links = ['request_ids' => $requestIds];
        if (count($requestIds) === 1) {
            $links['request_id'] = $requestIds[0];
            $links['reference'] = (string) PropertyRequest::query()->whereKey($requestIds[0])->value('reference');
        }

        return $links;
    }

    /**
     * Active, not yet announced matches of accepted open requests whose
     * listing is still public.
     *
     * @return Builder<PropertyRequestMatch>
     */
    private function pendingMatches(CarbonImmutable $now): Builder
    {
        return PropertyRequestMatch::query()
            ->whereNull('property_request_matches.removed_at')
            ->whereNull('property_request_matches.notified_at')
            ->whereHas('request', fn (Builder $request) => $request->whereIn('status', PropertyRequest::ACCEPTED_STATUSES))
            ->whereHas('listing', fn (Builder $listing) => $listing->publiclyVisible($now));
    }
}
