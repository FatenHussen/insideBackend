<?php

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;
use Modules\Listings\Tests\Feature\ListingTestHelpers;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Tests\TestCase;

/**
 * FR-SRCH-10: the public office directory and the favourite flag on an
 * office page. The directory shows exactly the offices whose page is public.
 */
class PublicOfficeDirectoryTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
    }

    public function test_directory_shows_public_offices_badge_holders_first_then_by_visible_listings(): void
    {
        [, $badgeHolder] = $this->officeWithPackage();
        $busy = $this->office('مكتب النخبة');
        $quiet = $this->office('مكتب الأمل');
        $alsoQuiet = $this->office('مكتب البيان');
        $suspended = $this->office('مكتب موقوف', ['account_status' => 'suspended']);
        $unverified = $this->office('مكتب قيد التحقق', ['verification_status' => 'pending']);
        $this->officeListing($busy);
        $this->officeListing($busy);
        $this->officeListing($busy, ['hidden_at' => now(), 'hidden_reason' => 'availability']);
        $this->officeListing($quiet);
        $this->officeListing($alsoQuiet);
        $this->officeListing($suspended);

        $items = $this->getJson('/api/v1/public/offices')->assertOk()
            ->assertJsonPath('data.pagination.total', 4)
            ->json('data.items');

        // Badge first, then most visible listings, then by name.
        $this->assertSame([$badgeHolder->id, $busy->id, $quiet->id, $alsoQuiet->id], array_column($items, 'id'));
        $this->assertSame([true, false, false, false], array_column($items, 'verified_badge'));
        // The hidden listing is not counted.
        $this->assertSame([0, 2, 1, 1], array_column($items, 'listings_count'));
        $this->assertSame(['id', 'slug', 'commercial_name', 'logo_url', 'cover_url', 'region', 'verified_badge', 'listings_count', 'member_since'], array_keys($items[1]));
        $this->assertNotContains($unverified->id, array_column($items, 'id'));
        // «على Inside منذ …» on each card.
        $this->assertNotContains(null, array_column($items, 'member_since'));

        // The same rule governs the office page itself.
        $this->getJson('/api/v1/public/offices/'.$suspended->slug)->assertNotFound();
        $this->getJson('/api/v1/public/offices/'.$unverified->slug)->assertNotFound();
        $this->getJson('/api/v1/public/offices/'.$busy->slug)->assertOk();
    }

    public function test_directory_filters_by_region_governorate_and_name(): void
    {
        $mazzeh = Region::query()->where('code', 'damascus-mazzeh')->firstOrFail();
        $malki = Region::query()->where('code', 'damascus-malki')->firstOrFail();
        $damascus = Region::query()->where('code', 'damascus')->firstOrFail();
        $aleppoCity = Region::query()->where('code', 'aleppo-city')->firstOrFail();
        $inMazzeh = $this->office('مكتب الخير للعقارات', ['region_id' => $mazzeh->id, 'cover_path' => 'organizations/covers/khair.jpg', 'logo_path' => 'organizations/logos/khair.png']);
        $inMalki = $this->office('مكتب الورد للعقارات', ['region_id' => $malki->id]);
        $inDamascus = $this->office('مكتب دمشق', ['region_id' => $damascus->id]);
        $this->office('مكتب حلب', ['region_id' => $aleppoCity->id]);
        $this->office('مكتب بلا منطقة');

        $item = $this->getJson('/api/v1/public/offices?region_id='.$mazzeh->id)->assertOk()
            ->assertJsonCount(1, 'data.items')->json('data.items.0');
        $this->assertSame($inMazzeh->id, $item['id']);
        $this->assertSame([
            'id' => $mazzeh->id, 'name_ar' => 'المزة', 'name_en' => 'Mazzeh',
            'governorate' => ['id' => $damascus->id, 'name_ar' => 'دمشق', 'name_en' => 'Damascus'],
        ], $item['region']);
        $this->assertSame(route('api.v1.public.organizations.logo', $inMazzeh->id), $item['logo_url']);
        $this->assertSame(Route::has('api.v1.public.organizations.cover') ? route('api.v1.public.organizations.cover', ['organization' => $inMazzeh->id]) : null, $item['cover_url']);

        $ids = array_column($this->getJson('/api/v1/public/offices?governorate_id='.$damascus->id)->assertOk()->json('data.items'), 'id');
        sort($ids);
        $expected = [$inMazzeh->id, $inMalki->id, $inDamascus->id];
        sort($expected);
        $this->assertSame($expected, $ids);

        $this->getJson('/api/v1/public/offices?q='.urlencode('الورد'))->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $inMalki->id)
            ->assertJsonPath('data.items.0.cover_url', null)
            ->assertJsonPath('data.items.0.logo_url', null);
        $this->getJson('/api/v1/public/offices?governorate_id='.$damascus->id.'&q='.urlencode('دمشق'))->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.region.governorate', null);
        $this->getJson('/api/v1/public/offices?q='.urlencode('%%'))->assertOk()->assertJsonCount(0, 'data.items');

        $this->getJson('/api/v1/public/offices?per_page=2&page=3')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination', ['current_page' => 3, 'per_page' => 2, 'total' => 5, 'last_page' => 3]);
    }

    public function test_directory_rejects_invalid_filters(): void
    {
        $this->getJson('/api/v1/public/offices?per_page=51')->assertUnprocessable();
        $this->getJson('/api/v1/public/offices?per_page=0')->assertUnprocessable();
        $this->getJson('/api/v1/public/offices?q=a')->assertUnprocessable();
        $this->getJson('/api/v1/public/offices?region_id='.Str::uuid())->assertUnprocessable();
        $this->getJson('/api/v1/public/offices?governorate_id=not-a-uuid')->assertUnprocessable();
    }

    public function test_office_page_flags_saved_listings_only_for_a_signed_in_seeker(): void
    {
        $office = $this->office('مكتب الخير');
        $saved = $this->officeListing($office);
        $other = $this->officeListing($office);
        $seeker = User::factory()->create();
        ListingFavorite::query()->create(['user_id' => $seeker->id, 'listing_id' => $saved->id, 'favorited_at' => now()]);
        $headers = ['Authorization' => 'Bearer '.$seeker->createToken('mobile-device', ['customer'])->plainTextToken];

        $listings = $this->getJson('/api/v1/public/offices/'.$office->slug, $headers)->assertOk()->collect('data.listings')->keyBy('id');
        $this->assertTrue($listings->get($saved->id)['is_favorited']);
        $this->assertFalse($listings->get($other->id)['is_favorited']);
        $this->assertSame('apartment', $listings->get($saved->id)['property_type']['code']);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/offices/'.$office->slug)->assertOk()
            ->assertJsonMissingPath('data.listings.0.is_favorited');
    }

    /** @param array<string, mixed> $overrides */
    private function office(string $name, array $overrides = []): Organization
    {
        $organization = new Organization;
        $organization->forceFill($overrides + [
            'owner_user_id' => User::factory()->create()->id,
            'slug' => 'office-'.bin2hex(random_bytes(4)),
            'commercial_name' => $name,
            'commercial_registration_number' => 'CR '.random_int(1000, 9999),
            'commercial_registration_hash' => hash('sha256', (string) random_int(1, PHP_INT_MAX)),
            'address' => 'Damascus',
            'contact_numbers' => ['+963944000111'],
            'verification_status' => 'verified',
            'account_status' => 'active',
            'verified_at' => now(),
        ])->save();

        return $organization;
    }

    /** @param array<string, mixed> $overrides */
    private function officeListing(Organization $organization, array $overrides = []): Listing
    {
        $listing = new Listing;
        $listing->forceFill($overrides + [
            'reference' => 'LST-'.strtoupper(Str::random(8)),
            'owner_user_id' => $organization->owner_user_id,
            'organization_id' => $organization->id,
            'publisher_type' => Listing::PUBLISHER_OFFICE,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->firstOrFail()->id,
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->firstOrFail()->id,
            'region_id' => Region::query()->where('code', 'damascus-mazzeh')->firstOrFail()->id,
            'title_ar' => 'عقار مكتب',
            'price_amount' => '100000.0000',
            'price_currency' => 'USD',
            'status' => Listing::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $listing->save();

        return $listing;
    }
}
