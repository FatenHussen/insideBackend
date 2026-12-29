<?php

namespace Modules\Search\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyAttributeSeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAttributeValue;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;
use Tests\TestCase;

/**
 * FR-SRCH-01/02/03/04: the public search, its filters, its ordering and the
 * seeker's favorites. The non-public scope must stay invisible under every
 * filter combination.
 */
class PublicListingSearchTest extends TestCase
{
    use RefreshDatabase;

    private Region $damascus;

    private Region $mazzeh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
        $this->damascus = Region::query()->where('code', 'damascus')->firstOrFail();
        $this->mazzeh = Region::query()->where('code', 'damascus-mazzeh')->firstOrFail();
    }

    public function test_only_published_listings_inside_their_window_are_publicly_readable(): void
    {
        $published = $this->listing(['status' => Listing::STATUS_PUBLISHED]);
        $draft = $this->listing(['status' => Listing::STATUS_DRAFT]);
        $pending = $this->listing(['status' => Listing::STATUS_PENDING_REVIEW]);
        $rejected = $this->listing(['status' => Listing::STATUS_REJECTED]);
        $hidden = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'hidden_at' => now()->subDay()]);
        $archived = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'archived_at' => now()->subDay()]);
        $expired = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'expires_at' => now()->subHour()]);

        $response = $this->getJson('/api/v1/public/listings')->assertOk();

        $this->assertSame([$published->id], array_column($response->json('data.items'), 'id'));

        // Each excluded listing is also unreachable by direct id.
        foreach ([$draft, $pending, $rejected, $hidden, $archived, $expired] as $invisible) {
            $this->getJson('/api/v1/public/listings/'.$invisible->id)->assertNotFound();
        }
        $this->getJson('/api/v1/public/listings/'.$published->id)->assertOk()
            ->assertJsonPath('data.listing.id', $published->id);
    }

    public function test_public_payload_never_exposes_owner_identity_or_contact_details(): void
    {
        $owner = User::factory()->create(['phone' => '+963944123456', 'display_name' => 'Private Owner']);
        $listing = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'owner_user_id' => $owner->id]);

        $content = (string) $this->getJson('/api/v1/public/listings/'.$listing->id)->assertOk()->getContent();

        // BR-34 / FR-SRCH-08: no personal number or owner identity in a card.
        $this->assertStringNotContainsString($owner->phone, $content);
        $this->assertStringNotContainsString($owner->display_name, $content);
        $this->assertStringNotContainsString($owner->id, $content);
        $this->getJson('/api/v1/public/listings/'.$listing->id)->assertJsonMissingPath('data.listing.owner_user_id');
    }

    public function test_governorate_filter_includes_its_regions_while_a_region_filter_is_exact(): void
    {
        $inMazzeh = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'region_id' => $this->mazzeh->id]);
        $inGovernorate = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'region_id' => $this->damascus->id]);
        $aleppo = Region::query()->where('code', 'aleppo')->firstOrFail();
        $inAleppo = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'region_id' => $aleppo->id]);

        // Choosing a governorate matches listings filed under its districts.
        $ids = array_column($this->getJson('/api/v1/public/listings?governorate_id='.$this->damascus->id)->assertOk()->json('data.items'), 'id');
        sort($ids);
        $expected = [$inMazzeh->id, $inGovernorate->id];
        sort($expected);
        $this->assertSame($expected, $ids);
        $this->assertNotContains($inAleppo->id, $ids);

        // Choosing a specific region is exact.
        $this->getJson('/api/v1/public/listings?region_id='.$this->mazzeh->id)->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $inMazzeh->id);
    }

    public function test_purpose_and_multiple_type_chips_narrow_the_results(): void
    {
        $sale = PropertyPurpose::query()->where('code', 'sale')->firstOrFail();
        $rent = PropertyPurpose::query()->where('code', 'rent')->firstOrFail();
        $apartment = PropertyType::query()->where('code', 'apartment')->firstOrFail();
        $villa = PropertyType::query()->where('code', 'villa')->firstOrFail();
        $land = PropertyType::query()->where('code', 'land')->firstOrFail();

        $saleApartment = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'purpose_id' => $sale->id, 'property_type_id' => $apartment->id]);
        $saleVilla = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'purpose_id' => $sale->id, 'property_type_id' => $villa->id]);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'purpose_id' => $sale->id, 'property_type_id' => $land->id]);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'purpose_id' => $rent->id, 'property_type_id' => $apartment->id]);

        $ids = array_column($this->getJson(
            '/api/v1/public/listings?purpose_id='.$sale->id.'&property_type_ids[]='.$apartment->id.'&property_type_ids[]='.$villa->id
        )->assertOk()->json('data.items'), 'id');

        sort($ids);
        $expected = [$saleApartment->id, $saleVilla->id];
        sort($expected);
        $this->assertSame($expected, $ids);
    }

    public function test_room_floor_area_and_furnishing_filters_apply_as_ranges(): void
    {
        $match = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'rooms' => 3, 'floor' => 2, 'area_sqm' => 150, 'furnishing' => Listing::FURNISHING_FURNISHED]);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'rooms' => 1, 'floor' => 2, 'area_sqm' => 150, 'furnishing' => Listing::FURNISHING_FURNISHED]);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'rooms' => 3, 'floor' => 9, 'area_sqm' => 150, 'furnishing' => Listing::FURNISHING_FURNISHED]);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'rooms' => 3, 'floor' => 2, 'area_sqm' => 400, 'furnishing' => Listing::FURNISHING_FURNISHED]);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'rooms' => 3, 'floor' => 2, 'area_sqm' => 150, 'furnishing' => Listing::FURNISHING_UNFURNISHED]);

        $this->getJson('/api/v1/public/listings?rooms_min=2&rooms_max=4&floor_min=1&floor_max=5&area_min=100&area_max=200&furnishing[]='.Listing::FURNISHING_FURNISHED)
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $match->id);
    }

    public function test_furnishing_accepts_several_states_at_once(): void
    {
        $furnished = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'furnishing' => Listing::FURNISHING_FURNISHED]);
        $semi = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'furnishing' => Listing::FURNISHING_SEMI_FURNISHED]);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'furnishing' => Listing::FURNISHING_UNFURNISHED]);

        $ids = array_column($this->getJson(
            '/api/v1/public/listings?furnishing[]='.Listing::FURNISHING_FURNISHED.'&furnishing[]='.Listing::FURNISHING_SEMI_FURNISHED
        )->assertOk()->json('data.items'), 'id');

        sort($ids);
        $expected = [$furnished->id, $semi->id];
        sort($expected);
        $this->assertSame($expected, $ids);
    }

    public function test_price_range_filters_within_one_currency_and_requires_it(): void
    {
        $inRange = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'price_amount' => '120000.0000', 'price_currency' => 'USD']);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'price_amount' => '20000.0000', 'price_currency' => 'USD']);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'price_amount' => '900000.0000', 'price_currency' => 'USD']);
        // Same numeric amount in another currency must not be compared.
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'price_amount' => '120000.0000', 'price_currency' => 'SYP']);

        $this->getJson('/api/v1/public/listings?price_min=50000&price_max=250000&price_currency=USD')
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $inRange->id);

        // GAP-011: a bound without a currency would compare across currencies.
        $this->getJson('/api/v1/public/listings?price_min=50000')->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?price_min=250000&price_max=50000&price_currency=USD')->assertUnprocessable();
    }

    public function test_featured_listings_lead_every_ordering(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02T10:00:00Z'));
        $expensiveFeatured = $this->listing([
            'status' => Listing::STATUS_PUBLISHED, 'price_amount' => '500000.0000', 'price_currency' => 'USD',
            'published_at' => now()->subMonth(), 'featured_until' => now()->addWeek(),
        ]);
        $cheapRecent = $this->listing([
            'status' => Listing::STATUS_PUBLISHED, 'price_amount' => '10000.0000', 'price_currency' => 'USD',
            'published_at' => now(),
        ]);

        // Even ascending by price, the featured listing is placed first.
        $this->getJson('/api/v1/public/listings?sort=price_asc')->assertOk()
            ->assertJsonPath('data.items.0.id', $expensiveFeatured->id)
            ->assertJsonPath('data.items.0.is_featured', true)
            ->assertJsonPath('data.items.1.id', $cheapRecent->id);
        // «عرض الكل» under the home screen's featured section pages through featured listings only.
        $this->getJson('/api/v1/public/listings?featured_only=1')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $expensiveFeatured->id);
        $this->getJson('/api/v1/public/listings?featured_only=0')->assertOk()->assertJsonPath('data.pagination.total', 2);
        $this->getJson('/api/v1/public/listings?featured_only=maybe')->assertUnprocessable();

        // An elapsed feature window stops leading.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-02T10:00:00Z'));
        $this->getJson('/api/v1/public/listings?sort=price_asc')->assertOk()
            ->assertJsonPath('data.items.0.id', $cheapRecent->id)
            ->assertJsonPath('data.items.0.is_featured', false);
        $this->getJson('/api/v1/public/listings?featured_only=1')->assertOk()->assertJsonPath('data.pagination.total', 0);

        CarbonImmutable::setTestNow();
    }

    public function test_results_can_be_ordered_by_area_in_either_direction(): void
    {
        $unknown = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'area_sqm' => null]);
        $small = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'area_sqm' => 80]);
        $large = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'area_sqm' => 300]);

        // A listing without an area comes last whichever way the sheet sorts.
        $this->getJson('/api/v1/public/listings?sort=area_asc')->assertOk()
            ->assertJsonPath('data.items.0.id', $small->id)->assertJsonPath('data.items.1.id', $large->id)
            ->assertJsonPath('data.items.2.id', $unknown->id);
        $this->getJson('/api/v1/public/listings?sort=area_desc')->assertOk()
            ->assertJsonPath('data.items.0.id', $large->id)->assertJsonPath('data.items.1.id', $small->id)
            ->assertJsonPath('data.items.2.id', $unknown->id);
    }

    /** FR-SRCH-02: an attribute the dashboard marks filterable for a type becomes a search filter. */
    public function test_attributes_marked_filterable_for_a_type_filter_the_search(): void
    {
        $this->seed(PropertyAttributeSeeder::class);
        $apartment = PropertyType::query()->where('code', 'apartment')->firstOrFail();
        $finishing = AttributeDefinition::query()->where('code', 'finishing')->firstOrFail();
        $pool = AttributeDefinition::query()->where('code', 'has_pool')->firstOrFail();
        $acUnits = AttributeDefinition::query()->where('code', 'ac_units')->firstOrFail();

        $deluxe = $this->listing(['status' => Listing::STATUS_PUBLISHED]);
        $this->attributeValue($deluxe, $finishing, ['option_id' => $finishing->options()->where('code', 'deluxe')->value('id')]);
        $this->attributeValue($deluxe, $pool, ['boolean_value' => true]);
        $this->attributeValue($deluxe, $acUnits, ['numeric_value' => '4']);
        $unfinished = $this->listing(['status' => Listing::STATUS_PUBLISHED]);
        $this->attributeValue($unfinished, $finishing, ['option_id' => $finishing->options()->where('code', 'unfinished')->value('id')]);
        $this->attributeValue($unfinished, $acUnits, ['numeric_value' => '1']);
        $unstated = $this->listing(['status' => Listing::STATUS_PUBLISHED]);

        // «الإكساء» is a search filter from the start (Figma 1:1875); the
        // direction is not marked filterable: rejected, not silently ignored.
        $this->assertTrue((bool) DB::table('catalog_property_type_attributes')
            ->where(['property_type_id' => $apartment->id, 'attribute_definition_id' => $finishing->id])->value('is_filterable'));
        $this->getJson('/api/v1/public/listings?attributes[direction]=south')->assertUnprocessable()
            ->assertJsonValidationErrors(['attributes.direction'], 'error.details');

        foreach ([$pool, $acUnits] as $definition) {
            DB::table('catalog_property_type_attributes')
                ->where(['property_type_id' => $apartment->id, 'attribute_definition_id' => $definition->id])
                ->update(['is_filterable' => true]);
        }

        $ids = fn (string $query): array => array_column($this->getJson('/api/v1/public/listings?'.$query)->assertOk()->json('data.items'), 'id');
        $this->assertSame([$deluxe->id], $ids('attributes[finishing]=deluxe'));
        $this->assertEqualsCanonicalizing([$deluxe->id, $unfinished->id], $ids('attributes[finishing]=deluxe,unfinished'));
        $this->assertEqualsCanonicalizing([$deluxe->id, $unfinished->id], $ids('attributes[finishing][]=deluxe&attributes[finishing][]=unfinished'));
        $this->assertSame([$deluxe->id], $ids('attributes[has_pool]=1'));
        $this->assertEqualsCanonicalizing([$unfinished->id, $unstated->id], $ids('attributes[has_pool]=0'));
        $this->assertSame([$deluxe->id], $ids('attributes[ac_units][min]=2'));
        $this->assertSame([$unfinished->id], $ids('attributes[ac_units][max]=2&property_type_id='.$apartment->id));
        // Filters combine with each other and with the fixed filters.
        $this->assertSame([], $ids('attributes[finishing]=unfinished&attributes[has_pool]=1'));

        // Unknown codes, mismatched values and types the attribute is not a filter for are rejected.
        $land = PropertyType::query()->where('code', 'land')->firstOrFail();
        $this->getJson('/api/v1/public/listings?attributes[finishing]=marble')->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?attributes[has_pool]=maybe')->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?attributes[ac_units]=3')->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?attributes[ac_units][min]=5&attributes[ac_units][max]=2')->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?attributes[owner_phone]=1')->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?attributes[finishing]=deluxe&property_type_id='.$land->id)->assertUnprocessable()
            ->assertJsonValidationErrors(['attributes.finishing'], 'error.details');

        // A deactivated attribute stops being a filter.
        $finishing->forceFill(['is_active' => false])->save();
        $this->getJson('/api/v1/public/listings?attributes[finishing]=deluxe')->assertUnprocessable();
    }

    public function test_text_search_treats_wildcards_literally(): void
    {
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'title_ar' => 'منزل في المزة']);
        $this->listing(['status' => Listing::STATUS_PUBLISHED, 'title_ar' => 'فيلا في الصبورة']);

        $this->getJson('/api/v1/public/listings?query='.urlencode('المزة'))->assertOk()->assertJsonCount(1, 'data.items');
        // A LIKE wildcard must not match everything.
        $this->getJson('/api/v1/public/listings?query='.urlencode('%%'))->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_search_rejects_inactive_catalog_references_and_client_scope_overrides(): void
    {
        $this->listing(['status' => Listing::STATUS_PUBLISHED]);
        $inactive = Region::query()->where('code', 'aleppo')->firstOrFail();
        $inactive->forceFill(['is_active' => false])->save();

        $this->getJson('/api/v1/public/listings?region_id='.$inactive->id)->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?region_id='.Str::uuid())->assertUnprocessable();
        // The public scope is not client-selectable.
        $this->getJson('/api/v1/public/listings?status=draft')->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?sort=owner_phone')->assertUnprocessable();
        $this->getJson('/api/v1/public/listings?per_page=5000')->assertUnprocessable();
    }

    public function test_home_sections_separate_featured_from_recent_listings(): void
    {
        $featured = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'featured_until' => now()->addWeek(), 'published_at' => now()->subMonth()]);
        $recent = $this->listing(['status' => Listing::STATUS_PUBLISHED, 'published_at' => now()]);
        $this->listing(['status' => Listing::STATUS_DRAFT]);

        $response = $this->getJson('/api/v1/public/listings/home')->assertOk();

        $this->assertSame([$featured->id], array_column($response->json('data.featured'), 'id'));
        $this->assertSame([$recent->id, $featured->id], array_column($response->json('data.recent'), 'id'));
    }

    public function test_seeker_saves_and_removes_a_favorite_idempotently(): void
    {
        $listing = $this->listing(['status' => Listing::STATUS_PUBLISHED]);
        $seeker = User::factory()->create();
        Sanctum::actingAs($seeker, ['customer']);

        $this->putJson('/api/v1/mobile/favorites/'.$listing->id)->assertCreated();
        // Saving twice must not duplicate the row.
        $this->putJson('/api/v1/mobile/favorites/'.$listing->id)->assertCreated();
        $this->assertDatabaseCount('listing_favorites', 1);

        $this->getJson('/api/v1/mobile/favorites')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $listing->id)
            ->assertJsonPath('data.items.0.is_favorited', true);

        $this->deleteJson('/api/v1/mobile/favorites/'.$listing->id)->assertOk();
        // Removing twice is also safe.
        $this->deleteJson('/api/v1/mobile/favorites/'.$listing->id)->assertOk();
        $this->assertDatabaseCount('listing_favorites', 0);
    }

    public function test_favorites_require_authentication_and_a_public_listing(): void
    {
        $hidden = $this->listing(['status' => Listing::STATUS_DRAFT]);

        $this->putJson('/api/v1/mobile/favorites/'.$hidden->id)->assertUnauthorized();
        $this->getJson('/api/v1/mobile/favorites')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(), ['customer']);
        // A non-public listing cannot be saved.
        $this->putJson('/api/v1/mobile/favorites/'.$hidden->id)->assertNotFound();
        $this->assertDatabaseCount('listing_favorites', 0);
    }

    public function test_another_seeker_never_sees_someone_elses_favorite_flag(): void
    {
        $listing = $this->listing(['status' => Listing::STATUS_PUBLISHED]);
        $owner = User::factory()->create();
        Sanctum::actingAs($owner, ['customer']);
        $this->putJson('/api/v1/mobile/favorites/'.$listing->id)->assertCreated();

        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->getJson('/api/v1/public/listings')->assertOk()->assertJsonPath('data.items.0.is_favorited', false);
        $this->getJson('/api/v1/mobile/favorites')->assertOk()->assertJsonCount(0, 'data.items');

        // An unauthenticated read carries no favorite flag at all.
        $this->getJson('/api/v1/public/listings')->assertOk();
    }

    /**
     * The mobile app sends a real bearer token to the public routes, which
     * carry no auth middleware. Sanctum::actingAs would mask a guard mismatch,
     * so this issues a genuine personal access token instead.
     */
    public function test_public_reads_flag_favorites_for_a_real_bearer_token(): void
    {
        $listing = $this->listing(['status' => Listing::STATUS_PUBLISHED]);
        $seeker = User::factory()->create();
        ListingFavorite::query()->create(['user_id' => $seeker->id, 'listing_id' => $listing->id, 'favorited_at' => now()]);
        $headers = ['Authorization' => 'Bearer '.$seeker->createToken('mobile-device', ['customer'])->plainTextToken];

        $this->getJson('/api/v1/public/listings', $headers)->assertOk()
            ->assertJsonPath('data.items.0.is_favorited', true);
        $this->getJson('/api/v1/public/listings/'.$listing->id, $headers)->assertOk()
            ->assertJsonPath('data.listing.is_favorited', true);
        $this->getJson('/api/v1/public/listings/home', $headers)->assertOk()
            ->assertJsonPath('data.recent.0.is_favorited', true);
    }

    public function test_public_reads_omit_the_favorite_flag_for_anonymous_invalid_or_suspended_callers(): void
    {
        $listing = $this->listing(['status' => Listing::STATUS_PUBLISHED]);
        $suspended = User::factory()->create(['status' => 'suspended']);
        $suspendedToken = $suspended->createToken('mobile-device', ['customer'])->plainTextToken;

        $this->getJson('/api/v1/public/listings')->assertOk()
            ->assertJsonMissingPath('data.items.0.is_favorited');
        $this->getJson('/api/v1/public/listings', ['Authorization' => 'Bearer 999|not-a-real-token'])->assertOk()
            ->assertJsonMissingPath('data.items.0.is_favorited');
        $this->getJson('/api/v1/public/listings/'.$listing->id, ['Authorization' => 'Bearer '.$suspendedToken])->assertOk()
            ->assertJsonMissingPath('data.listing.is_favorited');
    }

    /** @param  array<string, mixed>  $value */
    private function attributeValue(Listing $listing, AttributeDefinition $definition, array $value): void
    {
        $record = new ListingAttributeValue;
        $record->forceFill(['listing_id' => $listing->id, 'attribute_definition_id' => $definition->id] + $value)->save();
    }

    /** @param array<string, mixed> $overrides */
    private function listing(array $overrides = []): Listing
    {
        static $sequence = 0;
        $sequence++;

        $listing = new Listing;
        $listing->forceFill($overrides + [
            'reference' => 'LST-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
            'owner_user_id' => User::factory()->create()->id,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->firstOrFail()->id,
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->firstOrFail()->id,
            'region_id' => $this->mazzeh->id,
            'title_ar' => 'عقار للاختبار رقم '.$sequence,
            'price_amount' => '100000.0000',
            'price_currency' => 'USD',
            'rooms' => 3,
            'floor' => 2,
            'furnishing' => Listing::FURNISHING_FURNISHED,
            'area_sqm' => 150,
            'status' => Listing::STATUS_DRAFT,
            'published_at' => now(),
        ]);
        $listing->save();

        return $listing;
    }
}
