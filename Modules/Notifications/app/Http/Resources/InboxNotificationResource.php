<?php

namespace Modules\Notifications\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Notifications\Infrastructure\Persistence\Models\InboxNotification;

/**
 * One inbox entry. `actions` lists the answers the app shows as buttons on
 * the entry itself; each key is the value the owning module's endpoint
 * accepts (the availability question posts it to the listing's availability
 * answer). Types without inline answers have none.
 *
 * @mixin InboxNotification
 */
final class InboxNotificationResource extends JsonResource
{
    /** @var array<string, list<array{key: string, label_ar: string, label_en: string}>> */
    private const ACTIONS = [
        'listing.availability_question' => [
            ['key' => 'available', 'label_ar' => 'متاح', 'label_en' => 'Available'],
            ['key' => 'sold', 'label_ar' => 'بيع', 'label_en' => 'Sold'],
            ['key' => 'rented', 'label_ar' => 'أُجّر', 'label_en' => 'Rented'],
        ],
    ];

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
            'actions' => self::ACTIONS[$notification->type] ?? [],
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at->toISOString(),
        ];
    }
}
