<?php

namespace Modules\Organizations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * «تعديل صفحة المكتب» (Figma 1:16180): a verified office edits its page at
 * once, while a new name or registration number waits for a reviewer.
 */
class VerifiedOfficeProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_the_page_changes_at_once_and_a_new_name_waits_for_review(): void
    {
        [$owner, $officeId] = $this->verifiedOffice();

        $this->patchJson('/api/v1/mobile/organizations/'.$officeId, [
            'description' => 'مكتب عقاري بدمشق من 2012.', 'working_hours' => 'السبت – الخميس · 9:00 – 18:00',
            'commercial_name' => 'مكتب الخير', 'contact_numbers' => ['+963944000222'],
        ])->assertOk()
            ->assertJsonPath('data.organization.description', 'مكتب عقاري بدمشق من 2012.')
            ->assertJsonPath('data.organization.working_hours', 'السبت – الخميس · 9:00 – 18:00')
            ->assertJsonPath('data.organization.commercial_name', 'مكتب الاختبار')
            ->assertJsonPath('data.organization.verification_status', 'verified')
            ->assertJsonPath('data.organization.pending_changes.0.field', 'commercial_name')
            ->assertJsonPath('data.organization.pending_changes.0.value', 'مكتب الخير');

        // A newer request replaces the open one.
        $this->patchJson('/api/v1/mobile/organizations/'.$officeId, ['commercial_name' => 'مكتب الخير للعقارات'])->assertOk()
            ->assertJsonCount(1, 'data.organization.pending_changes')
            ->assertJsonPath('data.organization.pending_changes.0.value', 'مكتب الخير للعقارات');
        $this->assertDatabaseHas('organization_profile_changes', ['organization_id' => $officeId, 'status' => 'superseded']);
        $this->getJson('/api/v1/public/organizations/'.$officeId)->assertOk()->assertJsonPath('data.organization.commercial_name', 'مكتب الاختبار');

        $this->signInReviewer();
        $changeId = $this->getJson('/api/v1/admin/organizations/profile-changes')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.organization.commercial_name', 'مكتب الاختبار')
            ->assertJsonPath('data.items.0.changes.commercial_name', 'مكتب الخير للعقارات')
            ->json('data.items.0.id');
        $this->postJson('/api/v1/admin/organizations/'.$officeId.'/profile-changes/'.$changeId.'/decision', ['decision' => 'rejected'])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason'], 'error.details');
        $this->postJson('/api/v1/admin/organizations/'.$officeId.'/profile-changes/'.$changeId.'/decision', ['decision' => 'approved'])->assertOk()
            ->assertJsonPath('data.change.status', 'approved');
        $this->postJson('/api/v1/admin/organizations/'.$officeId.'/profile-changes/'.$changeId.'/decision', ['decision' => 'approved'])
            ->assertConflict()->assertJsonPath('error.code', 'PROFILE_CHANGE_ALREADY_DECIDED');

        $this->assertDatabaseHas('organizations', ['id' => $officeId, 'commercial_name' => 'مكتب الخير للعقارات', 'verification_status' => 'verified']);
        $this->assertDatabaseHas('notifications_inbox', ['recipient_id' => $owner->id, 'type' => 'organization.profile_change_approved']);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'organization.profile_change_decided', 'target_id' => $changeId]);
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/organizations/me')->assertOk()
            ->assertJsonPath('data.organization.pending_changes', [])
            ->assertJsonPath('data.organization.last_profile_change.status', 'approved');
    }

    public function test_a_refused_change_keeps_the_name_and_a_taken_registration_is_refused_at_once(): void
    {
        [, $otherId] = $this->verifiedOffice();
        DB::table('organizations')->where('id', $otherId)->update(['commercial_registration_number' => 'CR 777', 'commercial_registration_hash' => hash('sha256', 'CR 777')]);
        [$owner, $officeId] = $this->verifiedOffice();

        $this->patchJson('/api/v1/mobile/organizations/'.$officeId, ['commercial_registration_number' => ' cr 777 '])
            ->assertUnprocessable()->assertJsonValidationErrors(['commercial_registration_number'], 'error.details');
        $changeId = $this->patchJson('/api/v1/mobile/organizations/'.$officeId, ['commercial_name' => 'اسم مضلل'])->assertOk()
            ->json('data.organization.pending_changes.0.id');

        $this->signInReviewer();
        $this->postJson('/api/v1/admin/organizations/'.$otherId.'/profile-changes/'.$changeId.'/decision', ['decision' => 'approved'])->assertNotFound();
        $this->postJson('/api/v1/admin/organizations/'.$officeId.'/profile-changes/'.$changeId.'/decision', ['decision' => 'rejected', 'reason' => 'الاسم لا يطابق الرخصة'])->assertOk();

        $this->assertDatabaseHas('organizations', ['id' => $officeId, 'commercial_name' => 'مكتب الاختبار']);
        $this->actingAsCustomer($owner);
        $this->getJson('/api/v1/mobile/organizations/me')->assertOk()
            ->assertJsonPath('data.organization.last_profile_change.status', 'rejected')
            ->assertJsonPath('data.organization.last_profile_change.reason', 'الاسم لا يطابق الرخصة');
        $this->assertDatabaseHas('notifications_inbox', ['recipient_id' => $owner->id, 'type' => 'organization.profile_change_rejected']);
    }

    /** @return array{0: User, 1: string} */
    private function verifiedOffice(): array
    {
        $owner = User::factory()->create();
        $this->actingAsCustomer($owner);
        $id = (string) $this->postJson('/api/v1/mobile/organizations', [
            'commercial_name' => 'مكتب الاختبار', 'address' => 'دمشق', 'contact_numbers' => ['+963944123456'],
            'region_id' => DB::table('catalog_regions')->where('kind', 'region')->where('is_active', true)->value('id'),
        ])->assertCreated()->json('data.organization.id');
        DB::table('organizations')->where('id', $id)->update(['verification_status' => 'verified', 'verified_at' => now()]);

        return [$owner, $id];
    }

    private function actingAsCustomer(User $user): void
    {
        $this->withoutToken();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user, ['customer']);
    }

    private function signInReviewer(): void
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('reviewer');
        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($staff);
    }
}
