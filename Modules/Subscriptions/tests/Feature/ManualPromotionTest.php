<?php

namespace Modules\Subscriptions\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Tests\TestCase;

/**
 * FR-ADM-07 AC-2 / UC-43 A1: manual promotion states its placement and
 * duration, and the public read marks a promoted office.
 *
 * This is the D1 manual workflow only. Self-service paid promoted placement
 * (FR-OFC-09) is D3 and is deliberately absent.
 */
class ManualPromotionTest extends TestCase
{
    use RefreshDatabase;
    use SubscriptionTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_manual_promotion_records_placement_duration_and_reason(): void
    {
        $this->signInAdmin();
        [, $organization] = $this->verifiedOffice();

        $response = $this->postJson('/api/v1/admin/promotions', [
            'target_type' => 'organization',
            'target_id' => $organization->id,
            'placement' => 'home',
            'duration_days' => 14,
            'reason' => 'Launch campaign for the Damascus pilot',
        ])->assertCreated();

        $promotionId = $response->json('data.promotion.id');
        $this->assertSame('home', $response->json('data.promotion.placement'));
        $this->assertSame('manual', $response->json('data.promotion.source'));
        $this->assertSame('active', $response->json('data.promotion.status'));

        $this->assertDatabaseHas('subscription_promotions', [
            'id' => $promotionId,
            'target_id' => $organization->id,
            'placement' => 'home',
            'source' => 'manual',
            'reason' => 'Launch campaign for the Damascus pilot',
        ]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'promotion.activated_manually', 'target_id' => $promotionId]);
        $this->getJson('/api/v1/admin/promotions/'.$promotionId)->assertOk()
            ->assertJsonPath('data.promotion.id', $promotionId)
            ->assertJsonPath('data.promotion.placement', 'home')
            ->assertJsonPath('data.promotion.organization', ['id' => $organization->id, 'commercial_name' => $organization->commercial_name])
            ->assertJsonPath('data.promotion.listing', null);
        $this->getJson('/api/v1/admin/promotions')->assertOk()
            ->assertJsonPath('data.items.0.organization.commercial_name', $organization->commercial_name);
    }

    public function test_promotion_requires_placement_duration_and_reason_and_rejects_derived_fields(): void
    {
        $this->signInAdmin();
        [, $organization] = $this->verifiedOffice();
        $base = ['target_type' => 'organization', 'target_id' => $organization->id];

        $this->postJson('/api/v1/admin/promotions', $base + ['duration_days' => 7, 'reason' => 'No placement'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/promotions', $base + ['placement' => 'home', 'reason' => 'No duration'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/promotions', $base + ['placement' => 'home', 'duration_days' => 7])->assertUnprocessable();
        // An unknown placement is not silently accepted.
        $this->postJson('/api/v1/admin/promotions', $base + ['placement' => 'newsletter', 'duration_days' => 7, 'reason' => 'Unsupported placement'])->assertUnprocessable();
        // The end date and source are derived, never client-supplied.
        $this->postJson('/api/v1/admin/promotions', $base + ['placement' => 'home', 'duration_days' => 7, 'reason' => 'Valid', 'ends_at' => now()->addYear()->toISOString()])->assertUnprocessable();
        $this->postJson('/api/v1/admin/promotions', $base + ['placement' => 'home', 'duration_days' => 7, 'reason' => 'Valid', 'source' => 'paid'])->assertUnprocessable();

        $this->assertDatabaseCount('subscription_promotions', 0);
    }

    public function test_only_a_verified_active_office_can_be_promoted(): void
    {
        $this->signInAdmin();
        [, $organization] = $this->verifiedOffice();
        $payload = ['target_type' => 'organization', 'placement' => 'home', 'duration_days' => 7, 'reason' => 'Attempted promotion'];

        // An unknown target is refused rather than creating a dangling row.
        $this->postJson('/api/v1/admin/promotions', $payload + ['target_id' => (string) Str::uuid()])->assertUnprocessable();

        Organization::query()->whereKey($organization->id)->update(['verification_status' => 'pending_review']);
        $this->postJson('/api/v1/admin/promotions', $payload + ['target_id' => $organization->id])->assertUnprocessable();

        Organization::query()->whereKey($organization->id)->update(['verification_status' => 'verified', 'account_status' => 'suspended']);
        $this->postJson('/api/v1/admin/promotions', $payload + ['target_id' => $organization->id])->assertUnprocessable();

        $this->assertDatabaseCount('subscription_promotions', 0);
    }

    public function test_overlapping_promotions_in_one_placement_are_refused_but_other_placements_are_allowed(): void
    {
        $this->signInAdmin();
        [, $organization] = $this->verifiedOffice();
        $payload = ['target_type' => 'organization', 'target_id' => $organization->id, 'placement' => 'home', 'duration_days' => 10, 'reason' => 'First window'];

        $this->postJson('/api/v1/admin/promotions', $payload)->assertCreated();
        // A second overlapping window in the same placement is a conflict.
        $this->postJson('/api/v1/admin/promotions', ['reason' => 'Overlapping window'] + $payload)->assertUnprocessable();
        // A different placement is independent.
        $this->postJson('/api/v1/admin/promotions', ['placement' => 'search', 'reason' => 'Search placement'] + $payload)->assertCreated();

        $this->assertDatabaseCount('subscription_promotions', 2);
    }

    public function test_a_cancelled_promotion_frees_the_placement_and_cannot_be_cancelled_twice(): void
    {
        $this->signInAdmin();
        [, $organization] = $this->verifiedOffice();
        $payload = ['target_type' => 'organization', 'target_id' => $organization->id, 'placement' => 'home', 'duration_days' => 10, 'reason' => 'Initial window'];
        $promotionId = $this->postJson('/api/v1/admin/promotions', $payload)->assertCreated()->json('data.promotion.id');

        $this->postJson('/api/v1/admin/promotions/'.$promotionId.'/cancel', [])->assertUnprocessable();
        $this->postJson('/api/v1/admin/promotions/'.$promotionId.'/cancel', ['reason' => 'Campaign pulled'])
            ->assertOk()->assertJsonPath('data.promotion.status', 'cancelled');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'promotion.cancelled', 'target_id' => $promotionId]);
        $cancelled = AuditLog::query()->where('event_type', 'promotion.cancelled')->where('target_id', $promotionId)->firstOrFail();
        $this->assertContains($cancelled->before_values['status'], ['scheduled', 'active']);
        $this->assertNull($cancelled->before_values['cancelled_at']);
        $this->assertSame('cancelled', $cancelled->after_values['status']);
        $this->assertSame('manual', $cancelled->metadata['source']);

        // A retry must not record a second cancellation.
        $this->postJson('/api/v1/admin/promotions/'.$promotionId.'/cancel', ['reason' => 'Duplicate attempt'])->assertStatus(409)
            ->assertJsonPath('error.code', 'PROMOTION_NOT_CANCELLABLE');

        // The placement is free again once cancelled.
        $this->postJson('/api/v1/admin/promotions', ['reason' => 'Replacement window'] + $payload)->assertCreated();
    }

    public function test_public_read_marks_promoted_offices_and_excludes_scheduled_or_ended_ones(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-29T10:00:00Z'));
        $this->seed(GeographySeeder::class);
        $this->signInAdmin();
        [, $promoted] = $this->verifiedOffice('CR 900');
        [, $future] = $this->verifiedOffice('CR 901');
        $neighbourhood = Region::query()->whereNotNull('parent_id')->firstOrFail();
        $promoted->forceFill(['region_id' => $neighbourhood->id, 'cover_path' => 'organizations/covers/office.jpg'])->save();

        $this->postJson('/api/v1/admin/promotions', [
            'target_type' => 'organization', 'target_id' => $promoted->id,
            'placement' => 'home', 'duration_days' => 7, 'reason' => 'Active now',
        ])->assertCreated();
        $this->postJson('/api/v1/admin/promotions', [
            'target_type' => 'organization', 'target_id' => $future->id, 'placement' => 'home',
            'starts_at' => CarbonImmutable::now()->addDays(5)->toISOString(),
            'duration_days' => 7, 'reason' => 'Starts later',
        ])->assertCreated();

        // Unauthenticated public read: only the currently active promotion.
        $this->withoutToken();
        $response = $this->getJson('/api/v1/public/promotions?placement=home')->assertOk();
        $response->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.organization.id', $promoted->id)
            ->assertJsonPath('data.items.0.promoted', true)
            // The home office card: photo and «governorate، neighbourhood».
            ->assertJsonPath('data.items.0.organization.cover_url', route('api.v1.public.organizations.cover', $promoted->id))
            ->assertJsonPath('data.items.0.organization.region.id', $neighbourhood->id)
            ->assertJsonPath('data.items.0.organization.region.governorate.id', $neighbourhood->parent_id)
            // «12 عقار» and the badge on the same card; no listings and no badge package here.
            ->assertJsonPath('data.items.0.organization.listings_count', 0)
            ->assertJsonPath('data.items.0.organization.verified_badge', false);
        // The public payload carries no private office evidence.
        $response->assertJsonMissingPath('data.items.0.organization.commercial_registration_number');
        $response->assertJsonMissingPath('data.items.0.reason');

        // Another placement has none.
        $this->getJson('/api/v1/public/promotions?placement=search')->assertOk()->assertJsonCount(0, 'data.items');
        // The placement is required rather than defaulted.
        $this->getJson('/api/v1/public/promotions')->assertUnprocessable();

        // Once the window passes the office drops out without editing the row.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20T10:00:00Z'));
        $this->getJson('/api/v1/public/promotions?placement=home')->assertOk()->assertJsonCount(0, 'data.items');

        CarbonImmutable::setTestNow();
    }

    public function test_a_suspended_office_drops_out_of_the_public_promotion_read(): void
    {
        $this->signInAdmin();
        [, $organization] = $this->verifiedOffice();
        $this->postJson('/api/v1/admin/promotions', [
            'target_type' => 'organization', 'target_id' => $organization->id,
            'placement' => 'home', 'duration_days' => 7, 'reason' => 'Active window',
        ])->assertCreated();

        $this->withoutToken();
        $this->getJson('/api/v1/public/promotions?placement=home')->assertOk()->assertJsonCount(1, 'data.items');

        // Suspension takes effect immediately, without touching the promotion.
        Organization::query()->whereKey($organization->id)->update(['account_status' => 'suspended']);
        $this->getJson('/api/v1/public/promotions?placement=home')->assertOk()->assertJsonCount(0, 'data.items');
        $this->assertDatabaseHas('subscription_promotions', ['target_id' => $organization->id, 'cancelled_at' => null]);
    }

    /** UC-43 A1: the target may be a listing; it leads search with the promoted marker. */
    public function test_a_visible_listing_can_be_promoted_manually_and_leads_search(): void
    {
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
        $this->signInAdmin();
        [, $organization] = $this->verifiedOffice();
        $promoted = $this->ownerListing(now()->subDays(3));
        $newer = $this->ownerListing(now());
        $payload = ['target_type' => 'listing', 'placement' => 'search', 'duration_days' => 7, 'reason' => 'Agreed with the owner'];

        $this->postJson('/api/v1/admin/promotions', $payload + ['target_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors(['target_id'], 'error.details');
        // An office id is not a listing.
        $this->postJson('/api/v1/admin/promotions', $payload + ['target_id' => $organization->id])->assertUnprocessable();
        Listing::query()->whereKey($promoted->id)->update(['hidden_at' => now()]);
        $this->postJson('/api/v1/admin/promotions', $payload + ['target_id' => $promoted->id])->assertUnprocessable();
        Listing::query()->whereKey($promoted->id)->update(['hidden_at' => null]);

        $promotionId = $this->postJson('/api/v1/admin/promotions', $payload + ['target_id' => $promoted->id])->assertCreated()
            ->assertJsonPath('data.promotion.target_type', 'listing')
            ->assertJsonPath('data.promotion.target_id', $promoted->id)
            ->assertJsonPath('data.promotion.source', 'manual')
            ->assertJsonPath('data.promotion.status', 'active')
            ->json('data.promotion.id');
        $this->postJson('/api/v1/admin/promotions', $payload + ['target_id' => $promoted->id])->assertUnprocessable();
        $this->getJson('/api/v1/admin/promotions?target_type=listing')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $promotionId)
            // An owner's listing has no office; the row names the listing itself.
            ->assertJsonPath('data.items.0.organization', null)
            ->assertJsonPath('data.items.0.listing.id', $promoted->id)
            ->assertJsonPath('data.items.0.listing.reference', $promoted->refresh()->reference);
        $audit = AuditLog::query()->where('event_type', 'promotion.activated_manually')->where('target_id', $promotionId)->firstOrFail();
        $this->assertSame('listing', $audit->metadata['target_type']);

        $this->withoutToken();
        $this->getJson('/api/v1/public/listings')->assertOk()
            ->assertJsonPath('data.items.0.id', $promoted->id)
            ->assertJsonPath('data.items.0.is_promoted', true)
            ->assertJsonPath('data.items.1.id', $newer->id)
            ->assertJsonPath('data.items.1.is_promoted', false);
        // The office promotion read lists offices only.
        $this->getJson('/api/v1/public/promotions?placement=search')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_only_authorized_staff_can_create_or_cancel_promotions(): void
    {
        $this->signInAdmin();
        [, $organization] = $this->verifiedOffice();
        $payload = ['target_type' => 'organization', 'target_id' => $organization->id, 'placement' => 'home', 'duration_days' => 7, 'reason' => 'Admin window'];
        $promotionId = $this->postJson('/api/v1/admin/promotions', $payload)->assertCreated()->json('data.promotion.id');

        // Sales negotiates discounts but does not place manual promotions:
        // FR-ADM-07 reserves them for the administrator.
        $sales = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $sales->assignRole('sales');
        $this->signIn($sales);
        $this->postJson('/api/v1/admin/promotions', ['placement' => 'search'] + $payload)->assertForbidden();
        $this->postJson('/api/v1/admin/promotions/'.$promotionId.'/cancel', ['reason' => 'Not permitted'])->assertForbidden();

        $reviewer = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewer->assignRole('reviewer');
        $this->signIn($reviewer);
        $this->getJson('/api/v1/admin/promotions')->assertForbidden();

        // A mobile customer token carries no staff session.
        $this->withoutToken();
        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->postJson('/api/v1/admin/promotions', ['placement' => 'search'] + $payload)->assertUnauthorized();

        $this->assertDatabaseCount('subscription_promotions', 1);
    }

    private function ownerListing(\DateTimeInterface $publishedAt): Listing
    {
        $listing = new Listing;
        $listing->forceFill([
            'reference' => 'LST-'.random_int(10000000, 99999999), 'owner_user_id' => User::factory()->create()->id,
            'publisher_type' => Listing::PUBLISHER_OWNER,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->valueOrFail('id'),
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->valueOrFail('id'),
            'region_id' => Region::query()->valueOrFail('id'),
            'title_ar' => 'شقة مالك', 'price_amount' => '90000.0000', 'price_currency' => 'USD',
            'area_sqm' => 110, 'status' => Listing::STATUS_PUBLISHED, 'published_at' => $publishedAt,
        ])->save();

        return $listing;
    }
}
