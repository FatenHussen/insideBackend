<?php

namespace Modules\Identity\Console;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * After the cooling period a deleted account's original phone is rewritten
 * so the same number can register again. Other deletion steps may still be
 * pending (GAP-014); releasing the phone does not mark deletion complete.
 */
final class ReleaseDeletedCustomerPhones extends Command
{
    protected $signature = 'identity:release-deleted-phones';

    protected $description = 'Free phones of deleted customer accounts after the configured cooling period.';

    public function handle(AuditRecorder $audit): int
    {
        $days = (int) config('identity.deleted_phone_reuse_days');
        if ($days < 1) {
            $this->info('Deleted-phone reuse is disabled.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $released = 0;
        // Only numbers still held: the hourly run does not rescan every account ever deleted.
        $userIds = DB::table('account_deletion_requests')
            ->join('identity_users', 'identity_users.id', '=', 'account_deletion_requests.user_id')
            ->where('account_deletion_requests.confirmed_at', '<=', $cutoff)
            ->where('identity_users.status', 'deletion_pending')
            ->whereNull('identity_users.phone_released_at')
            ->orderBy('account_deletion_requests.confirmed_at')
            ->pluck('account_deletion_requests.user_id');

        foreach ($userIds as $userId) {
            $changed = DB::transaction(function () use ($userId, $audit): bool {
                $user = User::query()->whereKey($userId)->lockForUpdate()->first();
                if (! $user instanceof User || $user->status !== 'deletion_pending' || $user->phone_released_at !== null) {
                    return false;
                }
                $user->forceFill([
                    'phone' => 'deleted:'.$user->id,
                    'phone_released_at' => now(),
                ])->save();
                $audit->record('customer.phone_released', null, 'customer', $user->id);

                return true;
            });
            if ($changed) {
                $released++;
            }
        }

        $this->info('Deleted phones released: '.$released);

        return self::SUCCESS;
    }
}
