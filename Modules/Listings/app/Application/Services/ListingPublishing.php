<?php

namespace Modules\Listings\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Brokerage\Application\Services\BrokerageTermsService;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageTermsVersion;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeOption;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Domain\Events\ListingArchived;
use Modules\Listings\Domain\Events\ListingRevisionSubmitted;
use Modules\Listings\Domain\Events\ListingWithdrawn;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAvailabilityCheck;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;

/**
 * Publisher-side listing workflow (FR-LST-01/03/05/07/08, UC-17/18/23).
 *
 * The wizard writes into a draft revision; submitting freezes it for review.
 * Quota checks run when the wizard opens and again at submission, each under a
 * lock on the stable parent row (the owner's identity row or the office row),
 * because locking only existing listings would not serialise an empty set.
 *
 * @phpstan-import-type Payload from ListingRevision
 */
final class ListingPublishing
{
    /** FR-LST-08: individual accounts may hold three active listings. */
    public const OWNER_ACTIVE_LIMIT = 3;

    /** @var list<string> */
    public const CURRENCIES = ['SYP', 'USD'];

    public function __construct(
        private ListingImageStore $images,
        private ListingVisibility $visibility,
        private ListingSettings $settings,
        private BrokerageTermsService $terms,
        private SubscriptionLifecycle $subscriptions,
        private AuditRecorder $audit,
        private ListingTitleGenerator $titles,
    ) {}

    /**
     * FR-LST-03 AC-1 / FR-LST-08: whether the publisher may open the wizard.
     * `reason` says why not: no_office, office_not_verified,
     * office_suspended, no_package or limit_reached (null when allowed).
     * `upgrade` keeps its meaning: what would unblock a limit or package.
     *
     * @return array{allowed: bool, publisher_type: string, active: int, limit: int|null, upgrade: string|null, reason: string|null}
     */
    public function eligibility(User $user, string $publisherType): array
    {
        if ($publisherType === Listing::PUBLISHER_OFFICE) {
            $organization = $this->ownedOrganization($user);
            $reason = $this->officeRefusal($organization);
            $subscription = $reason === null && $organization !== null ? $this->subscriptions->entitledSubscriptionFor($organization->id) : null;
            if ($organization === null || $subscription === null) {
                return ['allowed' => false, 'publisher_type' => $publisherType, 'active' => 0, 'limit' => null, 'upgrade' => 'package', 'reason' => $reason ?? 'no_package'];
            }
            $active = $this->officeActiveCount($organization->id);
            $allowed = $active < $subscription->listing_limit;

            return ['allowed' => $allowed, 'publisher_type' => $publisherType, 'active' => $active, 'limit' => $subscription->listing_limit, 'upgrade' => $allowed ? null : 'package', 'reason' => $allowed ? null : 'limit_reached'];
        }

        $active = $this->ownerActiveCount($user->id);
        $allowed = $active < self::OWNER_ACTIVE_LIMIT;

        return ['allowed' => $allowed, 'publisher_type' => $publisherType, 'active' => $active, 'limit' => self::OWNER_ACTIVE_LIMIT, 'upgrade' => $allowed ? null : 'office_account', 'reason' => $allowed ? null : 'limit_reached'];
    }

    /**
     * Wizard step 1: type and purpose. Creates the listing and its first
     * draft, optionally recording the wizard step the publisher reached.
     */
    public function createDraft(User $user, string $publisherType, string $propertyTypeId, string $purposeId, ?int $wizardStep = null): Listing
    {
        return DB::transaction(function () use ($user, $publisherType, $propertyTypeId, $purposeId, $wizardStep): Listing {
            $organization = null;
            if ($publisherType === Listing::PUBLISHER_OFFICE) {
                $organization = $this->lockOffice($user);
                $this->assertOfficeQuota($organization, null);
            } else {
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->assertOwnerQuota($user->id, null);
            }

            $listing = new Listing;
            $listing->forceFill([
                ...$this->nextReference(),
                'owner_user_id' => $user->id,
                'organization_id' => $organization?->id,
                'publisher_type' => $publisherType,
                'property_type_id' => $propertyTypeId,
                'purpose_id' => $purposeId,
                'status' => Listing::STATUS_DRAFT,
                'revision_counter' => 1,
            ])->save();

            ListingRevision::query()->create([
                'listing_id' => $listing->id,
                'revision_number' => 1,
                'status' => ListingRevision::STATUS_DRAFT,
                'payload' => ['property_type_id' => $propertyTypeId, 'purpose_id' => $purposeId, 'attributes' => []],
                'wizard_step' => $wizardStep,
                'created_by_user_id' => $user->id,
            ]);

            return $listing;
        });
    }

