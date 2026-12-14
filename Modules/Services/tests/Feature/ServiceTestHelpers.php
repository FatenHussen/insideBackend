<?php

namespace Modules\Services\Tests\Feature;

use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Services\Infrastructure\Persistence\Models\ServiceType;

/**
 * Shared setup for service request tests: staff sign-in by role, Sanctum
 * customers, catalog references and owned listings.
 */
trait ServiceTestHelpers
{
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

    /** Authenticate as a mobile customer with no staff session present. */
    protected function actingAsCustomer(User $user): void
    {
        $this->flushSession();
        Sanctum::actingAs($user, ['customer']);
    }

    protected function region(): Region
    {
        return Region::query()->where('code', 'damascus-mazzeh')->firstOrFail();
    }

    protected function serviceType(string $code = 'inspection'): ServiceType
    {
        return ServiceType::query()->where('code', $code)->firstOrFail();
    }

    protected function listingOwnedBy(User $owner, ?Organization $organization = null): Listing
    {
        static $sequence = 0;
        $sequence++;

        $listing = new Listing;
        $listing->forceFill([
            'reference' => 'LST-SRV-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
            'owner_user_id' => $owner->id,
            'organization_id' => $organization?->id,
            'property_type_id' => PropertyType::query()->where('code', 'apartment')->firstOrFail()->id,
            'purpose_id' => PropertyPurpose::query()->where('code', 'sale')->firstOrFail()->id,
            'region_id' => $this->region()->id,
            'title_ar' => 'عقار رقم '.$sequence,
            'price_amount' => '100000.0000',
            'price_currency' => 'USD',
            'status' => Listing::STATUS_DRAFT,
        ]);
        $listing->save();

        return $listing;
    }

    protected function officeOwnedBy(User $owner): Organization
    {
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => $owner->id,
            'slug' => 'office-'.bin2hex(random_bytes(4)),
            'commercial_name' => 'Inside Office',
            'commercial_registration_number' => 'CR '.random_int(1000, 9999),
            'commercial_registration_hash' => hash('sha256', (string) random_int(1, PHP_INT_MAX)),
            'address' => 'Damascus',
            'contact_numbers' => ['+963944123456'],
            'verification_status' => 'verified',
            'account_status' => 'active',
            'verified_at' => now(),
        ]);
        $organization->save();

        return $organization;
    }

    /**
     * Submit a request as the given customer and return its id.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function submitRequest(User $customer, array $overrides = []): string
    {
        $this->actingAsCustomer($customer);

        return (string) $this->postJson('/api/v1/mobile/service-requests', $overrides + [
            'service_type_id' => $this->serviceType()->id,
            'region_id' => $this->region()->id,
            'note' => 'Please call in the evening.',
            'preferred_contact_time' => 'After 6 pm',
        ])->assertCreated()->json('data.service_request.id');
    }
}
