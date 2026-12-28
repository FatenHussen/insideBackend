<?php

namespace Modules\Search\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Database\Seeders\PropertyAttributeSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeOption;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAttributeValue;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;
use Modules\Listings\Tests\Feature\ListingTestHelpers;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Tests\TestCase;

/**
 * The listing card and detail page as the app design reads them: catalog
 * names, location, rent period, cover, approximate price, grouped
 * specifications, reference lookup, home sections, saved-listing cards and
 * the WhatsApp hand-off.
 */
class PublicListingPresentationTest extends TestCase
{
    use ListingTestHelpers;
    use RefreshDatabase;

    private Region $damascus;

    private Region $mazzeh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpListingWorld();
        $this->damascus = Region::query()->where('code', 'damascus')->firstOrFail();
        $this->mazzeh = Region::query()->where('code', 'damascus-mazzeh')->firstOrFail();
    }

    public function test_cards_and_detail_carry_catalog_labels_location_period_and_cover(): void
    {
        $id = $this->submitListing(User::factory()->create(), details: ['address_line' => 'أوتوستراد المزة']);
        $this->approve($id);
        $neighborhood = new Neighborhood;
        $neighborhood->forceFill(['region_id' => $this->mazzeh->id, 'code' => 'mazzeh-villas', 'name_ar' => 'فيلات غربية', 'name_en' => 'Western Villas'])->save();
        Listing::query()->whereKey($id)->update(['purpose_id' => $this->purpose('rent')->id, 'neighborhood_id' => $neighborhood->id]);
        $governorateLevel = $this->listing(['region_id' => $this->damascus->id]);
        $this->app['auth']->forgetGuards();

        $items = $this->getJson('/api/v1/public/listings')->assertOk()->collect('data.items')->keyBy('id');
        $card = $items->get($id);
        $this->assertSame(['id' => $this->type('apartment')->id, 'code' => 'apartment', 'name_ar' => 'شقة', 'name_en' => 'Apartment', 'icon_key' => 'apartment'], $card['property_type']);
        $this->assertSame(['id' => $this->purpose('rent')->id, 'code' => 'rent', 'name_ar' => 'إيجار', 'name_en' => 'For rent'], $card['purpose']);
        $this->assertSame([
            'governorate' => ['id' => $this->damascus->id, 'name_ar' => 'دمشق', 'name_en' => 'Damascus'],
            'region' => ['id' => $this->mazzeh->id, 'name_ar' => 'المزة', 'name_en' => 'Mazzeh'],
            'neighborhood' => ['id' => $neighborhood->id, 'name_ar' => 'فيلات غربية', 'name_en' => 'Western Villas'],
            'address_line' => 'أوتوستراد المزة',
        ], $card['location']);
        $this->assertSame('monthly', $card['price']['period']);
        $this->assertNotNull($card['cover_image_url']);
        $this->assertSame($card['images'][0]['url'], $card['cover_image_url']);
        // The id fields stay for existing clients.
        $this->assertSame($this->mazzeh->id, $card['region_id']);

        // A listing filed under the governorate itself has no separate region.
        $governorateCard = $items->get($governorateLevel->id);
        $this->assertSame('دمشق', $governorateCard['location']['governorate']['name_ar']);
        $this->assertNull($governorateCard['location']['region']);
        $this->assertNull($governorateCard['location']['neighborhood']);
        $this->assertNull($governorateCard['price']['period']);
        $this->assertNull($governorateCard['cover_image_url']);

        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.purpose.code', 'rent')
            ->assertJsonPath('data.listing.location.region.name_en', 'Mazzeh')
            ->assertJsonPath('data.listing.cover_image_url', $card['cover_image_url']);
    }

    public function test_price_approximation_uses_the_rate_in_force_in_either_direction(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14T12:00:00Z'));
        $dollars = $this->listing(['price_amount' => '460000.0000', 'price_currency' => 'USD']);
        $pounds = $this->listing(['price_amount' => '1000000.0000', 'price_currency' => 'SYP']);
        $euros = $this->listing(['price_amount' => '1000.0000', 'price_currency' => 'EUR']);

        // No rate has taken effect yet.
        $this->rate('USD', 'SYP', '99999.0000000000', '2026-12-20 00:00:00');
        $this->getJson('/api/v1/public/listings/'.$dollars->id)->assertOk()->assertJsonPath('data.listing.price_approximation', null);

        $this->rate('USD', 'SYP', '12000.0000000000', '2026-11-01 00:00:00');
        $this->rate('USD', 'SYP', '13000.0000000000', '2026-12-01 00:00:00');

        $this->getJson('/api/v1/public/listings/'.$dollars->id)->assertOk()
            ->assertJsonPath('data.listing.price.amount', '460000.0000')
            ->assertJsonPath('data.listing.price_approximation', [
                'amount' => '5980000000', 'currency' => 'SYP', 'rate' => '13000.0000000000',
                'base_currency' => 'USD', 'quote_currency' => 'SYP',
                'effective_at' => '2026-12-01T00:00:00.000000Z', 'is_approximate' => true,
            ]);
        // Divided against the stored direction and rounded half up: 76.92 → 77.
        $items = $this->getJson('/api/v1/public/listings')->assertOk()->collect('data.items')->keyBy('id');
        $this->assertSame('77', $items->get($pounds->id)['price_approximation']['amount']);
        $this->assertSame('USD', $items->get($pounds->id)['price_approximation']['currency']);
        $this->assertNull($items->get($euros->id)['price_approximation']);

        // A newer inverse rate wins.
        $this->rate('SYP', 'USD', '0.0001000000', '2026-12-10 00:00:00');
        $this->getJson('/api/v1/public/listings/'.$dollars->id)->assertOk()
            ->assertJsonPath('data.listing.price_approximation.amount', '4600000000')
            ->assertJsonPath('data.listing.price_approximation.base_currency', 'SYP');

        CarbonImmutable::setTestNow();
    }

    public function test_detail_groups_specifications_with_option_labels_while_cards_omit_them(): void
    {
        $this->seed(PropertyAttributeSeeder::class);
        $listing = $this->listing();
        $this->value($listing, 'finishing', option: 'super_deluxe');
        $this->value($listing, 'ownership_type', option: 'green_tabu');
        $this->value($listing, 'direction', option: 'south');
        $this->value($listing, 'internet_4g', boolean: true);
        $this->value($listing, 'ac_units', numeric: '4.0000');
        $this->value($listing, 'has_pool', boolean: true);
        $this->value($listing, 'has_balcony', boolean: false);
        // A deactivated attribute leaves the public page.
        $this->value($listing, 'prime_location', boolean: true);
        AttributeDefinition::query()->where('code', 'prime_location')->update(['is_active' => false]);

        $specifications = $this->getJson('/api/v1/public/listings/'.$listing->id)->assertOk()->json('data.listing.specifications');

        $this->assertSame(
            // Grouped, then in the property type's display order; a balcony answered "no" is not listed.
            ['finishing', 'ownership_type', 'direction', 'internet_4g', 'ac_units', 'has_pool'],
            array_column($specifications, 'code'),
        );
        $this->assertSame([
            'code' => 'finishing', 'label_ar' => 'الإكساء', 'label_en' => 'Finishing', 'value' => 'super_deluxe',
            'value_label_ar' => 'سوبر ديلوكس', 'value_label_en' => 'Super deluxe', 'unit' => null,
            'display_group' => 'specification', 'icon_key' => 'finishing',
        ], $specifications[0]);
        $this->assertSame(4, $specifications[4]['value']);
        $this->assertSame('facility', $specifications[4]['display_group']);
        $this->assertNull($specifications[4]['value_label_ar']);
        $this->assertTrue($specifications[5]['value']);
        $this->assertSame('wifi', $specifications[3]['icon_key']);

        // Cards stay light: no specifications in search results.
        $this->getJson('/api/v1/public/listings')->assertOk()->assertJsonMissingPath('data.items.0.specifications');
        $this->getJson('/api/v1/public/listings/'.$this->listing()->id)->assertOk()->assertJsonPath('data.listing.specifications', []);
    }

    public function test_reference_lookup_matches_the_detail_page_and_hides_non_public_listings(): void
    {
        $listing = $this->listing(['reference' => 'LST-00012345']);
        $hidden = $this->listing(['reference' => 'LST-00099999', 'hidden_at' => now(), 'hidden_reason' => 'moderation']);
        $draft = $this->listing(['reference' => 'LST-00077777', 'status' => Listing::STATUS_DRAFT]);

        $detail = $this->getJson('/api/v1/public/listings/'.$listing->id)->assertOk()->json('data.listing');
        $this->getJson('/api/v1/public/listings/reference/lst-00012345')->assertOk()
            ->assertJsonPath('data.listing', $detail);
        $this->getJson('/api/v1/public/listings/reference/LST-00012345')->assertOk()->assertJsonPath('data.listing.id', $listing->id);

        foreach ([$hidden->reference, $draft->reference, 'LST-00000000'] as $reference) {
            $this->getJson('/api/v1/public/listings/reference/'.$reference)->assertNotFound()
                ->assertJsonPath('success', false);
        }
    }

    public function test_a_renumbered_listing_opens_by_its_in_number_and_by_its_old_reference(): void
    {
        $listing = $this->listing(['reference' => 'IN-10007', 'reference_number' => 10007, 'legacy_reference' => 'LST-00054321']);

        $this->getJson('/api/v1/public/listings/reference/in-10007')->assertOk()
            ->assertJsonPath('data.listing.id', $listing->id)
            ->assertJsonPath('data.listing.reference', 'IN-10007');
        $this->getJson('/api/v1/public/listings/reference/LST-00054321')->assertOk()
            ->assertJsonPath('data.listing.id', $listing->id)
            ->assertJsonPath('data.listing.reference', 'IN-10007');
        $this->getJson('/api/v1/public/listings/reference/lst-00054321/similar')->assertOk();
    }

    public function test_an_unavailable_listing_suggests_similar_ones_same_region_and_closest_price_first(): void
    {
        $sold = $this->listing(['archived_at' => now(), 'archive_reason' => Listing::ARCHIVE_SOLD]);
        $far = $this->listing(['price_amount' => '500000.0000']);
        $close = $this->listing(['price_amount' => '110000.0000']);
        $otherRegion = $this->listing(['region_id' => Region::query()->where('code', 'damascus-malki')->value('id')]);
        $syp = $this->listing(['price_amount' => '100000.0000', 'price_currency' => 'SYP']);
        $this->listing(['purpose_id' => $this->purpose('rent')->id]);
        $this->listing(['property_type_id' => $this->type('villa')->id]);
        $this->listing(['hidden_at' => now(), 'hidden_reason' => 'moderation']);

        $this->getJson('/api/v1/public/listings/'.$sold->id)->assertNotFound();
        $response = $this->getJson('/api/v1/public/listings/'.$sold->id.'/similar')->assertOk()
            ->assertJsonPath('data.listing.reference', $sold->reference)
            ->assertJsonPath('data.listing.availability', 'archived')
            ->assertJsonPath('data.listing.archive_reason', 'sold')
            ->assertJsonPath('data.listing.title', $sold->title_ar)
            ->assertJsonPath('data.listing.property_type.code', 'apartment')
            ->assertJsonPath('data.listing.purpose.code', 'sale')
            ->assertJsonMissingPath('data.listing.last_price')
            ->assertJsonMissingPath('data.listing.price');
        $seeker = User::factory()->create();
        ListingFavorite::query()->create([
            'user_id' => $seeker->id, 'listing_id' => $sold->id, 'favorited_at' => now(),
        ]);
        $this->actingAsCustomer($seeker);
        $this->getJson('/api/v1/public/listings/'.$sold->id.'/similar')->assertOk()
            ->assertJsonPath('data.listing.last_price.amount', $sold->price_amount);
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        $this->assertSame([$close->id, $far->id, $syp->id, $otherRegion->id], array_column($response->json('data.items'), 'id'));
        $this->assertSame('عقار للاختبار', $response->json('data.items.0.title'));
        // A shared link carries only the reference, in any case.
        $this->getJson('/api/v1/public/listings/reference/'.mb_strtolower((string) $sold->reference).'/similar')->assertOk()
            ->assertJsonPath('data.listing.id', $sold->id)
            ->assertJsonPath('data.listing.archive_reason', 'sold');
        $this->getJson('/api/v1/public/listings/reference/LST-NOPE/similar')->assertNotFound();

        $this->getJson('/api/v1/public/listings/'.$close->id.'/similar')->assertOk()
            ->assertJsonPath('data.listing.availability', 'available')
            ->assertJsonPath('data.listing.archive_reason', null)
            ->assertJsonMissingPath('data.listing.title');
        // A listing removed with its owner's account is unavailable, with nothing more to show.
        $removed = $this->listing(['archived_at' => now(), 'archive_reason' => 'account_deleted']);
        $this->getJson('/api/v1/public/listings/'.$removed->id.'/similar')->assertOk()
            ->assertJsonPath('data.listing.availability', 'unavailable')
            ->assertJsonPath('data.listing.archive_reason', null)
            ->assertJsonMissingPath('data.listing.title');
        $neverPublished = $this->listing(['status' => Listing::STATUS_DRAFT, 'published_at' => null]);
        $this->getJson('/api/v1/public/listings/'.$neverPublished->id.'/similar')->assertNotFound();
        $this->getJson('/api/v1/public/listings/'.Str::uuid().'/similar')->assertNotFound();
    }

    public function test_home_adds_newest_sale_and_rent_sections(): void
    {
        $oldSale = $this->listing(['published_at' => now()->subDays(3)]);
        $newSale = $this->listing(['published_at' => now()->subDay()]);
        $rent = $this->listing(['purpose_id' => $this->purpose('rent')->id, 'published_at' => now()->subDays(2)]);
        $this->listing(['purpose_id' => $this->purpose('rent')->id, 'status' => Listing::STATUS_DRAFT]);

        $response = $this->getJson('/api/v1/public/listings/home')->assertOk();
        $this->assertSame([$newSale->id, $oldSale->id], array_column($response->json('data.sale'), 'id'));
        $this->assertSame([$rent->id], array_column($response->json('data.rent'), 'id'));
        $this->assertSame('monthly', $response->json('data.rent.0.price.period'));
        $this->assertCount(3, $response->json('data.recent'));
        $this->assertSame([], $response->json('data.featured'));

        $this->getJson('/api/v1/public/listings/home?limit=1')->assertOk()
            ->assertJsonCount(1, 'data.sale')->assertJsonPath('data.sale.0.id', $newSale->id);
    }

    public function test_a_saved_sold_listing_keeps_its_title_labels_cover_and_last_price_only(): void
    {
        $owner = User::factory()->create();
        $id = $this->submitListing($owner, details: ['title_ar' => 'شقة في مشروع دمر']);
        $this->approve($id);
        $seeker = User::factory()->create();
        $this->actingAsCustomer($seeker);
        $this->putJson('/api/v1/mobile/favorites/'.$id)->assertCreated();
        $this->getJson('/api/v1/mobile/favorites')->assertOk()
            ->assertJsonPath('data.items.0.availability', 'available')
            ->assertJsonPath('data.items.0.location.region.name_ar', 'المزة');

        $this->actingAsCustomer($owner);
        $this->postJson('/api/v1/mobile/listings/'.$id.'/archive', ['reason' => 'sold'])->assertOk();

        $this->actingAsCustomer($seeker);
        $item = $this->getJson('/api/v1/mobile/favorites')->assertOk()->json('data.items.0');
        $this->assertSame('archived', $item['availability']);
        $this->assertSame('sold', $item['archive_reason']);
        $listing = Listing::query()->findOrFail($id);
        $this->assertSame(['amount' => $listing->price_amount, 'currency' => $listing->price_currency, 'period' => null], $item['last_price']);
        $this->assertSame('شقة في مشروع دمر', $item['title']);
        $this->assertTrue($item['is_favorited']);
        // A sold listing keeps its photo for the customer who saved it, and for nobody else.
        $this->assertSame(route('api.v1.mobile.favorites.cover', $id), $item['cover_image_url']);
        $this->get($item['cover_image_url'])->assertOk()->assertHeader('Cache-Control', 'max-age=86400, private');
        $this->getJson('/api/v1/public/listings/'.$id)->assertNotFound();
        $this->actingAsCustomer(User::factory()->create());
        $this->get($item['cover_image_url'])->assertNotFound();
        $this->actingAsCustomer($seeker);
        $this->assertSame('المزة', $item['location']['region']['name_ar']);
        $this->assertSame('دمشق', $item['location']['governorate']['name_ar']);
        $this->assertSame('apartment', $item['property_type']['code']);
        $this->assertSame('sale', $item['purpose']['code']);
        $this->assertArrayNotHasKey('price', $item);
        $this->assertArrayNotHasKey('price_approximation', $item);
        $this->assertArrayNotHasKey('images', $item);
        $this->assertArrayNotHasKey('description', $item);
    }

    public function test_whatsapp_contact_prefers_the_office_whatsapp_line_and_builds_a_link(): void
    {
        [$owner, $organization] = $this->officeWithPackage();
        Organization::query()->whereKey($organization->id)->update(['whatsapp_number' => '+963 955-000-222']);
        $id = $this->submitListing($owner, Listing::PUBLISHER_OFFICE);
        $this->approve($id);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()
            ->assertJsonPath('data.listing.publisher.contact.phone', '+963944000111')
            ->assertJsonPath('data.listing.publisher.contact.whatsapp', '+963 955-000-222');

        $contact = $this->postJson('/api/v1/public/listings/'.$id.'/contact', ['channel' => 'whatsapp'])->assertOk()->json('data.contact');
        $this->assertSame('+963 955-000-222', $contact['phone']);
        $this->assertSame('https://wa.me/963955000222?text='.rawurlencode((string) $contact['whatsapp_message']), $contact['whatsapp_url']);
        $this->assertStringContainsString(Listing::query()->findOrFail($id)->reference, (string) $contact['whatsapp_message']);

        $this->postJson('/api/v1/public/listings/'.$id.'/contact', ['channel' => 'call'])->assertOk()
            ->assertJsonPath('data.contact.phone', '+963944000111')
            ->assertJsonPath('data.contact.whatsapp_url', null);

        // Without a WhatsApp line the office's first number is used.
        Organization::query()->whereKey($organization->id)->update(['whatsapp_number' => null]);
        $this->getJson('/api/v1/public/listings/'.$id)->assertOk()->assertJsonPath('data.listing.publisher.contact.whatsapp', null);
        $url = $this->postJson('/api/v1/public/listings/'.$id.'/contact', ['channel' => 'whatsapp'])->assertOk()->json('data.contact.whatsapp_url');
        $this->assertStringStartsWith('https://wa.me/963944000111?text=', (string) $url);

        // The office page's own buttons (FR-SRCH-10) are counted the same way, without a listing.
        $slug = (string) Organization::query()->findOrFail($organization->id)->slug;
        $clicks = fn (): int => DB::table('analytics_events')->where('event_type', 'listing.contact_clicked')->count();
        $before = $clicks();
        $office = $this->postJson('/api/v1/public/offices/'.$slug.'/contact', ['channel' => 'whatsapp'])->assertOk()->json('data.contact');
        $this->assertStringStartsWith('https://wa.me/963944000111?text=', (string) $office['whatsapp_url']);
        $this->assertStringContainsString('/offices/'.$slug, (string) $office['whatsapp_message']);
        $this->postJson('/api/v1/public/offices/'.$slug.'/contact', ['channel' => 'call'])->assertOk()
            ->assertJsonPath('data.contact.phone', '+963944000111')->assertJsonPath('data.contact.whatsapp_url', null);
        $this->assertSame($before + 2, $clicks());
        $officePageClicks = DB::table('analytics_events')->where('event_type', 'listing.contact_clicked')
            ->where('dimensions', 'like', '%"office_page"%')->pluck('dimensions')
            ->map(fn (mixed $json): array => (array) json_decode((string) $json, true));
        $this->assertCount(2, $officePageClicks);
        $this->assertNull($officePageClicks->first()['listing_id']);
        $this->assertSame($organization->id, $officePageClicks->first()['organization_id']);

        $this->postJson('/api/v1/public/offices/'.$slug.'/contact', ['channel' => 'sms'])->assertUnprocessable();
        $this->postJson('/api/v1/public/offices/no-such-office/contact', ['channel' => 'call'])->assertNotFound();
        Organization::query()->whereKey($organization->id)->update(['account_status' => 'suspended']);
        $this->postJson('/api/v1/public/offices/'.$slug.'/contact', ['channel' => 'call'])->assertNotFound();
    }

    /** @param array<string, mixed> $overrides */
    private function listing(array $overrides = []): Listing
    {
        $listing = new Listing;
        $listing->forceFill($overrides + [
            'reference' => 'LST-'.strtoupper(Str::random(8)),
            'owner_user_id' => User::factory()->create()->id,
            'property_type_id' => $this->type('apartment')->id,
            'purpose_id' => $this->purpose('sale')->id,
            'region_id' => $this->mazzeh->id,
            'title_ar' => 'عقار للاختبار',
            'price_amount' => '100000.0000',
            'price_currency' => 'USD',
            'status' => Listing::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $listing->save();

        return $listing;
    }

    private function value(Listing $listing, string $code, ?string $option = null, ?bool $boolean = null, ?string $numeric = null): void
    {
        $definition = AttributeDefinition::query()->where('code', $code)->firstOrFail();
        ListingAttributeValue::query()->create([
            'listing_id' => $listing->id,
            'attribute_definition_id' => $definition->id,
            'option_id' => $option !== null ? AttributeOption::query()->where('attribute_definition_id', $definition->id)->where('code', $option)->value('id') : null,
            'boolean_value' => $boolean,
            'numeric_value' => $numeric,
        ]);
    }

    private function rate(string $base, string $quote, string $rate, string $effectiveAt): void
    {
        DB::table('exchange_rates')->insert([
            'id' => (string) Str::uuid(), 'base_currency' => $base, 'quote_currency' => $quote, 'rate' => $rate,
            'effective_at' => $effectiveAt, 'created_by' => StaffUser::factory()->create()->id, 'reason' => 'Operational rate',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function type(string $code): PropertyType
    {
        return PropertyType::query()->where('code', $code)->firstOrFail();
    }

    private function purpose(string $code): PropertyPurpose
    {
        return PropertyPurpose::query()->where('code', $code)->firstOrFail();
    }
}
