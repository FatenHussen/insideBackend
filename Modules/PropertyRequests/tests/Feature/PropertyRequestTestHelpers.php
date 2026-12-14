<?php

namespace Modules\PropertyRequests\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Catalog\Database\Seeders\GeographySeeder;
use Modules\Catalog\Database\Seeders\PropertyReferenceSeeder;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * Shared setup for property request tests: seeded roles and catalog, seekers
 * on Sanctum, staff sign-in by role, and publicly visible listings.
 */
trait PropertyRequestTestHelpers
{
    protected function seedRequestFixtures(): void
    {
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->seed(GeographySeeder::class);
        $this->seed(PropertyReferenceSeeder::class);
    }

    protected function purposeId(string $code = 'sale'): string
    {
        return PropertyPurpose::query()->where('code', $code)->valueOrFail('id');
    }

    protected function typeId(string $code = 'apartment'): string
    {
        return PropertyType::query()->where('code', $code)->firstOrFail()->id;
    }

    protected function regionId(string $code = 'damascus-mazzeh'): string
    {
        return Region::query()->where('code', $code)->firstOrFail()->id;
    }

    protected function neighborhoodIn(string $regionCode = 'damascus-mazzeh', string $code = 'mazzeh-villas'): Neighborhood
    {
        $neighborhood = new Neighborhood;
        $neighborhood->forceFill([
            'region_id' => $this->regionId($regionCode),
            'code' => $code,
            'name_ar' => 'حي '.$code,
            'name_en' => 'Neighborhood '.$code,
            'display_order' => 1,
            'is_active' => true,
        ])->save();

        return $neighborhood;
    }

    protected function seeker(): User
    {
        return User::factory()->create();
    }

    /** Authenticate as a mobile customer with no staff session present. */
    protected function actingAsSeeker(User $user): void
    {
        $this->flushSession();
        Sanctum::actingAs($user, ['customer']);
    }

    protected function staffWithRole(string $role): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole($role);

        return $staff;
    }

    protected function signIn(StaffUser $staff): void
    {
        $this->actingAs($staff, 'staff')->withSession([
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ]);
    }

    protected function signInAs(string $role): StaffUser
    {
        $staff = $this->staffWithRole($role);
        $this->signIn($staff);

        return $staff;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function requestPayload(array $overrides = []): array
    {
        return $overrides + [
            'purpose_id' => $this->purposeId(),
            'property_type_id' => $this->typeId(),
            'region_id' => $this->regionId(),
            'budget_min' => '80000',
            'budget_max' => '120000',
            'budget_currency' => 'USD',
            'rooms' => 3,
            'description' => 'Sunny apartment close to the university.',
        ];
    }

    /**
     * Submit a request as the given seeker and return its id.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function submitRequest(User $seeker, array $overrides = []): string
    {
        $this->actingAsSeeker($seeker);

        return (string) $this->postJson('/api/v1/mobile/requests', $this->requestPayload($overrides))
            ->assertCreated()->json('data.request.id');
    }

    /** Accept a request as a freshly signed-in administrator; returns that admin. */
    protected function acceptAsAdmin(string $requestId): StaffUser
    {
        $admin = $this->signInAs('admin');
        $this->postJson('/api/v1/admin/requests/'.$requestId.'/accept')->assertOk();

        return $admin;
    }

    /**
     * A listing row; publicly visible unless overridden.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function listing(array $overrides = []): Listing
    {
        static $sequence = 0;
        $sequence++;

        $listing = new Listing;
        $listing->forceFill($overrides + [
            'reference' => 'LST-REQ-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
            'owner_user_id' => User::factory()->create()->id,
            'property_type_id' => $this->typeId(),
            'purpose_id' => $this->purposeId(),
            'region_id' => $this->regionId(),
            'title_ar' => 'عقار للاختبار رقم '.$sequence,
            'price_amount' => '100000.0000',
            'price_currency' => 'USD',
            'rooms' => 3,
            'floor' => 2,
            'furnishing' => Listing::FURNISHING_FURNISHED,
            'area_sqm' => 150,
            'status' => Listing::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $listing->save();

        return $listing;
    }

    protected function notificationCount(string $recipientId, string $type): int
    {
        return DB::table('notifications_inbox')->where('recipient_id', $recipientId)->where('type', $type)->count();
    }

    protected function analyticsCount(string $eventType, ?string $subjectId = null): int
    {
        return DB::table('analytics_events')->where('event_type', $eventType)
            ->when($subjectId !== null, fn ($query) => $query->where('subject_id', $subjectId))
            ->count();
    }
}
