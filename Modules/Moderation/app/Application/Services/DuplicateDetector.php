<?php

namespace Modules\Moderation\Application\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Modules\Moderation\Infrastructure\Persistence\Models\DuplicateCandidate;

/**
 * FR-LST-10: scores a submitted revision against other live listings.
 *
 * Signals (AC-1): identical images, same neighborhood (or region) and type,
 * area and price within a margin in the same currency, and description
 * similarity. Same location and type is a precondition; the remaining
 * signals are weighted into a 0–1 score. A pair at or above the threshold
 * becomes a candidate for the reviewer (AC-2); nothing is hidden or deleted
 * automatically.
 *
 * The weights, 10% margin and 0.6 threshold are engineering defaults (the SRS
 * names the signals but not their values) and are configurable in
 * config/moderation.php of this module.
 *
 * @phpstan-import-type Payload from ListingRevision
 */
final class DuplicateDetector
{
    /** @return int Number of candidates recorded. */
    public function detect(string $revisionId): int
    {
        $revision = ListingRevision::query()->find($revisionId);
        if (! $revision instanceof ListingRevision) {
            return 0;
        }
        /** @var Payload $payload */
        $payload = $revision->payload;
        if (empty($payload['property_type_id']) || empty($payload['region_id'])) {
            return 0;
        }

        $hashes = ListingImage::query()->where('revision_id', $revision->id)->pluck('content_hash')->all();
        $margin = (float) config('moderation.duplicates.margin', 0.10);
        $threshold = (float) config('moderation.duplicates.threshold', 0.60);

        $candidates = Listing::query()
            ->whereKeyNot($revision->listing_id)
            ->whereNull('archived_at')
            ->whereIn('status', [Listing::STATUS_PUBLISHED, Listing::STATUS_PENDING_REVIEW])
            ->get();

        $recorded = 0;
        foreach ($candidates as $other) {
            $content = $this->contentOf($other);
            if ($content === null || ($content['property_type_id'] ?? null) !== $payload['property_type_id']) {
                continue;
            }
            $sameLocation = ! empty($payload['neighborhood_id'])
                ? ($content['neighborhood_id'] ?? null) === $payload['neighborhood_id']
                : ($content['region_id'] ?? null) === $payload['region_id'];
            if (! $sameLocation) {
                continue;
            }

            $signals = $this->signals($payload, $content, $hashes, $this->imageHashesOf($other), $margin);
            $score = round(0.20 + 0.30 * $signals['images'] + 0.15 * $signals['area'] + 0.15 * $signals['price'] + 0.20 * $signals['description'], 4);
            if ($score < $threshold) {
                continue;
            }

            $recorded += DB::table('moderation_duplicate_candidates')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'listing_id' => $revision->listing_id,
                'similar_listing_id' => $other->id,
                'revision_id' => $revision->id,
                'score' => $score,
                'signals' => json_encode($signals, JSON_THROW_ON_ERROR),
                'status' => DuplicateCandidate::STATUS_OPEN,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $recorded;
    }

    /**
     * @param  Payload  $payload
     * @param  array<string, mixed>  $other
     * @param  list<string>  $hashes
     * @param  list<string>  $otherHashes
     * @return array{images: float, area: float, price: float, description: float}
     */
    private function signals(array $payload, array $other, array $hashes, array $otherHashes, float $margin): array
    {
        $images = $hashes !== [] && array_intersect($hashes, $otherHashes) !== [] ? 1.0 : 0.0;

        $area = 0.0;
        if (! empty($payload['area_sqm']) && ! empty($other['area_sqm'])) {
            $area = abs((float) $payload['area_sqm'] - (float) $other['area_sqm']) <= $margin * max((float) $payload['area_sqm'], (float) $other['area_sqm']) ? 1.0 : 0.0;
        }

        $price = 0.0;
        if (! empty($payload['price_amount']) && ! empty($other['price_amount']) && ($payload['price_currency'] ?? null) === ($other['price_currency'] ?? null)) {
            $price = abs((float) $payload['price_amount'] - (float) $other['price_amount']) <= $margin * max((float) $payload['price_amount'], (float) $other['price_amount']) ? 1.0 : 0.0;
        }

        $description = 0.0;
        $mine = $this->normalise(($payload['title_ar'] ?? '').' '.($payload['description'] ?? ''));
        $theirs = $this->normalise(($other['title_ar'] ?? '').' '.($other['description'] ?? ''));
        if ($mine !== '' && $theirs !== '') {
            similar_text($mine, $theirs, $percent);
            $description = round($percent / 100, 4);
        }

        return ['images' => $images, 'area' => $area, 'price' => $price, 'description' => $description];
    }

    /** @return array<string, mixed>|null */
    private function contentOf(Listing $listing): ?array
    {
        if ($listing->approved_revision_id !== null) {
            return $listing->only(ListingRevision::CONTENT_FIELDS);
        }
        $pending = $listing->pending_revision_id === null ? null : ListingRevision::query()->find($listing->pending_revision_id);

        return $pending?->payload;
    }

    /** @return list<string> */
    private function imageHashesOf(Listing $listing): array
    {
        $revisionId = $listing->approved_revision_id ?? $listing->pending_revision_id;

        return $revisionId === null ? [] : ListingImage::query()->where('revision_id', $revisionId)->pluck('content_hash')->all();
    }

    private function normalise(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }
}
