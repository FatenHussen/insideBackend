<?php

namespace Modules\Audit\Tests\Feature;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Tests\TestCase;

/**
 * UC-48 step 4 access log viewer and the audit.export CSV export of the action
 * and access logs, which is itself audited.
 */
class AccessLogAndExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_administrator_filters_the_access_log_by_actor_and_target(): void
    {
        $actorId = (string) Str::uuid();
        $targetId = (string) Str::uuid();
        SensitiveAccessLog::factory()->create(['actor_id' => $actorId, 'target_id' => $targetId, 'purpose' => 'Support call']);
        SensitiveAccessLog::factory()->count(2)->create();
        $this->signIn($this->staffWith(['audit.view']));

        $this->getJson('/api/v1/admin/sensitive-access-logs')->assertOk()->assertJsonPath('meta.pagination.total', 3);
        $this->getJson('/api/v1/admin/sensitive-access-logs?actor_id='.$actorId)->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.target_id', $targetId)
            ->assertJsonPath('data.0.purpose', 'Support call')
            ->assertJsonPath('data.0.field', 'phone');
        $this->getJson('/api/v1/admin/sensitive-access-logs?target_id='.$targetId)->assertOk()
            ->assertJsonPath('meta.pagination.total', 1);
    }

    public function test_access_log_requires_audit_view(): void
    {
        $this->signIn($this->staffWith(['catalog.view']));

        $this->getJson('/api/v1/admin/sensitive-access-logs')->assertForbidden();
    }

    public function test_audit_view_alone_cannot_export(): void
    {
        $this->signIn($this->staffWith(['audit.view']));

        $this->get('/api/v1/admin/audit-logs/export')->assertForbidden();
        $this->get('/api/v1/admin/sensitive-access-logs/export')->assertForbidden();
        $this->assertDatabaseMissing('audit_logs', ['event_type' => 'audit.exported']);
    }

    public function test_export_streams_filtered_csv_and_records_the_export(): void
    {
        $staff = $this->staffWith(['audit.view', 'audit.export']);
        $recorder = app(AuditRecorder::class);
        $recorder->record('customer.suspended', $staff, 'customer', (string) Str::uuid(), ['reason' => 'تقرير احتيال']);
        $recorder->record('role.created', $staff, 'role', (string) Str::uuid());
        $this->signIn($staff);

        $response = $this->get('/api/v1/admin/audit-logs/export?event_type=customer.suspended')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('X-Export-Row-Count', '1')
            ->assertHeader('X-Export-Truncated', 'false');
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertCount(2, $lines);
        $this->assertStringStartsWith('occurred_at,event_type', $lines[0]);
        $this->assertStringContainsString('customer.suspended', $lines[1]);
        $this->assertStringContainsString('تقرير احتيال', $lines[1]);
        $this->assertStringNotContainsString('role.created', $csv);

        $export = AuditLog::query()->where('event_type', 'audit.exported')->sole();
        $this->assertSame($staff->id, $export->actor_id);
        $this->assertSame('audit-logs', $export->metadata['log']);
        $this->assertSame(1, $export->metadata['row_count']);
        $this->assertSame(['event_type' => 'customer.suspended'], $export->metadata['filters']);
    }

    public function test_export_neutralises_spreadsheet_formulas(): void
    {
        SensitiveAccessLog::factory()->create(['purpose' => '=HYPERLINK("http://attacker.test","x")']);
        $this->signIn($this->staffWith(['audit.view', 'audit.export']));

        $csv = $this->get('/api/v1/admin/sensitive-access-logs/export')->assertOk()->streamedContent();

        $this->assertStringContainsString('"\'=HYPERLINK(""http://attacker.test"",""x"")"', $csv);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'audit.exported']);
    }

    public function test_export_never_carries_redacted_secrets(): void
    {
        $staff = $this->staffWith(['audit.view', 'audit.export']);
        app(AuditRecorder::class)->record('staff.updated', $staff, 'staff', $staff->id, ['token' => 'secret-token-value', 'field' => 'email']);
        $this->signIn($staff);

        $csv = $this->get('/api/v1/admin/audit-logs/export?event_type=staff.updated')->assertOk()->streamedContent();

        $this->assertStringNotContainsString('secret-token-value', $csv);
        $this->assertStringContainsString('email', $csv);
    }

    public function test_seeded_admin_holds_export_and_reviewer_does_not(): void
    {
        $this->assertTrue(Role::findByName('admin', 'staff')->hasPermissionTo('audit.export', 'staff'));
        $this->assertFalse(Role::findByName('reviewer', 'staff')->hasPermissionTo('audit.view', 'staff'));
    }

    /** @param list<string> $permissions */
    private function staffWith(array $permissions): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $role = Role::query()->create(['name' => 'audit_'.Str::lower(Str::random(8)), 'guard_name' => 'staff']);
        $role->syncPermissions($permissions);
        $staff->assignRole($role);

        return $staff;
    }

    private function signIn(StaffUser $staff): void
    {
        $this->actingAs($staff, 'staff')->withSession([
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ]);
    }
}
