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

                    $matchIds = $this->pendingMatches($now)
                        ->whereHas('request', fn (Builder $request) => $request->where('seeker_user_id', $seekerId))
                        ->pluck('property_request_matches.id')
                        ->all();
                    if ($matchIds === []) {
                        return false;
                    }

                    PropertyRequestMatchDigest::query()->create([
                        'seeker_user_id' => $seekerId,
                        'digest_date' => $date,
                        'matches_count' => count($matchIds),
                        'sent_at' => $now,
                    ]);
                    PropertyRequestMatch::query()->whereKey($matchIds)->update(['notified_at' => $now, 'updated_at' => $now]);

                    $this->notifications->toCustomer((string) $seekerId, 'request.matches_digest', [
                        'count' => count($matchIds),
                    ], 'request.matches_digest:'.$seekerId.':'.$date);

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
