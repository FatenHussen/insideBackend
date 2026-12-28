<?php

namespace Modules\Listings\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\BusinessRuleViolation;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Listings\Domain\Events\ListingPublished;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAttributeValue;
use Modules\Listings\Infrastructure\Persistence\Models\ListingPriceChange;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;

/**
 * The Listings side of a review decision. Moderation owns tasks, locks and
 * decision records and calls this contract; only Listings writes listing rows.
 *
 * Every method re-checks inside a transaction that the revision is still the
 * listing's pending one, so a stale or repeated decision is rejected rather
 * than overwriting newer content (STATE_TRANSITIONS "Moderation concurrency").
 *
 * @phpstan-import-type Payload from ListingRevision
 */
final class ListingReviewOutcomes
{
    public function __construct(
        private ListingVisibility $visibility,
        private ListingSettings $settings,
        private SubscriptionLifecycle $subscriptions,
        private NotificationDispatcher $notifications,
        private AnalyticsRecorder $analytics,
        private ListingFeaturingService $featuring,
    ) {}

    /**
     * Adopts the revision as public content. Approval alone does not bypass
     * other eligibility: an office without an entitled package is published
     * hidden until its package is active again.
     */
    public function approve(string $revisionId, string $staffId, ?CarbonImmutable $now = null): Listing
    {
        $now ??= CarbonImmutable::now();

        $listing = DB::transaction(function () use ($revisionId, $staffId, $now): Listing {
            [$listing, $revision] = $this->lockPending($revisionId);
            /** @var Payload $payload */
            $payload = $revision->payload;
            $firstPublication = $listing->approved_revision_id === null;

            $oldAmount = $listing->price_amount;
            $oldCurrency = $listing->price_currency;

            $content = [];
            foreach (ListingRevision::CONTENT_FIELDS as $field) {
                $content[$field] = $payload[$field] ?? null;
            }

            if ($listing->approved_revision_id !== null) {
                ListingRevision::query()->whereKey($listing->approved_revision_id)->update(['status' => ListingRevision::STATUS_SUPERSEDED, 'updated_at' => $now]);
            }

            $revision->forceFill([
                'status' => ListingRevision::STATUS_APPROVED, 'decided_at' => $now, 'decided_by' => $staffId,
                'decision_reason_code' => null, 'decision_note' => null,
            ])->save();

            $listing->forceFill($content + [
                'status' => Listing::STATUS_PUBLISHED,
                'approved_revision_id' => $revision->id,
                'pending_revision_id' => null,
                'published_at' => $listing->published_at ?? $now,
                'availability_due_at' => $listing->availability_due_at ?? $now->addDays($this->settings->get('availability_interval_days')),
                'last_decision_reason_code' => null,
                'last_decision_note' => null,
            ])->save();

            $this->syncAttributes($listing, $payload['attributes'] ?? []);

            $newAmount = (string) $listing->price_amount;
            if ($oldAmount === null || (string) $oldAmount !== $newAmount || $oldCurrency !== $listing->price_currency) {
                ListingPriceChange::query()->create([
                    'listing_id' => $listing->id, 'revision_id' => $revision->id,
                    'old_amount' => $oldAmount, 'old_currency' => $oldCurrency,
                    'new_amount' => $newAmount, 'new_currency' => (string) $listing->price_currency,
                    'changed_at' => $now,
                ]);
            }

            if ($listing->isOfficeListing() && ! $this->officeEntitled((string) $listing->organization_id, $now)) {
                $this->visibility->addHideReason($listing, Listing::HIDDEN_SUBSCRIPTION, $now);
            }

            $listingId = $listing->id;
            DB::afterCommit(fn () => event(new ListingPublished($listingId, $revisionId, $firstPublication)));

            return $listing;
        });

        $this->notifications->toCustomer($listing->owner_user_id, 'listing.approved', [
            'listing_id' => $listing->id, 'reference' => $listing->reference,
        ], 'listing.approved:'.$revisionId);

        $this->featureOnApproval($listing, $revisionId, $now);

        // Deduplicated per listing: only the first publication is counted.
        $this->analytics->record('listing.published', 'listing.published:'.$listing->id, [
            'publisher_type' => $listing->publisher_type,
            'purpose_id' => $listing->purpose_id,
            'property_type_id' => $listing->property_type_id,
            'region_id' => $listing->region_id,
        ], $listing->id, $now);

        return $listing;
    }

    /**
     * «ميّز الإعلان بعد القبول»: the office asked at submit to feature the
     * listing once approved. Approval never fails because of it: when the
     * credit ran out or the listing is hidden, the office is told instead.
     */
    private function featureOnApproval(Listing $listing, string $revisionId, CarbonImmutable $now): void
    {
        if (! ListingRevision::query()->whereKey($revisionId)->where('feature_on_approval', true)->exists()) {
            return;
        }

        try {
            $this->featuring->feature($listing, null, $now);
        } catch (BusinessRuleViolation $violation) {
            if ($violation->errorCode() === 'LISTING_ALREADY_FEATURED') {
                return;
            }
            $this->notifications->toCustomer($listing->owner_user_id, 'listing.featuring_not_applied', [
                'listing_id' => $listing->id, 'reference' => $listing->reference, 'reason' => $violation->errorCode(),
            ], 'listing.featuring_not_applied:'.$revisionId);
        }
    }

    /** FR-LST-04: rejection with a reason; the publisher may correct and resubmit. */
    public function reject(string $revisionId, string $staffId, string $reasonCode, ?string $note, ?CarbonImmutable $now = null): Listing
    {
        return $this->decideNegative($revisionId, $staffId, $reasonCode, $note, ListingRevision::STATUS_REJECTED, Listing::STATUS_REJECTED, 'listing.rejected', $now);
    }

