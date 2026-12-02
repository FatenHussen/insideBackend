<?php

namespace Modules\Audit\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Application\Services\AuditCsvExporter;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Tests\TestCase;

/**
 * Export bounds, filter parity and log immutability for FR-ADM-12 / UC-48.
 *
 * Redaction, formula neutralisation and the audit.export grant are covered by
 * AccessLogAndExportTest; this covers what that file does not: the row-count
 * and truncation contract, that an export honours the screen's filters, the
 * reveal-to-access-log-to-export chain, and that no route mutates a log.
 */
class AuditExportLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
    }

    public function test_export_reports_its_row_count_and_flags_truncation(): void
    {
        $this->signInAdmin();
        $this->seedAuditLog();
        $this->seedAuditLog(['event_type' => 'customer.reactivated']);

        $response = $this->get('/api/v1/admin/audit-logs/export')->assertOk();
        $response->streamedContent();

        /**
         * The count is taken before the export records itself, so it reports
         * the rows the operator actually asked for rather than its own entry.
         */
        $this->assertSame('2', $response->headers->get('X-Export-Row-Count'));
        $this->assertSame('false', $response->headers->get('X-Export-Truncated'));
        $this->assertLessThanOrEqual(10000, AuditCsvExporter::ROW_LIMIT);
    }

    public function test_export_applies_the_same_filters_as_the_screen(): void
    {
        $this->signInAdmin();
        $this->seedAuditLog(['event_type' => 'customer.suspended']);
        $this->seedAuditLog(['event_type' => 'customer.reactivated']);

        $csv = $this->get('/api/v1/admin/audit-logs/export?event_type=customer.suspended')->assertOk()->streamedContent();

        // An export must not widen the result set beyond the filtered screen.
        $this->assertStringContainsString('customer.suspended', $csv);
        $this->assertStringNotContainsString('customer.reactivated', $csv);
    }

    public function test_a_phone_reveal_reaches_the_access_log_screen_and_its_export(): void
    {
        $customer = User::factory()->create(['phone' => '+963944123456']);
        $staff = $this->signInAdmin();
        $this->postJson('/api/v1/admin/customers/'.$customer->id.'/phone/reveal', ['purpose' => 'Calling about request REQ-9'])->assertOk();

        $this->getJson('/api/v1/admin/sensitive-access-logs')->assertOk()
            ->assertJsonPath('data.0.field', 'phone')
            ->assertJsonPath('data.0.target_id', $customer->id)
            ->assertJsonPath('data.0.purpose', 'Calling about request REQ-9')
            // The record proves access occurred; it never stores the value read.
            ->assertJsonMissingPath('data.0.value');

        $csv = $this->get('/api/v1/admin/sensitive-access-logs/export')->assertOk()->streamedContent();
        $this->assertStringContainsString($staff->id, $csv);
        $this->assertStringContainsString('Calling about request REQ-9', $csv);
        $this->assertStringNotContainsString($customer->phone, $csv);
    }

    public function test_logs_are_append_only_over_http_and_unreachable_without_a_staff_session(): void
    {
        $this->signInAdmin();
        $id = $this->seedAuditLog()->id;

        // INS-ROL-106 §2.2: no route updates or deletes a log record.
        $this->patchJson('/api/v1/admin/audit-logs/'.$id, ['event_type' => 'tampered'])->assertNotFound();
        $this->deleteJson('/api/v1/admin/audit-logs/'.$id)->assertNotFound();
        $this->deleteJson('/api/v1/admin/sensitive-access-logs/'.$id)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['id' => $id, 'event_type' => 'customer.suspended']);

        // A mobile token is never valid for the administrative log screens.
        $this->flushSession();
        Sanctum::actingAs(User::factory()->create(), ['customer']);
        $this->getJson('/api/v1/admin/audit-logs')->assertUnauthorized();
        $this->get('/api/v1/admin/audit-logs/export')->assertUnauthorized();
    }

    /** @param array<string, mixed> $overrides */
    private function seedAuditLog(array $overrides = []): AuditLog
    {
        $log = new AuditLog;
        $log->forceFill($overrides + [
            'event_type' => 'customer.suspended',
            'actor_type' => 'staff',
            'actor_id' => null,
            'target_type' => 'customer',
            'target_id' => null,
            'request_id' => null,
            'metadata' => [],
            'before_values' => [],
            'after_values' => [],
            'occurred_at' => now(),
        ]);
        $log->save();

        return $log;
    }

    private function signInAdmin(): StaffUser
    {
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->assignRole('admin');
        $this->flushSession();
        $this->actingAs($staff, 'staff')->withSession([
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ]);

        return $staff;
    }
}
