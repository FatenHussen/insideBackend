<?php

namespace Modules\Notifications\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Domain\Contracts\PushGateway;
use Modules\Notifications\Domain\NotificationActions;
use Modules\Notifications\Infrastructure\Persistence\Models\DeviceToken;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Notifications\Infrastructure\Persistence\Models\NotificationDelivery;

/**
 * Sends one queued push delivery. The delivery row is claimed under a lock and
 * only a still-queued record is sent, so a retried or duplicated job never
 * pushes the same notification twice.
 */
final class DeliverPushNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public string $deliveryId) {}

    public function handle(PushGateway $gateway): void
    {
        DB::transaction(function () use ($gateway): void {
            $delivery = NotificationDelivery::query()->whereKey($this->deliveryId)->lockForUpdate()->first();
            if (! $delivery instanceof NotificationDelivery || $delivery->status !== NotificationDelivery::STATUS_QUEUED) {
                return;
            }

            $notification = InboxNotification::query()->find($delivery->notification_id);
            $devices = $notification === null ? collect() : DeviceToken::query()
                ->where('user_id', $notification->recipient_id)->whereNull('revoked_at')->get();

            if (! $notification instanceof InboxNotification || $devices->isEmpty() || ! $gateway->isConfigured()) {
                $delivery->forceFill([
                    'status' => NotificationDelivery::STATUS_SKIPPED,
                    'last_error' => $devices->isEmpty() ? 'no_registered_device' : 'provider_not_configured',
                    'completed_at' => now(),
                ])->save();

                return;
            }

            $english = User::query()->whereKey($notification->recipient_id)->value('preferred_language') === 'en';
            $actions = array_column(NotificationActions::for($notification->type), 'key');
            $result = $gateway->send(
                $devices->map(fn (DeviceToken $device): array => ['platform' => $device->platform, 'token' => $device->token])->values()->all(),
                $english ? $notification->title_en : $notification->title_ar,
                $english ? $notification->body_en : $notification->body_ar,
                [
                    'notification_id' => $notification->id,
                    'type' => $notification->type,
                    'category' => $notification->category,
                    'actions' => $actions === [] ? null : implode(',', $actions),
                ] + array_filter($notification->data, 'is_scalar'),
            );

            $delivery->forceFill([
                'attempts' => $delivery->attempts + 1,
                'status' => $result['sent'] ? NotificationDelivery::STATUS_SENT : NotificationDelivery::STATUS_FAILED,
                'provider_reference' => $result['reference'],
                'last_error' => $result['error'] === null ? null : mb_substr($result['error'], 0, 300),
                'completed_at' => now(),
            ])->save();
        });
    }
}
