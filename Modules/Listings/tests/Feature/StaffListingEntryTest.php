<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Tests\TestCase;

/**
 * Dashboard «إضافة عقار»: the team enters a listing for an existing owner or
 * office and publishes it at once, under the app's rules, without the review
 * queue, and every step is audited.
 */
class StaffListingEntryTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_admin_publishes_an_owner_listing_after_confirming_the_terms_by_phone(): void
    {
        $owner = User::factory()->create();
        $staff = $this->signInStaff('admin');

        $id = $this->enterListing(['publisher_type' => Listing::PUBLISHER_OWNER, 'owner_user_id' => $owner->id]);
        $this->postJson('/api/v1/admin/listings/'.$id.'/publish', ['note' => 'اتصلت بالمالك'])
            ->assertUnprocessable()->assertJsonPath('error.details.terms_confirmed.0', fn ($message): bool => is_string($message));

        $this->postJson('/api/v1/admin/listings/'.$id.'/publish', ['terms_confirmed' => true, 'note' => 'قرأت الشروط للمالك هاتفياً ووافق'])
            ->assertOk()
            ->assertJsonPath('data.listing.status', Listing::STATUS_PUBLISHED)
            ->assertJsonPath('data.listing.is_public', true)
            ->assertJsonPath('data.listing.owner_user_id', $owner->id)
            ->assertJsonPath('data.listing.created_by_staff_id', $staff->id);

        $this->assertDatabaseMissing('moderation_review_tasks', ['listing_id' => $id]);
        $this->assertDatabaseHas('brokerage_consents', [
            'terms_version_id' => $this->terms->id, 'user_id' => $owner->id, 'accepted_user_agent' => 'staff-phone-confirmation:'.$staff->id,
        ]);
        foreach (['listing.created_by_staff', 'listing.draft_updated_by_staff', 'listing.image_added_by_staff', 'listing.published_by_staff'] as $event) {
            $this->assertDatabaseHas('audit_logs', ['event_type' => $event, 'target_id' => $id]);
        }

        // The owner sees it among their listings, as if published from the app.
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/listings/'.$id)->assertOk()->assertJsonPath('data.listing.id', $id);
        $this->signInStaff('admin');
        $this->getJson('/api/v1/admin/listings?created_by_staff=1')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $id);
    }

    public function test_admin_publishes_for_an_office_within_its_package(): void
    {
        [, $organization] = $this->officeWithPackage(listingLimit: 1);
        $this->signInStaff('admin');

        $id = $this->enterListing(['publisher_type' => Listing::PUBLISHER_OFFICE, 'organization_id' => $organization->id]);
        $this->postJson('/api/v1/admin/listings/'.$id.'/publish', ['note' => 'بطلب من المكتب'])
            ->assertOk()
            ->assertJsonPath('data.listing.status', Listing::STATUS_PUBLISHED)
            ->assertJsonPath('data.listing.organization_id', $organization->id);

        // The package allows one active listing, so a second one is refused.
        $this->postJson('/api/v1/admin/listings', $this->step1(['publisher_type' => Listing::PUBLISHER_OFFICE, 'organization_id' => $organization->id]))
            ->assertStatus(409)->assertJsonPath('error.code', 'LISTING_LIMIT_REACHED');
    }

    public function test_incomplete_listing_stays_a_draft(): void
    {
        $owner = User::factory()->create();
        $this->signInStaff('admin');

        $id = $this->enterListing(['publisher_type' => Listing::PUBLISHER_OWNER, 'owner_user_id' => $owner->id], images: 2);
        $this->postJson('/api/v1/admin/listings/'.$id.'/publish', ['terms_confirmed' => true, 'note' => 'تأكيد هاتفي'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'LISTING_INCOMPLETE');

        $listing = Listing::query()->findOrFail($id);
        $this->assertSame(Listing::STATUS_DRAFT, $listing->status);
        $this->assertNull($listing->pending_revision_id);
    }

    public function test_step_one_requires_the_matching_publisher_and_an_active_owner(): void
    {
        $suspended = User::factory()->create(['status' => 'suspended']);
        $this->signInStaff('admin');

        $this->postJson('/api/v1/admin/listings', $this->step1(['publisher_type' => Listing::PUBLISHER_OWNER]))
            ->assertUnprocessable()->assertJsonPath('error.details.owner_user_id.0', fn ($message): bool => is_string($message));
        $this->postJson('/api/v1/admin/listings', $this->step1(['publisher_type' => Listing::PUBLISHER_OWNER, 'owner_user_id' => $suspended->id]))
            ->assertUnprocessable();
        $this->postJson('/api/v1/admin/listings', $this->step1(['publisher_type' => Listing::PUBLISHER_OFFICE, 'owner_user_id' => $suspended->id]))
            ->assertUnprocessable()->assertJsonPath('error.details.organization_id.0', fn ($message): bool => is_string($message));
    }

    public function test_only_holders_of_the_permission_enter_listings_and_only_staff_entered_ones(): void
    {
        $owner = User::factory()->create();
        $this->signInStaff('reviewer');
        $this->postJson('/api/v1/admin/listings', $this->step1(['publisher_type' => Listing::PUBLISHER_OWNER, 'owner_user_id' => $owner->id]))
            ->assertForbidden();

        // A customer's own listing never accepts the staff wizard.
        $this->actingAsCustomer($owner);
        $own = (string) $this->postJson('/api/v1/mobile/listings', $this->step1(['publisher_type' => Listing::PUBLISHER_OWNER]))
            ->assertCreated()->json('data.listing.id');
        $this->signInStaff('admin');
        $this->patchJson('/api/v1/admin/listings/'.$own.'/draft', ['title_ar' => 'عنوان من الإدارة'])->assertNotFound();
        $this->postJson('/api/v1/admin/listings/'.$own.'/publish', ['terms_confirmed' => true, 'note' => 'محاولة'])->assertNotFound();
    }

    /**
     * Drives steps 1–3 as the signed-in staff member and returns the listing id.
     *
     * @param  array<string, mixed>  $publisher
     */
    private function enterListing(array $publisher, int $images = 3): string
    {
        $id = (string) $this->postJson('/api/v1/admin/listings', $this->step1($publisher))
            ->assertCreated()
            ->assertJsonPath('data.listing.status', Listing::STATUS_DRAFT)
            ->json('data.listing.id');

        $this->patchJson('/api/v1/admin/listings/'.$id.'/draft', $this->details())->assertOk();
        $imageIds = [];
        for ($i = 0; $i < $images; $i++) {
            $imageIds[] = $this->post('/api/v1/admin/listings/'.$id.'/images', ['image' => UploadedFile::fake()->image('photo'.$i.'.jpg', 800 + $i, 600)], ['Accept' => 'application/json'])
                ->assertCreated()->json('data.image.id');
        }
        $this->putJson('/api/v1/admin/listings/'.$id.'/images/order', ['image_ids' => array_reverse($imageIds)])->assertOk();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $publisher
     * @return array<string, mixed>
     */
    private function step1(array $publisher): array
    {
        return $publisher + [
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->valueOrFail('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->valueOrFail('id'),
        ];
    }
}
