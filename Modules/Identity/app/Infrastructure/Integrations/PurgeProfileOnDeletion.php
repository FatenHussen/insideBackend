<?php

namespace Modules\Identity\Infrastructure\Integrations;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\DeferredCustomerDeletionParticipant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * The retention step of an account deletion (FR-AUTH-07, GAP-014): once the
 * retention period has passed, the profile's personal data — name, email,
 * picture and home region — is erased. The phone has its own release step,
 * and the account row stays so audit and financial records keep their link.
 */
final class PurgeProfileOnDeletion implements DeferredCustomerDeletionParticipant
{
    public function __construct(private AuditRecorder $audit) {}

    public function key(): string
    {
        return 'privacy_policy.retention';
    }

    public function isDue(string $userId, CarbonImmutable $confirmedAt): bool
    {
        $days = max(0, (int) config('identity.deleted_profile_retention_days'));

        return $confirmedAt->addDays($days)->lessThanOrEqualTo(CarbonImmutable::now());
    }

    public function handle(string $userId): void
    {
        $imagePath = DB::transaction(function () use ($userId): ?string {
            $user = User::query()->whereKey($userId)->lockForUpdate()->first();
            if (! $user instanceof User || $user->status !== 'deletion_pending') {
                return null;
            }
            $path = $user->profile_image_path;
            $user->forceFill([
                'display_name' => null,
                'email' => null,
                'profile_image_path' => null,
                'home_region_id' => null,
                'marketing_opt_in' => false,
            ])->save();
            $this->audit->record('customer.profile_purged', null, 'customer', $user->id);

            return $path;
        });

        if (is_string($imagePath) && $imagePath !== '') {
            Storage::disk('local')->delete($imagePath);
        }
    }
}
