<?php

namespace Modules\Identity\Infrastructure\Integrations;

use Illuminate\Support\Facades\DB;

/**
 * The organization a customer owns, for the account payload. Signing up as an
 * office, developer or investment company (screens 07–09) creates the
 * organization without asking for a personal name, so onboarding is complete
 * once either exists. Identity does not depend on the Organizations module, so
 * the table is read by name; each customer owns at most one organization
 * (unique owner_user_id).
 *
 * @phpstan-type OwnedOrganization array{id: string, verification_status: string, account_status: string}
 */
final class OrganizationDirectory
{
    /** @return OwnedOrganization|null */
    public function ownedBy(string $userId): ?array
    {
        $row = DB::table('organizations')->where('owner_user_id', $userId)
            ->first(['id', 'verification_status', 'account_status']);

        return $row === null ? null : [
            'id' => (string) $row->id,
            'verification_status' => (string) $row->verification_status,
            'account_status' => (string) $row->account_status,
        ];
    }
}
