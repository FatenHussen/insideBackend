<?php

namespace Modules\Subscriptions\Tests\Feature;

use Laravel\Sanctum\Sanctum;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * Shared setup for subscription feature tests: staff sign-in, package creation
 * and a verified office, since a subscription requires a verified organization.
 */
trait SubscriptionTestHelpers
{
    protected function createPackage(string $code = 'gold'): string
    {
        return (string) $this->postJson('/api/v1/admin/packages', [
            'code' => $code, 'name_ar' => 'ذهبية', 'name_en' => 'Gold',
        ])->assertCreated()->json('data.package.id');
    }

    /**
     * Draft and publish a version in one step.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function publishVersionFor(string $packageId, array $overrides = []): string
    {
        $versionId = $this->postJson('/api/v1/admin/packages/'.$packageId.'/versions', $this->versionPayload($overrides))
            ->assertCreated()->json('data.package_version.id');
        $this->postJson('/api/v1/admin/packages/versions/'.$versionId.'/publish')->assertOk();

        return (string) $versionId;
    }

    /** @param array<string, mixed> $overrides */
    protected function publishedVersion(array $overrides = []): string
    {
        return $this->publishVersionFor($this->createPackage(), $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function versionPayload(array $overrides = []): array
    {
        return $overrides + [
            'name_ar' => 'ذهبية',
            'name_en' => 'Gold',
            'price_amount' => '150.0000',
            'price_currency' => 'USD',
            'duration_days' => 30,
            'listing_limit' => 10,
            'featured_credit' => 3,
            'social_publication_quota' => 2,
            'includes_verified_badge' => true,
            'includes_search_priority' => true,
        ];
    }

    /**
     * A verified office, which is the precondition for any subscription.
     *
     * @return array{0: User, 1: Organization}
     */
    protected function verifiedOffice(string $registration = 'CR 100'): array
    {
        $owner = User::factory()->create();
        $organization = new Organization;
        $organization->forceFill([
            'owner_user_id' => $owner->id,
            'slug' => 'office-'.bin2hex(random_bytes(4)),
            'commercial_name' => 'Inside Office',
            'commercial_registration_number' => $registration,
            'commercial_registration_hash' => hash('sha256', $registration),
            'address' => 'Damascus',
            'contact_numbers' => ['+963944123456'],
            'verification_status' => 'verified',
            'account_status' => 'active',
            'verified_at' => now(),
        ]);
        $organization->save();

        return [$owner, $organization];
    }

    protected function signInAdmin(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->signIn($staff);
    }

    protected function signIn(StaffUser $staff): void
    {
        $this->actingAs($staff, 'staff')->withSession([
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ]);
    }

    /** Authenticate as a mobile customer with no staff session present. */
    protected function actingAsCustomer(User $user): void
    {
        $this->flushSession();
        Sanctum::actingAs($user, ['customer']);
    }
}
