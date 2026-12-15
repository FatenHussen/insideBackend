<?php

namespace Modules\Notifications\Application\Services;

use App\Shared\Contracts\NotificationDispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;
use Modules\Notifications\Infrastructure\Persistence\Models\NotificationDelivery;
use Modules\Notifications\Jobs\DeliverPushNotification;

/**
 * Stores a rendered notification in the recipient's inbox and queues its push
 * delivery. Marketing notifications respect the customer's opt-out at send
 * time (FR-NTF-06); operational ones cannot be switched off.
 *
 * @phpstan-import-type Template from NotificationTemplates
 */
final class DatabaseNotificationDispatcher implements NotificationDispatcher
{
    public function __construct(private NotificationTemplates $templates) {}

    /**
     * A list value (such as the request ids a digest covers) is stored for
     * deep linking; it is never a template placeholder or a push field.
     *
     * @param  array<string, scalar|list<scalar>|null>  $data
     */
    public function toCustomer(string $userId, string $type, array $data = [], ?string $dedupeKey = null): void
    {
        $this->deliver(InboxNotification::RECIPIENT_CUSTOMER, $userId, $type, $this->templates->render($type, $data), $data, $dedupeKey);
    }

    /** @param  array<string, scalar|list<scalar>|null>  $data */
    public function toStaff(string $staffId, string $type, array $data = [], ?string $dedupeKey = null): void
    {
        $this->deliver(InboxNotification::RECIPIENT_STAFF, $staffId, $type, $this->templates->render($type, $data), $data, $dedupeKey);
    }

    /**
     * Deliver explicit content (a campaign) rather than a registered template.
     *
     * @param  Template  $content
     * @param  array<string, scalar|null>  $data
     */
    public function deliverContent(string $userId, string $type, array $content, array $data, string $dedupeKey, ?string $campaignId = null): ?InboxNotification
    {
        return $this->deliver(InboxNotification::RECIPIENT_CUSTOMER, $userId, $type, $content, $data, $dedupeKey, $campaignId);
    }

    /**
     * @param  Template  $content
     * @param  array<string, scalar|list<scalar>|null>  $data
     */
    private function deliver(string $recipientType, string $recipientId, string $type, array $content, array $data, ?string $dedupeKey, ?string $campaignId = null): ?InboxNotification
    {
        if ($recipientType === InboxNotification::RECIPIENT_CUSTOMER && $content['category'] === InboxNotification::CATEGORY_MARKETING) {
            $user = User::query()->find($recipientId);
            if (! $user instanceof User || ! $user->marketing_opt_in || $user->status !== 'active') {
                return null;
            }
        }

        $hash = $dedupeKey === null ? null : hash('sha256', $recipientType.'|'.$recipientId.'|'.$dedupeKey);
        if ($hash !== null && InboxNotification::query()->where('dedupe_hash', $hash)->exists()) {
            return null;
        }

        try {
            $notification = InboxNotification::query()->create([
                'recipient_type' => $recipientType,
                'recipient_id' => $recipientId,
                'type' => $type,
                'category' => $content['category'],
                'title_ar' => mb_substr($content['title_ar'], 0, 200),
                'title_en' => mb_substr($content['title_en'], 0, 200),
                'body_ar' => mb_substr($content['body_ar'], 0, 1000),
                'body_en' => mb_substr($content['body_en'], 0, 1000),
                'data' => ['screen' => $content['screen']] + $data,
                'dedupe_hash' => $hash,
                'campaign_id' => $campaignId,
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent retry with the same key won the insert.
            return null;
        }

        if ($recipientType === InboxNotification::RECIPIENT_CUSTOMER) {
            $delivery = NotificationDelivery::query()->create([
                'notification_id' => $notification->id,
                'channel' => NotificationDelivery::CHANNEL_PUSH,
                'status' => NotificationDelivery::STATUS_QUEUED,
            ]);
            DeliverPushNotification::dispatch($delivery->id)->afterCommit();
        }

        return $notification;
    }
}
