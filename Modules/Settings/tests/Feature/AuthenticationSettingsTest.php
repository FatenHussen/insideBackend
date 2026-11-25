<?php

namespace Modules\Settings\Tests\Feature;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Settings\Application\Actions\UpdateAuthenticationSettings;
use Modules\Settings\Domain\Rules\AuthenticationSettingSchema;
use Modules\Settings\Infrastructure\Persistence\Models\AuthenticationConfiguration;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

#[Group('phase01')]
class AuthenticationSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_safe_defaults_are_seeded_and_available_via_identity_port(): void
    {
        $this->assertSame(AuthenticationSettingSchema::DEFAULTS, app(AuthenticationSettings::class)->all());
        $this->assertDatabaseCount('authentication_settings', 1);
        $this->assertDatabaseHas('authentication_settings', ['otp_length' => 6, 'otp_attempt_limit' => 5]);
    }

    public function test_valid_update_invalidates_cached_values_and_records_before_after_audit(): void
    {
        $actor = StaffUser::factory()->create();
        $settings = app(AuthenticationSettings::class);
        $this->assertSame(300, $settings->all()['otp_expiration_seconds']);

        $result = app(UpdateAuthenticationSettings::class)->execute(['otp_expiration_seconds' => 180], $actor);

        $this->assertSame(180, $result['otp_expiration_seconds']);
        $this->assertSame(180, $settings->all()['otp_expiration_seconds']);
        $log = AuditLog::query()->where('event_type', 'settings.authentication.updated')->sole();
        $this->assertSame($actor->id, $log->actor_id);
        $this->assertSame(300, $log->before_values['otp_expiration_seconds']);
        $this->assertSame(180, $log->after_values['otp_expiration_seconds']);
        $this->assertSame(AuthenticationConfiguration::SINGLETON_ID, $log->target_id);
    }

    #[TestWith(['otp_length', 4])]
    #[TestWith(['otp_expiration_seconds', 0])]
    #[TestWith(['otp_attempt_limit', 0])]
    #[TestWith(['otp_lockout_seconds', 1])]
    #[TestWith(['staff_session_inactivity_seconds', 999999])]
    #[TestWith(['supported_languages', ['ar']])]
    #[TestWith(['supported_languages', ['ar', 'ar']])]
    #[TestWith(['mfa_required', false])]
    #[TestWith(['sms_credentials', 'forbidden'])]
    public function test_unsafe_or_secret_configuration_is_rejected(string $key, mixed $value): void
    {
        $actor = StaffUser::factory()->create();
        $this->expectException(ValidationException::class);
        app(UpdateAuthenticationSettings::class)->execute([$key => $value], $actor);
    }

    public function test_daily_limit_cannot_be_lower_than_hourly_limit(): void
    {
        $actor = StaffUser::factory()->create();
        $this->expectException(ValidationException::class);
        app(UpdateAuthenticationSettings::class)->execute(['otp_hourly_limit' => 8, 'otp_daily_limit' => 3], $actor);
    }

    public function test_settings_and_audit_write_are_atomic_when_audit_fails(): void
    {
        $actor = StaffUser::factory()->create();
        $audit = $this->mock(AuditRecorder::class);
        $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable'));

        try {
            app(UpdateAuthenticationSettings::class)->execute(['otp_expiration_seconds' => 180], $actor);
            $this->fail('Expected audit failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit unavailable', $exception->getMessage());
        }

        $this->assertSame(300, app(AuthenticationSettings::class)->all()['otp_expiration_seconds']);
        $this->assertDatabaseHas('authentication_settings', ['otp_expiration_seconds' => 300]);
    }

    public function test_settings_routes_require_mfa_and_independent_read_and_manage_permissions(): void
    {
        $this->seed(AccessControlDatabaseSeeder::class);
        $this->getJson('/api/v1/admin/settings/authentication')->assertUnauthorized();

        $staff = StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
        $session = [
            'staff.mfa_verified' => true,
            'staff.auth_version' => $staff->auth_version,
            'staff.last_activity' => now()->timestamp,
        ];

        $this->actingAs($staff, 'staff')->withSession($session)
            ->getJson('/api/v1/admin/settings/authentication')->assertForbidden();

        $staff->givePermissionTo('settings.view');
        $this->actingAs($staff, 'staff')->withSession($session)
            ->getJson('/api/v1/admin/settings/authentication')->assertOk()
            ->assertJsonPath('data.otp_length', 6);

        $this->patchJson('/api/v1/admin/settings/authentication', ['otp_expiration_seconds' => 180])
            ->assertForbidden();

        $staff->givePermissionTo('settings.manage');
        $this->actingAs($staff, 'staff')->withSession($session)
            ->patchJson('/api/v1/admin/settings/authentication', ['otp_expiration_seconds' => 180])
            ->assertOk()->assertJsonPath('data.otp_expiration_seconds', 180);

        $this->patchJson('/api/v1/admin/settings/authentication', ['mfa_required' => false])
            ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }
}
