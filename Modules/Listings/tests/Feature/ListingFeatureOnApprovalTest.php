<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Tests\TestCase;

/**
 * «ميّز الإعلان بعد القبول — من رصيد الباقة» (Figma 1:14072): an office
 * asks at submit, and the package credit is spent when the listing is
 * approved. Approval never fails because of it.
 */
class ListingFeatureOnApprovalTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_an_office_listing_is_featured_from_package_credit_when_approved(): void
    {
        [$owner, $organization] = $this->officeWithPackage(featuredCredit: 2);
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE, submit: ['feature_on_approval' => true]);
        $subscription = Subscription::query()->where('organization_id', $organization->id)->firstOrFail();

        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.working_revision.feature_on_approval', true);
        // Nothing is spent while the listing waits for review.
        $this->assertSame(2, $subscription->refresh()->remainingUnits(Subscription::FEATURE_FEATURED_LISTING));

        $this->approve($id);

        $this->assertSame(1, $subscription->refresh()->remainingUnits(Subscription::FEATURE_FEATURED_LISTING));
        $this->assertNotNull(Listing::query()->findOrFail($id)->featured_until);
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()->assertJsonPath('data.listing.is_featured', true);
        $this->assertDatabaseHas('listing_featurings', ['listing_id' => $id, 'organization_id' => $organization->id]);
    }

    public function test_approval_without_credit_left_publishes_and_tells_the_office(): void
    {
        [$owner, $organization] = $this->officeWithPackage(featuredCredit: 1);
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE, submit: ['feature_on_approval' => true]);
        $other = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($other);
        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/listings/'.$other.'/feature')->assertCreated();

        $this->approve($id);

        $listing = Listing::query()->findOrFail($id);
        $this->assertSame(Listing::STATUS_PUBLISHED, $listing->status);
        $this->assertNull($listing->featured_until);
        $this->assertDatabaseHas('notifications_inbox', ['recipient_id' => $owner->id, 'type' => 'listing.featuring_not_applied']);
        $this->assertDatabaseCount('listing_featurings', 1);
        $this->assertSame(0, Subscription::query()->where('organization_id', $organization->id)->firstOrFail()->remainingUnits(Subscription::FEATURE_FEATURED_LISTING));
    }

    public function test_the_request_needs_credit_and_an_office_listing(): void
    {
        [$office] = $this->officeWithPackage(featuredCredit: 0);
        $this->actingAsCustomer($office);
        $id = $this->draftWithContent($office, Listing::PUBLISHER_OFFICE);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['feature_on_approval' => true])
            ->assertConflict()->assertJsonPath('error.code', 'ALLOWANCE_EXHAUSTED');
        $this->assertSame(Listing::STATUS_DRAFT, Listing::query()->findOrFail($id)->status);
        // Without the request the same listing goes to review.
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', ['feature_on_approval' => false])->assertOk();

        $owner = User::factory()->create();
        $ownerListing = $this->draftWithContent($owner, Listing::PUBLISHER_OWNER);
        $this->postJson('/api/v1/mobile/listings/'.$ownerListing.'/submit', [
            'accepted_terms_version_id' => $this->terms->id, 'feature_on_approval' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['feature_on_approval'], 'error.details');
    }

    /** A listing filled in and ready to submit, as the given publisher. */
    private function draftWithContent(User $user, string $publisher): string
    {
        $this->actingAsCustomer($user);
        $id = (string) $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => $publisher,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->value('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->value('id'),
        ])->assertCreated()->json('data.listing.id');
        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', $this->details())->assertOk();
        for ($i = 0; $i < 3; $i++) {
            $this->post('/api/v1/mobile/listings/'.$id.'/images', [
                'image' => UploadedFile::fake()->image('photo'.$i.'.jpg', 800 + $i, 600),
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        return $id;
    }
}
