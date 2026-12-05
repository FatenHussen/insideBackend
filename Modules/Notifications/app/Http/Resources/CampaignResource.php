<?php

namespace Modules\Notifications\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Notifications\Application\Services\CampaignService;
use Modules\Notifications\Infrastructure\Persistence\Models\NotificationCampaign;

/** @mixin NotificationCampaign */
final class CampaignResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var NotificationCampaign $campaign */
        $campaign = $this->resource;

        return [
            'id' => $campaign->id,
            'category' => $campaign->category,
            'title' => ['ar' => $campaign->title_ar, 'en' => $campaign->title_en],
            'body' => ['ar' => $campaign->body_ar, 'en' => $campaign->body_en],
            'audience' => (object) $campaign->audience,
            'deep_link' => $campaign->deep_link === null ? null : (object) $campaign->deep_link,
            'status' => $campaign->status,
            'scheduled_at' => $campaign->scheduled_at?->toISOString(),
            'sent_at' => $campaign->sent_at?->toISOString(),
            'cancelled_at' => $campaign->cancelled_at?->toISOString(),
            'statistics' => app(CampaignService::class)->statistics($campaign),
            'created_at' => $campaign->created_at->toISOString(),
        ];
    }
}
