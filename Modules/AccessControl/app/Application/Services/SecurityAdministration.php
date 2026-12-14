<?php

namespace Modules\AccessControl\Application\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class SecurityAdministration
{
    /**
     * A write to one persistent mutex serializes all IAM authority changes.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function run(Closure $operation): mixed
    {
        return DB::transaction(function () use ($operation): mixed {
            $updated = DB::table('access_control_security_locks')
                ->where('id', '00000000-0000-4000-8000-000000000001')->increment('version');

            if ($updated !== 1) {
                throw new \RuntimeException('IAM security mutex is not initialized.');
            }

            return $operation();
        }, 3);
    }

    public function actor(StaffUser $actor): StaffUser
    {
        $fresh = StaffUser::query()->findOrFail($actor->getKey());
        abort_unless($fresh->status === 'active', 403);

        return $fresh;
    }

    /** Ends every sign-in of the account: access tokens and any pending MFA challenge. */
    public function revoke(StaffUser $staff): void
    {
        $staff->increment('auth_version');
        $staff->tokens()->delete();
    }
}
