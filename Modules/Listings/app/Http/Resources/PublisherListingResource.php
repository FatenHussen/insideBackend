<?php

namespace Modules\Listings\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Modules\Listings\Application\Services\ListingDisplayStatus;
use Modules\Listings\Application\Services\ListingTitleGenerator;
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
 * `display_status` is the "My listings" tab key ({@see ListingDisplayStatus}).
 * `published` carries what the card shows for approved content: price with
 * the monthly period for rent, type, purpose, place, area and rooms.
 * The review reason label is read from the moderation reason list by code;
 * Moderation depends on Listings, so the list is read by table rather than
 * through Moderation's model.
 *
 * @mixin Listing
 */
final class PublisherListingResource extends JsonResource
{
    /**
     * Catalog labels the "My listings" card shows for approved content.
     *
     * @var list<string>
     */
    public const CARD_RELATIONS = ['propertyType', 'purpose', 'region', 'neighborhood'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Listing $listing */
        $listing = $this->resource;
        $working = ListingRevision::query()->where('listing_id', $listing->id)
            ->whereIn('status', [ListingRevision::STATUS_DRAFT, ListingRevision::STATUS_SUBMITTED])
            ->orderByDesc('revision_number')->first();
        $workingImages = $working === null ? collect() : $working->images()->get();
        /**
         * «عقاراتي/مرفوض» (Figma 1:12340): a first submission that was refused
         * has neither approved content nor a working revision, so the card
         * reads its title and price from the refused revision.
         */
        $rejected = $working === null && $listing->approved_revision_id === null
            ? ListingRevision::query()->where('listing_id', $listing->id)
                ->whereIn('status', [ListingRevision::STATUS_REJECTED, ListingRevision::STATUS_CHANGES_REQUESTED])
                ->orderByDesc('revision_number')->first()
            : null;
        $question = ListingAvailabilityCheck::query()->where('listing_id', $listing->id)->whereNull('responded_at')->first();

        return [
            'id' => $listing->id,
            'reference' => $listing->reference,
            'publisher_type' => $listing->publisher_type,
            'organization_id' => $listing->organization_id,
            'status' => $listing->status,
            'display_status' => ListingDisplayStatus::of($listing),
            'is_public' => $listing->isPubliclyVisible(),
            /** «منشور · 240 مشاهدة»: public detail views, one per viewer per day. */
            'views_count' => (int) $listing->views_count,
            'has_pending_revision' => $listing->status === Listing::STATUS_PUBLISHED && $listing->pending_revision_id !== null,
            'cover_image_url' => $this->coverUrl($listing, $workingImages->first()),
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
                'reason_label' => $this->reasonLabel($listing->last_decision_reason_code),
                'note' => $listing->last_decision_note,
            ],
            'published' => $listing->approved_revision_id === null ? null : [
                'title' => $listing->title_ar,
                'title_en' => $listing->title_en,
                'price' => [
                    'amount' => $listing->price_amount,
                    'currency' => $listing->price_currency,
                    'period' => $listing->purpose?->code === 'rent' ? 'monthly' : null,
                ],
                'property_type' => $listing->propertyType === null ? null : [
                    'id' => $listing->propertyType->id, 'code' => $listing->propertyType->code,
                    'name_ar' => $listing->propertyType->name_ar, 'name_en' => $listing->propertyType->name_en,
                ],
                'purpose' => $listing->purpose === null ? null : [
                    'id' => $listing->purpose->id, 'code' => $listing->purpose->code,
                    'name_ar' => $listing->purpose->name_ar, 'name_en' => $listing->purpose->name_en,
                ],
                'region' => $listing->region === null ? null : [
                    'id' => $listing->region->id, 'name_ar' => $listing->region->name_ar, 'name_en' => $listing->region->name_en,
                ],
                'neighborhood' => $listing->neighborhood === null ? null : [
                    'id' => $listing->neighborhood->id, 'name_ar' => $listing->neighborhood->name_ar, 'name_en' => $listing->neighborhood->name_en,
                ],
                'area_sqm' => $listing->area_sqm,
                'rooms' => $listing->rooms,
                'bathrooms' => $listing->bathrooms,
                'published_at' => $listing->published_at?->toISOString(),
            ],
            'working_revision' => $working === null ? null : [
                'id' => $working->id,
                'revision_number' => $working->revision_number,
                'status' => $working->status,
                'wizard_step' => $working->wizard_step,
                'feature_on_approval' => $working->feature_on_approval,
                'suggested_title' => $this->suggestedTitle($working),
                'payload' => (object) $working->payload,
                'submitted_at' => $working->submitted_at?->toISOString(),
                'images' => $workingImages->map(fn (ListingImage $image): array => [
                    'id' => $image->id,
                    'display_order' => $image->display_order,
                    'url' => $this->imageUrl($listing, $image),
                ])->values()->all(),
            ],
            'rejected_revision' => $rejected === null ? null : [
                'id' => $rejected->id,
                'revision_number' => $rejected->revision_number,
                'status' => $rejected->status,
                'payload' => (object) $rejected->payload,
                'images' => $rejected->images()->get()->map(fn (ListingImage $image): array => [
                    'id' => $image->id,
                    'display_order' => $image->display_order,
                    'url' => $this->imageUrl($listing, $image),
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
                'days_left' => max(0, (int) ceil(CarbonImmutable::now()->diffInSeconds($question->respond_by) / 86400)),
            ],
            'availability_due_at' => $listing->availability_due_at?->toISOString(),
            'created_at' => $listing->created_at->toISOString(),
            'updated_at' => $listing->updated_at->toISOString(),
        ];
    }

    private function imageUrl(Listing $listing, ListingImage $image): string
    {
        return route('api.v1.mobile.listings.images.show', ['listing' => $listing->id, 'image' => $image->id]);
    }

    /**
     * The card image: the working revision's cover, else the approved
     * content's, else the latest revision's (a rejected first submission has
     * neither a working revision nor approved content).
     */
    private function coverUrl(Listing $listing, ?ListingImage $workingCover): ?string
    {
        $cover = $workingCover
            ?? ($listing->approved_revision_id === null ? null : $listing->images()->first())
            ?? ListingRevision::query()->where('listing_id', $listing->id)->orderByDesc('revision_number')->first()?->images()->first();

        return $cover instanceof ListingImage ? $this->imageUrl($listing, $cover) : null;
    }

    /**
     * The title submission will write when the draft has none, for the
     * wizard's review step; null once the publisher has a title.
     */
    private function suggestedTitle(ListingRevision $revision): ?string
    {
        $title = $revision->payload['title_ar'] ?? null;
        if (is_string($title) && trim($title) !== '') {
            return null;
        }

        return app(ListingTitleGenerator::class)->for($revision->payload);
    }

    /** @return array{ar: string, en: string}|null */
    private function reasonLabel(string $code): ?array
    {
        $reason = DB::table('moderation_rejection_reasons')->where('code', $code)->first(['label_ar', 'label_en']);

        return $reason === null ? null : ['ar' => (string) $reason->label_ar, 'en' => (string) $reason->label_en];
    }
}
