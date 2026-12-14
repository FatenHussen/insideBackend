<?php

namespace Modules\Listings\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAvailabilityCheck;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;

/**
 * A listing as its own publisher sees it: lifecycle, visibility and archive
 * state, the approved content, the draft or pending revision, the last review
 * reason (FR-LST-04), the featuring window (FR-LST-09 AC-1) and any open
 * availability question (FR-LST-06).
 *
 * @mixin Listing
 */
final class PublisherListingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Listing $listing */
        $listing = $this->resource;
        $working = ListingRevision::query()->where('listing_id', $listing->id)
            ->whereIn('status', [ListingRevision::STATUS_DRAFT, ListingRevision::STATUS_SUBMITTED])
            ->orderByDesc('revision_number')->first();
        $question = ListingAvailabilityCheck::query()->where('listing_id', $listing->id)->whereNull('responded_at')->first();

        return [
            'id' => $listing->id,
            'reference' => $listing->reference,
            'publisher_type' => $listing->publisher_type,
            'organization_id' => $listing->organization_id,
            'status' => $listing->status,
            'is_public' => $listing->isPubliclyVisible(),
            'hidden' => $listing->hidden_at === null ? null : [
                'since' => $listing->hidden_at->toISOString(),
                'reasons' => explode(',', (string) $listing->hidden_reason),
            ],
            'archived' => $listing->archived_at === null ? null : [
                'at' => $listing->archived_at->toISOString(),
                'reason' => $listing->archive_reason,
            ],
            'last_review' => $listing->last_decision_reason_code === null ? null : [
                'reason_code' => $listing->last_decision_reason_code,
                'note' => $listing->last_decision_note,
            ],
            'published' => $listing->approved_revision_id === null ? null : [
                'title' => $listing->title_ar,
                'title_en' => $listing->title_en,
                'price' => ['amount' => $listing->price_amount, 'currency' => $listing->price_currency],
                'published_at' => $listing->published_at?->toISOString(),
            ],
            'working_revision' => $working === null ? null : [
                'id' => $working->id,
                'revision_number' => $working->revision_number,
                'status' => $working->status,
                'payload' => (object) $working->payload,
                'submitted_at' => $working->submitted_at?->toISOString(),
                'images' => $working->images()->get()->map(fn (ListingImage $image): array => [
                    'id' => $image->id,
                    'display_order' => $image->display_order,
                    'url' => route('api.v1.mobile.listings.images.show', ['listing' => $listing->id, 'image' => $image->id]),
                ])->values()->all(),
            ],
            'featuring' => $listing->featured_until === null ? null : [
                'starts_at' => $listing->featured_from?->toISOString(),
                'ends_at' => $listing->featured_until->toISOString(),
                'is_active' => $listing->isFeatured(),
            ],
            'availability_question' => $question === null ? null : [
                'id' => $question->id,
                'asked_at' => $question->asked_at->toISOString(),
                'respond_by' => $question->respond_by->toISOString(),
            ],
            'availability_due_at' => $listing->availability_due_at?->toISOString(),
            'created_at' => $listing->created_at->toISOString(),
            'updated_at' => $listing->updated_at->toISOString(),
        ];
    }
}