    /** FR-ADM-01 AC-1: send the revision back for changes. */
    public function requestChanges(string $revisionId, string $staffId, string $reasonCode, ?string $note, ?CarbonImmutable $now = null): Listing
    {
        return $this->decideNegative($revisionId, $staffId, $reasonCode, $note, ListingRevision::STATUS_CHANGES_REQUESTED, Listing::STATUS_CHANGES_REQUESTED, 'listing.changes_requested', $now);
    }

    /** Moderation hide for a confirmed report or duplicate; never deletes. */
    public function hideForModeration(string $listingId): bool
    {
        return DB::transaction(function () use ($listingId): bool {
            $listing = Listing::query()->whereKey($listingId)->lockForUpdate()->firstOrFail();

            return $this->visibility->addHideReason($listing, Listing::HIDDEN_MODERATION);
        });
    }

    public function restoreFromModeration(string $listingId): bool
    {
        return DB::transaction(function () use ($listingId): bool {
            $listing = Listing::query()->whereKey($listingId)->lockForUpdate()->firstOrFail();

            return $this->visibility->removeHideReason($listing, Listing::HIDDEN_MODERATION);
        });
    }

    private function decideNegative(string $revisionId, string $staffId, string $reasonCode, ?string $note, string $revisionStatus, string $listingStatus, string $notification, ?CarbonImmutable $now): Listing
    {
        $now ??= CarbonImmutable::now();

        $listing = DB::transaction(function () use ($revisionId, $staffId, $reasonCode, $note, $revisionStatus, $listingStatus, $now): Listing {
            [$listing, $revision] = $this->lockPending($revisionId);

            $revision->forceFill([
                'status' => $revisionStatus, 'decided_at' => $now, 'decided_by' => $staffId,
                'decision_reason_code' => $reasonCode, 'decision_note' => $note,
            ])->save();

            // An edit of a published listing leaves the approved content public.
            $listing->forceFill([
                'status' => $listing->approved_revision_id === null ? $listingStatus : $listing->status,
                'pending_revision_id' => null,
                'last_decision_reason_code' => $reasonCode,
                'last_decision_note' => $note,
            ])->save();

            return $listing;
        });

        $this->notifications->toCustomer($listing->owner_user_id, $notification, [
            'listing_id' => $listing->id, 'reference' => $listing->reference,
            'reason' => $note ?? $reasonCode,
            ...$this->reasonText($reasonCode, $note),
        ], $notification.':'.$revisionId);

        return $listing;
    }

    /**
     * The reason as the publisher reads it: the administrator's label for the
     * code, followed by the reviewer's note when there is one. The note is
     * shortened in the text so the message fits its column; the full note
     * stays on the listing's last review.
     *
     * @return array{reason_code: string, reason_ar: string, reason_en: string}
     */
    private function reasonText(string $reasonCode, ?string $note): array
    {
        $label = DB::table('moderation_rejection_reasons')->where('code', $reasonCode)->first(['label_ar', 'label_en']);
        $labelAr = $label === null ? $reasonCode : (string) $label->label_ar;
        $labelEn = $label === null ? $reasonCode : (string) $label->label_en;
        $suffix = $note === null || trim($note) === '' ? '' : ' — '.Str::limit(trim($note), 300);

        return ['reason_code' => $reasonCode, 'reason_ar' => $labelAr.$suffix, 'reason_en' => $labelEn.$suffix];
    }

    /** @return array{0: Listing, 1: ListingRevision} */
    private function lockPending(string $revisionId): array
    {
        $revision = ListingRevision::query()->whereKey($revisionId)->firstOrFail();
        $listing = Listing::query()->whereKey($revision->listing_id)->lockForUpdate()->firstOrFail();
        $revision = ListingRevision::query()->whereKey($revisionId)->lockForUpdate()->firstOrFail();

        if ($revision->status !== ListingRevision::STATUS_SUBMITTED || $listing->pending_revision_id !== $revision->id) {
            throw ListingException::staleRevision();
        }
        if ($listing->archived_at !== null) {
            throw ListingException::invalidTransition();
        }

        return [$listing, $revision];
    }

    /** @param array<string, mixed> $attributes */
    private function syncAttributes(Listing $listing, array $attributes): void
    {
        ListingAttributeValue::query()->where('listing_id', $listing->id)->delete();
        $types = DB::table('catalog_attribute_definitions')->whereIn('id', array_keys($attributes))->pluck('value_type', 'id');

        foreach ($attributes as $definitionId => $value) {
            $type = $types[$definitionId] ?? null;
            if ($type === null) {
                continue;
            }
            ListingAttributeValue::query()->create([
                'listing_id' => $listing->id,
                'attribute_definition_id' => $definitionId,
                'numeric_value' => $type === 'numeric' ? (string) $value : null,
                'text_value' => $type === 'text' ? (string) $value : null,
                'boolean_value' => $type === 'boolean' ? (bool) $value : null,
                'option_id' => $type === 'select' ? (string) $value : null,
            ]);
        }
    }

    private function officeEntitled(string $organizationId, CarbonImmutable $now): bool
    {
        $organization = Organization::query()->find($organizationId);

        return $organization instanceof Organization && $organization->account_status === 'active'
            && $organization->verification_status === 'verified'
            && $this->subscriptions->entitledSubscriptionFor($organizationId, $now) !== null;
    }
}
