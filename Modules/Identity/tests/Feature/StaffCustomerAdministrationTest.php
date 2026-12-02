<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Http\Resources\StaffCustomerResource;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * FR-ADM-15 AC-2 / UC-52 customer administration, and the separately logged
 * phone reveal required by FR-ADM-12 AC-2 and BR-34.
 */
class StaffCustomerAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_listing_masks_phone_numbers_and_never_returns_the_full_value(): void
    {
        $customer = User::factory()->create(['phone' => '+963944123456', 'display_name' => 'Sample Seeker']);
        $this->signInAdmin();

        $response = $this->getJson('/api/v1/admin/customers')->assertOk();

        $response->assertJsonPath('data.items.0.phone_masked', StaffCustomerResource::mask($customer->phone));
        $this->assertStringNotContainsString($customer->phone, $response->getContent() ?: '');
        $response->assertJsonMissingPath('data.items.0.phone');
        // A record listing must not be cached by an intermediary.
        $response->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_search_by_phone_matches_the_exact_number_only_and_cannot_enumerate_by_prefix(): void
    {
        $target = User::factory()->create(['phone' => '+963944123456']);
        User::factory()->create(['phone' => '+963944123457']);
        $this->signInAdmin();

        $this->getJson('/api/v1/admin/customers?search='.urlencode($target->phone))->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $target->id);

        // A prefix must not reveal which numbers exist.
        $this->getJson('/api/v1/admin/customers?search='.urlencode('+96394412'))->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_search_treats_wildcards_as_literal_characters(): void
    {
        User::factory()->create(['display_name' => 'Ordinary Name']);
        $this->signInAdmin();

        // A SQL LIKE wildcard must not match every record.
        $this->getJson('/api/v1/admin/customers?search='.urlencode('%%'))->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_suspension_ends_every_mobile_session_and_is_audited_with_its_reason(): void
    {
        $customer = User::factory()->create(['status' => 'active']);
        $token = $customer->createToken('mobile', ['customer'])->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->signInAdmin();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/suspend', ['reason' => 'Reported abusive behaviour'])
            ->assertOk()->assertJsonPath('data.customer.status', 'suspended');

        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'status' => 'suspended']);
        // A token issued before the suspension must stop working.
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'customer.suspended', 'target_id' => $customer->id]);

        $this->flushSession();
        $this->withToken($token)->getJson('/api/v1/mobile/auth/me')->assertUnauthorized();
    }

    public function test_suspension_requires_a_reason_and_rejects_a_client_supplied_status(): void
    {
        $customer = User::factory()->create(['status' => 'active']);
        $this->signInAdmin();

        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/suspend', [])->assertUnprocessable();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/suspend', ['reason' => 'ok'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/suspend', ['reason' => 'Valid reason', 'status' => 'deletion_pending'])->assertUnprocessable();

        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'status' => 'active']);
    }

    public function test_repeated_suspension_and_reactivation_of_the_wrong_state_are_rejected(): void
    {
        $customer = User::factory()->create(['status' => 'active']);
        $this->signInAdmin();

        // Reactivating an already-active account is an invalid transition.
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/reactivate', ['reason' => 'Nothing to restore'])->assertStatus(409);

        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/suspend', ['reason' => 'First suspension'])->assertOk();
        // A retry must not record a second suspension.
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/suspend', ['reason' => 'Duplicate attempt'])->assertStatus(409);

        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/reactivate', ['reason' => 'Appeal accepted'])
            ->assertOk()->assertJsonPath('data.customer.status', 'active');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'customer.reactivated', 'target_id' => $customer->id]);
        // The refused retry recorded nothing.
        $this->assertSame(1, DB::table('audit_logs')->where('event_type', 'customer.suspended')->count());
    }

    public function test_an_account_pending_deletion_is_never_reactivated(): void
    {
        $customer = User::factory()->create(['status' => 'deletion_pending']);
        $this->signInAdmin();

        // FR-AUTH-07 makes deletion irreversible.
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/reactivate', ['reason' => 'Customer changed their mind'])->assertStatus(409);
        $this->assertDatabaseHas('identity_users', ['id' => $customer->id, 'status' => 'deletion_pending']);
    }

    public function test_phone_reveal_returns_the_number_only_with_a_purpose_and_an_access_record(): void
    {
        $customer = User::factory()->create(['phone' => '+963944123456']);
        $staff = $this->signInAuthorizedRevealer();

        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', [])->assertUnprocessable();
        $this->assertDatabaseCount('sensitive_access_logs', 0);

        $response = $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', ['purpose' => 'Calling back about request REQ-18'])->assertOk();

        $this->assertSame($customer->phone, $response->json('data.phone'));
        $response->assertHeader('Cache-Control', 'no-store, private');
        // BR-34: the number is never released without a stored access record.
        $this->assertDatabaseHas('sensitive_access_logs', [
            'actor_id' => $staff->id,
            'target_type' => 'customer',
            'target_id' => $customer->id,
            'field' => 'phone',
            'purpose' => 'Calling back about request REQ-18',
        ]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'customer.phone_revealed', 'target_id' => $customer->id]);
    }

    public function test_every_reveal_is_recorded_separately_rather_than_deduplicated(): void
    {
        $customer = User::factory()->create();
        $this->signInAuthorizedRevealer();

        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', ['purpose' => 'First call attempt'])->assertOk();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', ['purpose' => 'Second call attempt'])->assertOk();

        // Each access is independently accountable.
        $this->assertDatabaseCount('sensitive_access_logs', 2);
    }

    public function test_reveal_requires_the_separate_grant_beyond_record_access(): void
    {
        $customer = User::factory()->create();

        /**
         * The reveal route demands customers.view AND sensitive_data.reveal.
         * Follow-up holds the reveal grant but not record access (UC-38/39
         * scope it to assigned records), so the grant alone is not enough.
         */
        $followUp = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $followUp->assignRole('follow_up');
        $this->signIn($followUp);
        $this->assertTrue($followUp->hasPermissionTo('sensitive_data.reveal', 'staff'));
        $this->getJson('/api/v1/admin/customers')->assertForbidden();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', ['purpose' => 'Reveal grant without record access'])->assertForbidden();

        /**
         * Reviewer is explicitly denied the reveal (INS-ROL-107), so holding
         * neither grant also fails.
         */
        $reviewer = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewer->assignRole('reviewer');
        $this->signIn($reviewer);
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', ['purpose' => 'Reviewer attempt'])->assertForbidden();

        $this->assertDatabaseCount('sensitive_access_logs', 0);
    }

    public function test_reviewer_and_mobile_customers_cannot_administer_customers(): void
    {
        $customer = User::factory()->create();

        $reviewer = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $reviewer->assignRole('reviewer');
        $this->signIn($reviewer);
        $this->getJson('/api/v1/admin/customers')->assertForbidden();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/suspend', ['reason' => 'Not permitted'])->assertForbidden();

        // A mobile token carries no staff session at all.
        $this->flushSession();
        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->getJson('/api/v1/admin/customers')->assertUnauthorized();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', ['purpose' => 'Not permitted'])->assertUnauthorized();

        $this->assertDatabaseCount('sensitive_access_logs', 0);
    }

    public function test_staff_without_completed_mfa_cannot_reach_customer_records(): void
    {
        $customer = User::factory()->create();
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');

        // Authenticated, but the MFA step of this session was never completed.
        $this->actingAs($staff, 'staff')->withSession([
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ]);

        $this->getJson('/api/v1/admin/customers')->assertUnauthorized();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', ['purpose' => 'Without MFA'])->assertUnauthorized();
        $this->assertDatabaseCount('sensitive_access_logs', 0);
    }

    private function signInAdmin(): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->signIn($staff);

        return $staff;
    }

    /**
     * A reveal needs both customers.view and sensitive_data.reveal; admin is
     * the role holding both, so it stands in for an authorized revealer.
     */
    private function signInAuthorizedRevealer(): StaffUser
    {
        return $this->signInAdmin();
    }

    private function signIn(StaffUser $staff): void
    {
        $this->flushSession();
        $this->actingAs($staff, 'staff')->withSession([
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ]);
    }
}
