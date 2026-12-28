<?php

namespace Modules\Listings\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Brokerage\Application\Services\BrokerageTermsService;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageTermsVersion;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackage;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;

/**
 * Shared setup for listing workflow tests: catalog, roles, brokerage terms,
 * fake disks, and helpers to drive the wizard through the HTTP API.
 */
trait ListingTestHelpers
{
    protected BrokerageTermsVersion $terms;

    protected function setUpListingWorld(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
        $this->seed(AccessControlDatabaseSeeder::class);

        $author = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $service = app(BrokerageTermsService::class);
        $draft = $service->draft(['title_ar' => 'شروط الوساطة', 'title_en' => 'Brokerage terms', 'body_ar' => 'نص الشروط', 'body_en' => 'Terms body'], $author->id);
        $this->terms = $service->publish($draft, $author->id);
    }

    protected function actingAsCustomer(User $user): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        // The staff bearer token of an earlier step must not ride along.
        $this->withoutToken();
        Sanctum::actingAs($user, ['customer']);
    }

    protected function signInStaff(string $role): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);

        return $staff;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function details(array $overrides = []): array
    {
        return $overrides + [
            'region_id' => Region::query()->where('code', 'damascus-mazzeh')->firstOrFail()->id,
            'title_ar' => 'شقة واسعة في المزة',
            'description' => 'شقة بإطلالة جميلة وتشطيب ممتاز',
            'price_amount' => '120000',
            'price_currency' => 'USD',
            'rooms' => 3,
            'floor' => 2,
            'area_sqm' => 150,
            'furnishing' => Listing::FURNISHING_FURNISHED,
        ];
    }

    /**
     * Drives the four wizard steps as the given publisher and returns the listing id.
     *
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $submit  extra fields of the submit call
     */
    protected function submitListing(User $user, string $publisher = Listing::PUBLISHER_OWNER, array $details = [], int $images = 3, array $submit = []): string
    {
        $this->actingAsCustomer($user);
        $id = (string) $this->postJson('/api/v1/mobile/listings', [
            'publisher_type' => $publisher,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->firstOrFail()->id,
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->firstOrFail()->id,
        ])->assertCreated()->json('data.listing.id');

        $this->patchJson('/api/v1/mobile/listings/'.$id.'/draft', $this->details($details))->assertOk();
        for ($i = 0; $i < $images; $i++) {
            $this->post('/api/v1/mobile/listings/'.$id.'/images', ['image' => UploadedFile::fake()->image('photo'.$i.'.jpg', 800 + $i, 600)], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->postJson('/api/v1/mobile/listings/'.$id.'/submit', $submit + [
            'accepted_terms_version_id' => $publisher === Listing::PUBLISHER_OWNER ? $this->terms->id : null,
        ])->assertOk();

        return $id;
    }

    /** Claims and approves the open review task for a listing as a reviewer. */
    protected function approve(string $listingId): void
    {
        $this->decide($listingId, 'approve');
    }

    protected function decide(string $listingId, string $decision, ?string $reason = null, ?string $note = null): void
    {
        $this->signInStaff('reviewer');
        $taskId = $this->getJson('/api/v1/admin/reviews')->assertOk()->collect('data.items')->firstWhere('listing_id', $listingId)['id'];
        $token = $this->postJson('/api/v1/admin/reviews/'.$taskId.'/claim')->assertOk()->json('data.claim_token');
        $this->postJson('/api/v1/admin/reviews/'.$taskId.'/decision', array_filter([
            'decision' => $decision, 'claim_token' => $token, 'reason_code' => $reason, 'note' => $note,
        ]))->assertOk();
    }

    /** @return array{0: User, 1: Organization} */
    protected function officeWithPackage(int $listingLimit = 5, int $featuredCredit = 2): array
    {
        $owner = User::factory()->create();
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => $owner->id,
            'slug' => 'office-'.bin2hex(random_bytes(4)),
            'commercial_name' => 'مكتب الاختبار',
            'commercial_registration_number' => 'CR '.random_int(1000, 9999),
            'commercial_registration_hash' => hash('sha256', (string) random_int(1, PHP_INT_MAX)),
            'address' => 'Damascus',
            'contact_numbers' => ['+963944000111'],
            'verification_status' => 'verified',
            'account_status' => 'active',
            'verified_at' => now(),
        ])->save();
        $this->activeSubscription($organization, $listingLimit, $featuredCredit);

        return [$owner, $organization];
    }

    protected function activeSubscription(Organization $organization, int $listingLimit, int $featuredCredit): Subscription
    {
        $author = StaffUser::factory()->create();
        $package = new SubscriptionPackage;
        $package->forceFill(['code' => 'pkg-'.bin2hex(random_bytes(3)), 'name_ar' => 'باقة', 'name_en' => 'Package', 'is_active' => true, 'created_by' => $author->id])->save();
        $version = new SubscriptionPackageVersion;
        $version->forceFill([
            'created_by' => $author->id, 'package_id' => $package->id, 'version_number' => 1, 'name_ar' => 'باقة', 'name_en' => 'Package', 'status' => 'published',
            'price_amount' => '100.0000', 'price_currency' => 'USD', 'duration_days' => 30, 'listing_limit' => $listingLimit,
            'featured_credit' => $featuredCredit, 'social_publication_quota' => 0, 'includes_verified_badge' => true,
            'includes_search_priority' => false, 'published_at' => now(),
        ])->save();
        $subscription = new Subscription;
        $subscription->forceFill([
            'organization_id' => $organization->id, 'package_version_id' => $version->id, 'origin' => Subscription::ORIGIN_MANUAL,
            'status' => Subscription::STATUS_ACTIVE, 'package_snapshot' => [], 'listing_limit' => $listingLimit,
            'featured_credit' => $featuredCredit, 'social_publication_quota' => 0, 'includes_verified_badge' => true,
            'includes_search_priority' => false, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29), 'activated_at' => now()->subDay(),
        ])->save();

        return $subscription;
    }
}
