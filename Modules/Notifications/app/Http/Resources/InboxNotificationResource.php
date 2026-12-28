<?php

namespace Modules\Notifications\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Notifications\Domain\NotificationActions;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;

/**
 * One inbox entry. `actions` lists the answers the app shows as buttons on
 * the entry itself (see NotificationActions for what each key posts). Types
 * without inline answers have none.
 *
 * @mixin InboxNotification
 */
final class InboxNotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var InboxNotification $notification */
        $notification = $this->resource;

        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'category' => $notification->category,
            'title' => ['ar' => $notification->title_ar, 'en' => $notification->title_en],
            'body' => ['ar' => $notification->body_ar, 'en' => $notification->body_en],
            'data' => (object) $notification->data,
            'actions' => NotificationActions::for($notification->type),
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at->toISOString(),
        ];
    }
}
