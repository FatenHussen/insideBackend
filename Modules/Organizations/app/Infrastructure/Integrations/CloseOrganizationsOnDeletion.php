<?php

namespace Modules\Organizations\Infrastructure\Integrations;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\CustomerDeletionParticipant;
use Illuminate\Support\Facades\DB;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * FR-AUTH-07: an office whose owner deleted the account leaves the public
 * pages, search and promotions at once. It is suspended, not deleted, so
 * deals, commissions and payments keep their references; its verification
 * history stays as it was. Running it again changes nothing.
 */
final class CloseOrganizationsOnDeletion implements CustomerDeletionParticipant
{
    public function __construct(private AuditRecorder $audit) {}

    public function key(): string
    {
        return 'organizations.close_owned';
    }

    public function handle(string $userId): void
    {
        $closed = DB::transaction(function () use ($userId): array {
            $organizations = Organization::query()->where('owner_user_id', $userId)
                ->where('account_status', 'active')->lockForUpdate()->get();
            foreach ($organizations as $organization) {
                $organization->forceFill(['account_status' => 'suspended'])->save();
            }

            return $organizations->modelKeys();
        });

        foreach ($closed as $organizationId) {
            $this->audit->record('organization.closed_by_account_deletion', null, 'organization', (string) $organizationId,
                [], ['account_status' => 'active'], ['account_status' => 'suspended']);
        }
    }
}