    /**
     * The editable draft of a listing, created on demand: an edit of a
     * published listing starts from the approved content (FR-LST-05), even
     * after an earlier edit was rejected, and a correction of a listing never
     * approved starts from its latest (rejected) revision (FR-LST-04).
     */
    public function draftFor(Listing $listing, User $user): ListingRevision
    {
        return DB::transaction(function () use ($listing, $user): ListingRevision {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at !== null) {
                throw ListingException::notEditable();
            }

            $draft = ListingRevision::query()->where('listing_id', $locked->id)->where('status', ListingRevision::STATUS_DRAFT)->first();
            if ($draft instanceof ListingRevision) {
                return $draft;
            }
            if ($locked->pending_revision_id !== null) {
                throw ListingException::revisionAlreadyPending();
            }

            $source = $locked->approved_revision_id !== null
                ? ListingRevision::query()->find($locked->approved_revision_id)
                : ListingRevision::query()->where('listing_id', $locked->id)->orderByDesc('revision_number')->first();
            $number = $locked->revision_counter + 1;
            $draft = ListingRevision::query()->create([
                'listing_id' => $locked->id,
                'revision_number' => $number,
                'status' => ListingRevision::STATUS_DRAFT,
                'payload' => $source->payload ?? ['attributes' => []],
                'created_by_user_id' => $user->id,
            ]);
            $locked->forceFill(['revision_counter' => $number])->save();

            if ($source instanceof ListingRevision) {
                $this->images->copyToRevision($source, $draft);
            }

            return $draft;
        });
    }

    /**
     * Wizard steps 1–2 and later edits: merge validated fields into the
     * draft. Changing the type drops attribute values of the old type, since
     * the details step shows only the chosen type's attributes (FR-LST-01 AC-1).
     * The wizard step is stored on the revision beside the payload, so it is
     * never part of the content a reviewer compares.
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateDraft(Listing $listing, User $user, array $fields): ListingRevision
    {
        $draft = $this->draftFor($listing, $user);

        return DB::transaction(function () use ($draft, $fields): ListingRevision {
            $locked = ListingRevision::query()->whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isEditable()) {
                throw ListingException::notEditable();
            }

            /** @var Payload $payload */
            $payload = $locked->payload;
            $typeChanged = isset($fields['property_type_id']) && $fields['property_type_id'] !== ($payload['property_type_id'] ?? null);
            /** A title the app generated, not one the publisher typed; it follows the new choices. */
            $generatedTitle = isset($payload['title_ar']) && $payload['title_ar'] === $this->titles->for($payload) ? $payload['title_ar'] : null;

            foreach (ListingRevision::CONTENT_FIELDS as $field) {
                if (array_key_exists($field, $fields)) {
                    $payload[$field] = $field === 'price_currency' && is_string($fields[$field]) ? strtoupper($fields[$field]) : $fields[$field];
                }
            }

            $attributes = $typeChanged ? [] : ($payload['attributes'] ?? []);
            if (isset($fields['attributes']) && is_array($fields['attributes'])) {
                foreach ($fields['attributes'] as $definitionId => $value) {
                    if ($value === null) {
                        unset($attributes[(string) $definitionId]);
                    } else {
                        $attributes[(string) $definitionId] = $value;
                    }
                }
            }
            $payload['attributes'] = $attributes;
            // Re-edit (Figma 1:11871): when the type, purpose or place changes
            // the generated title, it is regenerated at submit.
            if ($generatedTitle !== null && ! array_key_exists('title_ar', $fields) && $this->titles->for($payload) !== $generatedTitle) {
                unset($payload['title_ar']);
            }

            $updates = ['payload' => $payload];
            if (array_key_exists('wizard_step', $fields)) {
                $updates['wizard_step'] = $fields['wizard_step'];
            }
            $locked->forceFill($updates)->save();

            return $locked;
        });
    }

    /**
     * «إلغاء» on «تعديل إعلان منشور» (Figma 1:12772): drops the unsent draft
     * and its images; the approved version stays as it is. A listing's only
     * revision cannot be dropped, and revision numbers are never reused.
     */
    public function discardDraft(Listing $listing, User $user): Listing
    {
        $discarded = DB::transaction(function () use ($listing): Listing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $draft = ListingRevision::query()->where('listing_id', $locked->id)->where('status', ListingRevision::STATUS_DRAFT)->lockForUpdate()->first();
            abort_if($draft === null, 404);
            if (! ListingRevision::query()->where('listing_id', $locked->id)->whereKeyNot($draft->id)->exists()) {
                throw ListingException::invalidTransition();
            }
            foreach (ListingImage::query()->where('revision_id', $draft->id)->get() as $image) {
                $this->images->remove($image);
            }
            $draft->delete();

            return $locked;
        });

        $this->audit->record('listing.draft_discarded', $user, 'listing', $listing->id);

        return $discarded;
    }

    /** Wizard step 3 (FR-LST-02 AC-2): add one image to the draft. */
    public function addImage(Listing $listing, User $user, UploadedFile $file): ListingImage
    {
        $draft = $this->draftFor($listing, $user);

        return DB::transaction(function () use ($listing, $draft, $file): ListingImage {
            $locked = ListingRevision::query()->whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $count = ListingImage::query()->where('revision_id', $locked->id)->count();
            if ($count >= ListingImage::MAXIMUM_PER_LISTING) {
                throw ListingException::imageLimitReached();
            }
            $next = (int) ListingImage::query()->where('revision_id', $locked->id)->max('display_order') + 1;

            return $this->images->store($listing, $locked, $file, $count === 0 ? 0 : $next);
        });
    }

    public function removeImage(Listing $listing, User $user, string $imageId): void
    {
        $draft = $this->draftFor($listing, $user);
        $image = ListingImage::query()->where('revision_id', $draft->id)->whereKey($imageId)->firstOrFail();
        $this->images->remove($image);
    }

    /** @param list<string> $orderedImageIds The draft's image ids, cover first. */
    public function reorderImages(Listing $listing, User $user, array $orderedImageIds): void
    {
        $draft = $this->draftFor($listing, $user);
        $existing = ListingImage::query()->where('revision_id', $draft->id)->pluck('id')->all();
        sort($existing);
        $given = $orderedImageIds;
        sort($given);
        if ($existing !== $given) {
            throw ListingException::incomplete(['image_ids' => ['The order must list every image of the draft exactly once.']]);
        }

        DB::transaction(function () use ($orderedImageIds): void {
            foreach ($orderedImageIds as $position => $id) {
                ListingImage::query()->whereKey($id)->update(['display_order' => $position]);
            }
        });
    }

    /**
     * Wizard step 4 / edit submission. Freezes the draft and sends it to
     * review. Owner listings require acceptance of the brokerage terms version
     * in force (FR-LST-01 AC-3); the consent is linked to the revision. A
     * missing title is generated from the catalog choices first
     * ({@see ListingTitleGenerator}).
     */
    public function submit(Listing $listing, User $user, ?string $acceptedTermsVersionId, ?string $ip, ?string $userAgent, bool $featureOnApproval = false): ListingRevision
    {
        $now = CarbonImmutable::now();

        $revision = DB::transaction(fn (): ListingRevision => $this->freezeDraft($listing, $user, $acceptedTermsVersionId, $ip, $userAgent, $featureOnApproval, $now, true));

        $this->audit->record('listing.submitted', $user, 'listing', $listing->id, ['revision_id' => $revision->id, 'revision_number' => $revision->revision_number]);

        return $revision;
    }

    /**
     * Dashboard «إضافة عقار»: freezes the draft of a listing the team entered
     * for its owner or office, under the same completeness, quota and office
     * rules as the app, without opening a review task: the caller approves it
     * in the same transaction. For an owner listing the team confirmed the
     * brokerage terms in force with the owner by phone, so the consent is
     * recorded for the owner with the staff member as its source.
     */
    public function submitForStaff(Listing $listing, StaffUser $staff, CarbonImmutable $now): ListingRevision
    {
        $publisher = User::query()->findOrFail($listing->owner_user_id);
        $termsVersionId = $listing->publisher_type === Listing::PUBLISHER_OWNER ? $this->terms->currentPublished()?->id : null;

        return DB::transaction(fn (): ListingRevision => $this->freezeDraft($listing, $publisher, $termsVersionId, null, 'staff-phone-confirmation:'.$staff->id, false, $now, false));
    }

    /**
     * Freezes the draft for a decision. Runs inside the caller's transaction.
     * A revision the publisher submits enters the review queue; one the team
     * publishes directly does not.
     */
    private function freezeDraft(Listing $listing, User $user, ?string $acceptedTermsVersionId, ?string $ip, ?string $userAgent, bool $featureOnApproval, CarbonImmutable $now, bool $queueForReview): ListingRevision
    {
        if ($listing->publisher_type === Listing::PUBLISHER_OFFICE) {
            $organization = $this->lockOffice($user);
            if ($organization->id !== $listing->organization_id) {
                throw ListingException::notEditable();
            }
        } else {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        }

        $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
        if ($locked->archived_at !== null) {
            throw ListingException::notEditable();
        }
        if ($locked->pending_revision_id !== null) {
            throw ListingException::revisionAlreadyPending();
        }
        $draft = ListingRevision::query()->where('listing_id', $locked->id)->where('status', ListingRevision::STATUS_DRAFT)->lockForUpdate()->first();
        if (! $draft instanceof ListingRevision) {
            throw ListingException::invalidTransition();
        }

        $this->fillMissingTitle($draft);
        $this->assertComplete($draft);

        // A listing already counted as active is not counted twice.
        $alreadyActive = in_array($locked->status, [Listing::STATUS_PENDING_REVIEW, Listing::STATUS_PUBLISHED], true);
        if (! $alreadyActive) {
            if ($locked->publisher_type === Listing::PUBLISHER_OFFICE) {
                $this->assertOfficeQuota(Organization::query()->findOrFail($locked->organization_id), $locked->id);
            } else {
                $this->assertOwnerQuota($user->id, $locked->id);
            }
        }

        if ($featureOnApproval) {
            $this->assertFeaturingCredit($locked, $now);
        }

        $consentId = null;
        if ($locked->publisher_type === Listing::PUBLISHER_OWNER) {
            $current = $this->terms->currentPublished();
            if (! $current instanceof BrokerageTermsVersion) {
                throw ListingException::termsNotPublished();
            }
            if ($acceptedTermsVersionId !== $current->id) {
                throw ListingException::termsVersionMismatch();
            }
            $consentId = $this->terms->recordConsent($current, $user->id, $ip, $userAgent, $now)->id;
        }

        $draft->forceFill([
            'status' => ListingRevision::STATUS_SUBMITTED, 'submitted_at' => $now, 'brokerage_consent_id' => $consentId,
            'feature_on_approval' => $featureOnApproval,
        ])->save();

        $updates = ['pending_revision_id' => $draft->id];
        if ($locked->status !== Listing::STATUS_PUBLISHED) {
            $updates['status'] = Listing::STATUS_PENDING_REVIEW;
            $updates['first_submitted_at'] = $locked->first_submitted_at ?? $now;
        }
        $locked->forceFill($updates)->save();

        if ($queueForReview) {
            $isEdit = $locked->approved_revision_id !== null;
            $listingId = $locked->id;
            $revisionId = $draft->id;
            DB::afterCommit(fn () => event(new ListingRevisionSubmitted($listingId, $revisionId, $isEdit)));
        }

        return $draft;
    }

    /**
     * FR-LST-07: sold or rented at any time moves the listing to the archive,
     * out of search and matching, while it stays visible to its publisher.
     * An edit in progress or under review is dropped: the archive shows the
     * approved version, and the review task is cancelled.
     */
    public function archive(Listing $listing, User|StaffUser $user, string $reason): Listing
    {
        $archived = DB::transaction(function () use ($listing, $reason): Listing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at !== null || $locked->status !== Listing::STATUS_PUBLISHED) {
                throw ListingException::invalidTransition();
            }
            $wasPublic = $locked->isPubliclyVisible();
            $now = CarbonImmutable::now();

            $locked->forceFill(['archived_at' => $now, 'archive_reason' => $reason, 'featured_until' => null, 'featured_from' => null, 'pending_revision_id' => null])->save();
            ListingRevision::query()->where('listing_id', $locked->id)
                ->whereIn('status', [ListingRevision::STATUS_DRAFT, ListingRevision::STATUS_SUBMITTED])
                ->update(['status' => ListingRevision::STATUS_SUPERSEDED, 'updated_at' => $now]);
            ListingAvailabilityCheck::query()->where('listing_id', $locked->id)->whereNull('responded_at')
                ->update(['responded_at' => $now, 'response' => $reason, 'updated_at' => $now]);

            $listingId = $locked->id;
            if ($wasPublic) {
                DB::afterCommit(fn () => event(new ListingWithdrawn($listingId, 'archived:'.$reason)));
            }
            DB::afterCommit(fn () => event(new ListingArchived($listingId, $reason)));

            return $locked;
        });

        $this->audit->record('listing.archived', $user, 'listing', $listing->id, ['reason' => $reason]);

        return $archived;
    }

    /**
     * FR-LST-06 AC-1/2: "available" restarts the 30-day count and brings back
     * an office listing hidden for not answering; "sold"/"rented" archive it.
     * A publisher may also confirm availability before being asked ("is it
     * still available?" on a published card): with no open question the
     * confirmation restarts the count all the same. The team answers for an
     * owner it reached by phone (contact task outcome).
     */
    public function respondToAvailability(Listing $listing, User|StaffUser $user, string $response): Listing
    {
        if (in_array($response, [Listing::ARCHIVE_SOLD, Listing::ARCHIVE_RENTED], true)) {
            return $this->archive($listing, $user, $response);
        }

        return DB::transaction(function () use ($listing): Listing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at !== null || $locked->status !== Listing::STATUS_PUBLISHED) {
                throw ListingException::invalidTransition();
            }
            $now = CarbonImmutable::now();
            $open = ListingAvailabilityCheck::query()->where('listing_id', $locked->id)->whereNull('responded_at')->lockForUpdate()->first();
            if ($open instanceof ListingAvailabilityCheck) {
                $open->forceFill(['responded_at' => $now, 'response' => ListingAvailabilityCheck::RESPONSE_AVAILABLE])->save();
            }

            $locked->forceFill([
                'availability_confirmed_at' => $now,
                'availability_due_at' => $now->addDays($this->settings->get('availability_interval_days')),
            ])->save();
            $this->visibility->removeHideReason($locked, Listing::HIDDEN_AVAILABILITY, $now);

            return $locked;
        });
    }

    public function ownerActiveCount(string $userId, ?string $exceptListingId = null): int
    {
        return Listing::query()->where('owner_user_id', $userId)->where('publisher_type', Listing::PUBLISHER_OWNER)
            ->whereNull('archived_at')
            ->whereIn('status', [Listing::STATUS_PENDING_REVIEW, Listing::STATUS_PUBLISHED])
            ->when($exceptListingId !== null, fn ($query) => $query->whereKeyNot($exceptListingId))
            ->count();
    }

    /** FR-LST-03 AC-4: archived and hidden listings do not count. */
    public function officeActiveCount(string $organizationId, ?string $exceptListingId = null): int
    {
        return $this->visibility->officeActiveCount($organizationId, $exceptListingId);
    }

    public function ownedOrganization(User $user): ?Organization
    {
        return Organization::query()->where('owner_user_id', $user->id)->first();
    }

    private function assertOwnerQuota(string $userId, ?string $exceptListingId): void
    {
        if ($this->ownerActiveCount($userId, $exceptListingId) >= self::OWNER_ACTIVE_LIMIT) {
            throw ListingException::ownerLimitReached(self::OWNER_ACTIVE_LIMIT);
        }
    }

    private function assertOfficeQuota(Organization $organization, ?string $exceptListingId): void
    {
        $this->assertOfficeMayPublish($organization);
        $subscription = $this->subscriptions->entitledSubscriptionFor($organization->id)
            ?? throw ListingException::officeNotEntitled('no_package');
        if ($this->officeActiveCount($organization->id, $exceptListingId) >= $subscription->listing_limit) {
            throw ListingException::officeLimitReached($subscription->listing_limit);
        }
    }

    private function lockOffice(User $user): Organization
    {
        $organization = Organization::query()->where('owner_user_id', $user->id)->lockForUpdate()->first()
            ?? throw ListingException::officeNotEntitled('no_office');
        $this->assertOfficeMayPublish($organization);

        return $organization;
    }

    /**
     * Suspension first, so a suspended office sees its own state rather than
     * an offer to buy a package.
     *
     * @throws ListingException
     */
    private function assertOfficeMayPublish(Organization $organization): void
    {
        $reason = $this->officeRefusal($organization);
        if ($reason === 'office_suspended') {
            throw ListingException::organizationSuspended();
        }
        if ($reason !== null) {
            throw ListingException::officeNotEntitled($reason);
        }
    }

    /** Why an office cannot publish regardless of its package, or null. */
    private function officeRefusal(?Organization $organization): ?string
    {
        return match (true) {
            $organization === null => 'no_office',
            $organization->account_status !== 'active' => 'office_suspended',
            $organization->verification_status !== 'verified' => 'office_not_verified',
            default => null,
        };
    }

    /**
     * The wizard has no title field: a draft submitted without a title gets
     * the generated one written into its payload, exactly as if typed. A
     * title the publisher supplied is always kept.
     */
    /**
     * «ميّز الإعلان بعد القبول» (Figma 1:14072) is offered only to an office
     * listing that is not featured yet, while the package still has credit.
     * The credit is spent at approval, not at submit.
     *
     * @throws ListingException|SubscriptionException
     */
    private function assertFeaturingCredit(Listing $listing, CarbonImmutable $now): void
    {
        if (! $listing->isOfficeListing()) {
            throw ListingException::notFeaturable();
        }
        if ($listing->featured_until !== null && $listing->featured_until->greaterThan($now)) {
            throw ListingException::alreadyFeatured();
        }
        $subscription = $this->subscriptions->entitledSubscriptionFor((string) $listing->organization_id, $now);
        if (! $subscription instanceof Subscription || $subscription->remainingUnits(Subscription::FEATURE_FEATURED_LISTING) < 1) {
            throw SubscriptionException::allowanceExhausted();
        }
    }

    private function fillMissingTitle(ListingRevision $draft): void
    {
        /** @var Payload $payload */
        $payload = $draft->payload;
        if (isset($payload['title_ar']) && trim($payload['title_ar']) !== '') {
            return;
        }

        $title = $this->titles->for($payload);
        if ($title !== null) {
            $payload['title_ar'] = $title;
            $draft->forceFill(['payload' => $payload])->save();
        }
    }

    /** Validates a frozen-to-be draft against the catalog and FR-LST-02. */
    private function assertComplete(ListingRevision $draft): void
    {
        /** @var Payload $payload */
        $payload = $draft->payload;
        $errors = [];

        foreach (['property_type_id', 'purpose_id', 'region_id', 'title_ar', 'price_amount', 'price_currency'] as $field) {
            if (! isset($payload[$field]) || $payload[$field] === '') {
                $errors[$field][] = 'This field is required before submission.';
            }
        }
        if (isset($payload['price_currency']) && ! in_array($payload['price_currency'], self::CURRENCIES, true)) {
            $errors['price_currency'][] = 'The currency must be SYP or USD.';
        }
        if (! empty($payload['neighborhood_id']) && ! empty($payload['region_id'])
            && ! Neighborhood::query()->whereKey($payload['neighborhood_id'])->where('region_id', $payload['region_id'])->exists()) {
            $errors['neighborhood_id'][] = 'The neighborhood does not belong to the selected region.';
        }

        $imageCount = ListingImage::query()->where('revision_id', $draft->id)->count();
        if ($imageCount < ListingImage::MINIMUM_PER_LISTING || $imageCount > ListingImage::MAXIMUM_PER_LISTING) {
            $errors['images'][] = 'A listing needs between 3 and 20 images.';
        }

        if (! empty($payload['property_type_id'])) {
            $errors += $this->attributeErrors((string) $payload['property_type_id'], $payload['attributes'] ?? []);
        }

        if ($errors !== []) {
            throw ListingException::incomplete($errors);
        }
    }

    /**
     * Type-specific attributes must be mapped to the chosen type, required
     * ones present, and each value valid for its definition (FR-LST-01 AC-1).
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, list<string>>
     */
    private function attributeErrors(string $propertyTypeId, array $attributes): array
    {
        $errors = [];
        $mappings = DB::table('catalog_property_type_attributes')->where('property_type_id', $propertyTypeId)->get()->keyBy('attribute_definition_id');
        $definitions = AttributeDefinition::query()->whereIn('id', $mappings->keys())->where('is_active', true)->get()->keyBy('id');

        foreach ($attributes as $definitionId => $value) {
            $definition = $definitions->get($definitionId);
            if (! $definition instanceof AttributeDefinition) {
                $errors['attributes.'.$definitionId][] = 'This attribute does not apply to the selected property type.';

                continue;
            }
            $message = $this->attributeValueError($definition, $value);
            if ($message !== null) {
                $errors['attributes.'.$definitionId][] = $message;
            }
        }

        foreach ($mappings as $definitionId => $mapping) {
            if ((bool) $mapping->is_required && $definitions->has($definitionId) && ! array_key_exists((string) $definitionId, $attributes)) {
                $errors['attributes.'.$definitionId][] = 'This attribute is required for the selected property type.';
            }
        }

        return $errors;
    }

    private function attributeValueError(AttributeDefinition $definition, mixed $value): ?string
    {
        return match ($definition->value_type) {
            'numeric' => ! is_numeric($value) ? 'A number is required.'
                : (($definition->getAttribute('numeric_min') !== null && (float) $value < (float) $definition->getAttribute('numeric_min'))
                    || ($definition->getAttribute('numeric_max') !== null && (float) $value > (float) $definition->getAttribute('numeric_max'))
                    ? 'The number is out of the allowed range.' : null),
            'text' => ! is_string($value) ? 'Text is required.'
                : (mb_strlen($value) > (int) ($definition->getAttribute('text_max_length') ?? 500)
                    || mb_strlen($value) < (int) ($definition->getAttribute('text_min_length') ?? 0) ? 'The text length is not allowed.' : null),
            'boolean' => is_bool($value) ? null : 'Yes or no is required.',
            'select' => is_string($value) && AttributeOption::query()->whereKey($value)->where('attribute_definition_id', $definition->id)->where('is_active', true)->exists()
                ? null : 'Choose one of the listed options.',
            default => 'Unsupported attribute type.',
        };
    }

    /**
     * The next listing number, «IN-» and a sequence (IN-10001, IN-10002, …).
     * Locking the highest number makes concurrent drafts wait for each other;
     * the unique index on `reference_number` is the safety net.
     *
     * @return array{reference: string, reference_number: int}
     */
    private function nextReference(): array
    {
        $highest = (int) Listing::query()->lockForUpdate()->max('reference_number');
        $number = max($highest, Listing::FIRST_REFERENCE_NUMBER - 1) + 1;

        return ['reference' => 'IN-'.$number, 'reference_number' => $number];
    }
}
