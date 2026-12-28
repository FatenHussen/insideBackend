<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Tests\TestCase;

/**
 * The dashboard listing list: a partial text search over reference and titles,
 * and a page size the dashboard chooses within 1–100.
 */
class StaffListingIndexTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_staff_search_listings_by_partial_reference_or_title(): void
    {
        $this->listingRow('LST-SRCH-000001', 'شقة في المزة', 'Mezzeh apartment');
        $this->listingRow('LST-SRCH-000002', 'محل في الحمرا', null);
        $this->listingRow('LST-OTHR-000003', 'أرض زراعية', 'Farm land 100%');
        $this->signInStaff('admin');

        $this->getJson('/api/v1/admin/listings?search=SRCH')->assertOk()->assertJsonPath('data.pagination.total', 2);
        $this->getJson('/api/v1/admin/listings?search=المزة')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.reference', 'LST-SRCH-000001');
        $this->getJson('/api/v1/admin/listings?search=mezzeh')->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/v1/admin/listings?search=Farm')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.reference', 'LST-OTHR-000003');
        $this->getJson('/api/v1/admin/listings?search=x')->assertUnprocessable();
    }

    public function test_new_listings_are_numbered_in_sequence_and_old_references_still_match(): void
    {
        $renumbered = $this->listingRow('IN-10001', 'شقة قديمة', null);
        $renumbered->forceFill(['reference_number' => 10001, 'legacy_reference' => 'LST-00012345'])->save();
        $owner = User::factory()->create();
        $this->actingAsCustomer($owner);
        $create = fn (): string => (string) $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => Listing::PUBLISHER_OWNER,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->valueOrFail('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->valueOrFail('id'),
        ])->assertCreated()->json('data.listing.reference');

        $this->assertSame('IN-10002', $create());
        $this->assertSame('IN-10003', $create());
        $this->assertSame(10003, Listing::query()->where('reference', 'IN-10003')->value('reference_number'));

        $this->signInStaff('admin');
        $this->getJson('/api/v1/admin/listings?reference=lst-00012345')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.reference', 'IN-10001');
        $this->getJson('/api/v1/admin/listings?search=00012345')->assertOk()->assertJsonPath('data.pagination.total', 1);
    }

    public function test_the_dashboard_chooses_the_page_size_within_bounds(): void
    {
        foreach (range(1, 3) as $number) {
            $this->listingRow('LST-PAGE-00000'.$number, 'عقار '.$number, null);
        }
        $this->signInStaff('admin');

        $this->getJson('/api/v1/admin/listings?per_page=2')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 2)
            ->assertJsonPath('data.pagination.last_page', 2)
            ->assertJsonCount(2, 'data.items');
        $this->getJson('/api/v1/admin/listings')->assertOk()->assertJsonPath('data.pagination.per_page', 25);
        $this->getJson('/api/v1/admin/listings?per_page=101')->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page'], 'error.details');
        $this->getJson('/api/v1/admin/listings?per_page=0')->assertUnprocessable();
    }

    private function listingRow(string $reference, string $titleAr, ?string $titleEn): Listing
    {
        $listing = new Listing;
        $listing->forceFill([
            'reference' => $reference, 'owner_user_id' => User::factory()->create()->id,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->valueOrFail('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->valueOrFail('id'),
            'region_id' => Region::query()->valueOrFail('id'),
            'title_ar' => $titleAr, 'title_en' => $titleEn, 'price_amount' => '100000.0000', 'price_currency' => 'USD',
            'area_sqm' => 120, 'status' => Listing::STATUS_PUBLISHED, 'published_at' => now(),
        ])->save();

        return $listing;
    }
}
