<?php

namespace Modules\Brokerage\Tests\Feature;

use Laravel\Sanctum\Sanctum;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * Shared setup for the inquiry workflow tests: staff and customer sign-in,
 * publicly visible owner listings, and driving an inquiry through its stages.
 */
trait InquiryTestHelpers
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

    protected function signInAdmin(): StaffUser
    {
        $admin = $this->staffWithRole('admin');
        $this->signIn($admin);

        return $admin;
    }

    /** Authenticate as a mobile customer with no staff session present. */
    protected function actingAsCustomer(User $user): void
    {
        $this->flushSession();
        Sanctum::actingAs($user, ['customer']);
    }

    /** @param array<string, mixed> $overrides */
    protected function ownerListing(array $overrides = []): Listing
    {
        static $sequence = 0;
        $sequence++;

        $listing = new Listing;
        $listing->forceFill($overrides + [
            'reference' => 'LST-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
            'owner_user_id' => User::factory()->create(['display_name' => 'Hidden Owner '.$sequence])->id,
            'publisher_type' => Listing::PUBLISHER_OWNER,
            'title_ar' => 'شقة للاختبار رقم '.$sequence,
            'price_amount' => '100000.0000',
            'price_currency' => 'USD',
            'status' => Listing::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        $listing->save();

        return $listing;
    }

    /** Create an inquiry through the seeker endpoint and return its id. */
    protected function inquiryFor(User $seeker, Listing $listing, string $channel = 'whatsapp'): string
    {
        $this->actingAsCustomer($seeker);

        return (string) $this->postJson('/api/v1/mobile/inquiries', ['listing_id' => $listing->id, 'channel' => $channel])
            ->assertCreated()->json('data.inquiry.id');
    }

    protected function newInquiry(): string
    {
        return $this->inquiryFor(User::factory()->create(), $this->ownerListing());
    }

    /** Assumes a staff member who may act on the inquiry is signed in. */
    protected function advanceToNegotiation(string $inquiryId): void
    {
        foreach (['contacted', 'viewing', 'negotiation'] as $stage) {
            $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/stage', ['stage' => $stage])->assertOk();
        }
    }

    /** @param array<string, mixed> $overrides */
    protected function recordDeal(string $inquiryId, array $overrides = []): string
    {
        return (string) $this->postJson('/api/v1/admin/inquiries/'.$inquiryId.'/deal', $overrides + [
            'deal_value' => '150000.0000',
            'currency' => 'USD',
            'deal_date' => now()->toDateString(),
        ])->assertCreated()->json('data.deal.id');
    }
}
