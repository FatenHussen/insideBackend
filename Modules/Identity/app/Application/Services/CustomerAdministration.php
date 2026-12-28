<?php

namespace Modules\Identity\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\CustomerSuspensionParticipant;
use App\Shared\Http\ApiResponse;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;
use Modules\Identity\Domain\Exceptions\CustomerAccountException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * Staff-side customer support operations (FR-ADM-15 AC-2, UC-52) and the
 * separately logged phone reveal (FR-ADM-12 AC-2, BR-34).
 */
final class CustomerAdministration
{
    public function __construct(private AuditRecorder $audit) {}

    /**
     * Suspends an active customer and ends every mobile session at once, so a
     * suspended account cannot keep acting on a token issued before the change.
     */
    public function suspend(StaffUser $actor, User $customer, string $reason, ?string $publicReason = null): User
    {
        return DB::transaction(function () use ($actor, $customer, $reason, $publicReason): User {
            $locked = User::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                throw CustomerAccountException::notActive();
            }

            $locked->forceFill([
                'status' => 'suspended',
                'suspended_at' => now(),
                'suspension_user_message' => $publicReason,
            ])->save();
            $locked->tokens()->delete();
            DB::table('user_devices')->where('user_id', $locked->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'token_id' => null, 'updated_at' => now()]);
            $this->audit->record('customer.suspended', $actor, 'customer', $locked->id,
                ['reason' => $reason], ['status' => 'active'], ['status' => 'suspended']);
            // e.g. Listings hides the customer's own listings in the same transaction.
            foreach ($this->suspensionParticipants() as $participant) {
                $participant->customerSuspended($locked->id);
            }

            return $locked;
        });
    }

    /**
     * Reactivates a suspended customer. An account in deletion is never
     * restored: FR-AUTH-07 makes deletion irreversible.
     */
    public function reactivate(StaffUser $actor, User $customer, string $reason): User
    {
        return DB::transaction(function () use ($actor, $customer, $reason): User {
            $locked = User::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'suspended') {
                throw CustomerAccountException::notSuspended();
            }

            $locked->forceFill(['status' => 'active', 'suspended_at' => null, 'suspension_user_message' => null])->save();
            $this->audit->record('customer.reactivated', $actor, 'customer', $locked->id,
                ['reason' => $reason], ['status' => 'suspended'], ['status' => 'active']);
            foreach ($this->suspensionParticipants() as $participant) {
                $participant->customerReactivated($locked->id);
            }

            return $locked;
        });
    }

    /**
     * Releases the full phone number only after the access record is written
     * in the same transaction, so a number is never shown without a log entry.
     */
    public function revealPhone(StaffUser $actor, User $customer, string $purpose): string
    {
        return DB::transaction(function () use ($actor, $customer, $purpose): string {
            $record = new SensitiveAccessLog;
            $record->forceFill([
                'actor_type' => $actor->getMorphClass(),
                'actor_id' => $actor->id,
                'target_type' => 'customer',
                'target_id' => $customer->id,
                'field' => 'phone',
                'purpose' => $purpose,
                'request_id' => ApiResponse::requestId(request()),
                'metadata' => [],
                'occurred_at' => now(),
            ])->save();
            $this->audit->record('customer.phone_revealed', $actor, 'customer', $customer->id, ['purpose' => $purpose]);

            return $customer->phone;
        });
    }

    /** @return iterable<CustomerSuspensionParticipant> */
    private function suspensionParticipants(): iterable
    {
        /** @var iterable<CustomerSuspensionParticipant> $participants */
        $participants = app()->tagged('inside.customer_suspension_participants');

        return $participants;
    }
}
