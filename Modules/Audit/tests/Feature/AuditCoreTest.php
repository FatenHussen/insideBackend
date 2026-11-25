<?php

namespace Modules\Audit\Tests\Feature;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

#[Group('phase01')]
class AuditCoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_authentication_audit_records_uuid_actor_target_request_and_timestamp(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $requestId = (string) Str::uuid();
        request()->attributes->set(ApiResponse::REQUEST_ID, $requestId);

        app(AuditRecorder::class)->record('staff.login.success', $staff, 'staff', $staff->id, ['outcome' => 'success']);

        $log = AuditLog::query()->sole();
        $this->assertTrue(Str::isUuid($log->id));
        $this->assertSame($staff->id, $log->actor_id);
        $this->assertSame($staff->id, $log->target_id);
        $this->assertSame($requestId, $log->request_id);
        $this->assertSame('success', $log->metadata['outcome']);
        $this->assertSame(now()->toISOString(), $log->occurred_at->toISOString());
    }

    public function test_nested_secret_fields_are_removed_before_persistence(): void
    {
        app(AuditRecorder::class)->record('staff.login.failure', metadata: [
            'outcome' => 'failed',
            'password' => 'must-not-persist',
            'headers' => ['Authorization' => 'Bearer secret', 'Cookie' => 'session-secret', 'safe' => 'kept'],
            'nested' => [
                'password_hash' => 'hash-secret',
                'otp_code' => '654321',
                'MFA-Secret' => 'totp-secret',
                'recovery_codes' => ['recovery-secret'],
                'access_token' => 'token-secret',
                'object' => (object) ['password' => 'object-secret'],
            ],
            'message' => 'Bearer opaque-secret',
            'url' => 'https://example.test?access_token=query-secret',
        ], before: ['name' => 'Before', 'password' => 'old-secret'], after: ['name' => 'After', 'totp_secret' => 'new-secret']);

        $log = AuditLog::query()->sole();
        $encoded = json_encode($log->toArray(), JSON_THROW_ON_ERROR);
        foreach (['must-not-persist', 'session-secret', 'hash-secret', '654321', 'totp-secret', 'recovery-secret', 'token-secret', 'object-secret', 'opaque-secret', 'query-secret', 'old-secret', 'new-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
        $this->assertSame('kept', $log->metadata['headers']['safe']);
        $this->assertSame(['name' => 'Before'], $log->before_values);
        $this->assertSame(['name' => 'After'], $log->after_values);
    }

    #[TestWith(['update'])]
    #[TestWith(['delete'])]
    public function test_eloquent_audit_mutations_are_rejected(string $operation): void
    {
        $log = AuditLog::factory()->create();
        $this->expectException(LogicException::class);

        if ($operation === 'update') {
            $log->setAttribute('event_type', 'forged.event')->save();
        } else {
            $log->delete();
        }
    }

    #[TestWith(['audit_logs', 'update'])]
    #[TestWith(['audit_logs', 'delete'])]
    #[TestWith(['sensitive_access_logs', 'update'])]
    #[TestWith(['sensitive_access_logs', 'delete'])]
    public function test_database_rejects_audit_mutations_even_when_model_events_are_bypassed(string $table, string $operation): void
    {
        $record = $table === 'audit_logs' ? AuditLog::factory()->create() : SensitiveAccessLog::factory()->create();
        $this->expectException(QueryException::class);

        if ($operation === 'update') {
            DB::table($table)->where('id', $record->getKey())->update(['metadata' => '{}']);
        } else {
            DB::table($table)->where('id', $record->getKey())->delete();
        }
    }

    public function test_audit_endpoint_requires_completed_staff_mfa_and_audit_permission(): void
    {
        $this->seed(AccessControlDatabaseSeeder::class);
        AuditLog::factory()->count(3)->create();

        $this->getJson('/api/v1/admin/audit-logs')->assertUnauthorized();

        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $this->actingAs($staff, 'staff')->withSession($this->fullSession($staff))
            ->getJson('/api/v1/admin/audit-logs')->assertForbidden();

        $staff->givePermissionTo('audit.view');
        $this->actingAs($staff, 'staff')->withSession($this->fullSession($staff))
            ->getJson('/api/v1/admin/audit-logs?per_page=2')
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.pagination.total', 3);

        $this->actingAs($staff, 'staff')->withSession(['staff.mfa_verified' => false])
            ->getJson('/api/v1/admin/audit-logs')->assertUnauthorized();
    }

    public function test_audit_query_filters_and_pagination_inputs_are_validated(): void
    {
        $this->seed(AccessControlDatabaseSeeder::class);
        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $staff->givePermissionTo('audit.view');
        AuditLog::factory()->create(['event_type' => 'account.created']);
        AuditLog::factory()->create(['event_type' => 'staff.login.success']);

        $this->actingAs($staff, 'staff')->withSession($this->fullSession($staff))
            ->getJson('/api/v1/admin/audit-logs?event_type=account.created')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event_type', 'account.created');

        $this->getJson('/api/v1/admin/audit-logs?per_page=101&actor_id=unsafe')
            ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_audit_api_has_no_update_or_delete_operation(): void
    {
        $log = AuditLog::factory()->create();
        $this->patchJson('/api/v1/admin/audit-logs/'.$log->id, [])->assertNotFound();
        $this->deleteJson('/api/v1/admin/audit-logs/'.$log->id)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
    }

    /** @return array<string, bool|int> */
    private function fullSession(StaffUser $staff): array
    {
        return [
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ];
    }
}
