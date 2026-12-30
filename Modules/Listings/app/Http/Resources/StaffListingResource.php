<?php

namespace Modules\Listings\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;

/**
 * A listing for the dashboard. Staff see the owner account id (to reach the
 * customer record) but never the owner's phone: that needs the separately
 * logged reveal (BR-34).
 *
 * @mixin Listing
 */
final class StaffListingResource extends JsonResource
{
    private bool $detail = false;

    public function withDetail(): self
    {
        $this->detail = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Listing $listing */
        $listing = $this->resource;

        $data = [
            'id' => $listing->id,
            'reference' => $listing->reference,
            'publisher_type' => $listing->publisher_type,
            'owner_user_id' => $listing->owner_user_id,
            'organization_id' => $listing->organization_id,
            'created_by_staff_id' => $listing->created_by_staff_id,
            'status' => $listing->status,
            'is_public' => $listing->isPubliclyVisible(),
            'hidden_reasons' => $listing->hidden_reason === null ? [] : explode(',', $listing->hidden_reason),
            'archived_at' => $listing->archived_at?->toISOString(),
            'archive_reason' => $listing->archive_reason,
            'title' => $listing->title_ar,
            'price' => ['amount' => $listing->price_amount, 'currency' => $listing->price_currency],
            'property_type_id' => $listing->property_type_id,
            'purpose_id' => $listing->purpose_id,
            'region_id' => $listing->region_id,
            'neighborhood_id' => $listing->neighborhood_id,
            'pending_revision_id' => $listing->pending_revision_id,
            'featured_until' => $listing->featured_until?->toISOString(),
            'published_at' => $listing->published_at?->toISOString(),
            'availability_due_at' => $listing->availability_due_at?->toISOString(),
            'updated_at' => $listing->updated_at->toISOString(),
        ];

        if ($this->detail) {
            $data['revisions'] = ListingRevision::query()->where('listing_id', $listing->id)->orderByDesc('revision_number')->get()
                ->map(fn (ListingRevision $revision): array => [
                    'id' => $revision->id,
                    'revision_number' => $revision->revision_number,
                    'status' => $revision->status,
                    'submitted_at' => $revision->submitted_at?->toISOString(),
                    'decided_at' => $revision->decided_at?->toISOString(),
                    'decision_reason_code' => $revision->decision_reason_code,
                    'decision_note' => $revision->decision_note,
                    'payload' => (object) $revision->payload,
                    'images' => $revision->images()->get()->map(fn (ListingImage $image): array => [
                        'id' => $image->id,
                        'display_order' => $image->display_order,
                        'content_hash' => $image->content_hash,
                        'original_url' => route('api.v1.admin.listings.images.original', ['listing' => $listing->id, 'image' => $image->id]),
                    ])->values()->all(),
                ])->values()->all();
        }

        return $data;
    }
}
