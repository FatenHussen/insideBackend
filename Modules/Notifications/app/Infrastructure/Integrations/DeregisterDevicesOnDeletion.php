<?php

namespace Modules\Notifications\Infrastructure\Integrations;

use App\Shared\Contracts\CustomerDeletionParticipant;
use Modules\Notifications\Infrastructure\Persistence\Models\DeviceToken;

/** FR-AUTH-07: a deleted account receives no further push notifications. */
final class DeregisterDevicesOnDeletion implements CustomerDeletionParticipant
{
    public function key(): string
    {
        return 'notifications.deregister';
    }

    public function handle(string $userId): void
    {
        DeviceToken::query()->where('user_id', $userId)->delete();
    }
}
