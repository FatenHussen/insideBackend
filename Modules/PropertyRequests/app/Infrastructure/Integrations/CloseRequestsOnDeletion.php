<?php

namespace Modules\PropertyRequests\Infrastructure\Integrations;

use App\Shared\Contracts\CustomerDeletionParticipant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\PropertyRequests\Application\Services\RequestClosure;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;

/**
 * FR-AUTH-07: a deleted account's open requests are closed (never deleted, so
 * timelines, offers and analytics keep their references). Only open requests
 * are touched, so a retried run changes nothing more.
 */
final class CloseRequestsOnDeletion implements CustomerDeletionParticipant
{
    public function __construct(private RequestClosure $closure) {}

    public function key(): string
    {
        return 'property_requests.close';
    }

    public function handle(string $userId): void
    {
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($userId, $now): void {
            $requests = PropertyRequest::query()->where('seeker_user_id', $userId)->open()->lockForUpdate()->get();
            foreach ($requests as $request) {
                $this->closure->close($request, PropertyRequest::CLOSURE_ACCOUNT_DELETED, null,
                    PropertyRequest::CLOSED_BY_SYSTEM, PropertyRequestEvent::ACTOR_SYSTEM, null, $now);
            }
        });
    }
}
