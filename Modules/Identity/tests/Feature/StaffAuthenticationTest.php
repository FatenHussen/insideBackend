<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use OTPHP\InternalClock;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('staff-authentication')]
class StaffAuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_password_step_is_pending_and_cannot_access_admin_profile_before_mfa(): void
    {
        $staff = StaffUser::factory()->create(['username' => 'reviewer']);

        $this->postJson('/api/v1/admin/auth/login', ['username' => 'REVIEWER', 'password' => 'Testing-Staff-Password-42!'])
            ->assertOk()->assertJsonPath('data.mfa_required', true)->assertJsonPath('data.enrollment_required', true);
        $this->assertGuest('staff');
        $this->assertSame($staff->id, session('staff.pending.id'));
        $this->continueSession();
        $this->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
    }

    public function test_password_step_accepts_the_staff_email_as_identifier(): void
    {
        $staff = StaffUser::factory()->create(['username' => 'maria', 'email' => 'Maria@Admin.com']);

        // The dashboard login form sends the email; matching ignores case.
        $this->postJson('/api/v1/admin/auth/login', ['email' => 'maria@admin.com', 'password' => 'Testing-Staff-Password-42!'])
            ->assertOk()->assertJsonPath('data.mfa_required', true);
        $this->assertSame($staff->id, session('staff.pending.id'));

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'maria@admin.com', 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/auth/login', ['password' => 'Testing-Staff-Password-42!'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/auth/login', ['username' => 'maria', 'email' => 'maria@admin.com', 'password' => 'x'])->assertUnprocessable();
    }

    public function test_enrollment_encrypts_secret_returns_recovery_once_and_regenerates_session_after_mfa(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $this->passwordStep($staff);
        $pendingSessionId = session()->getId();
        $enrollment = $this->postJson('/api/v1/admin/auth/mfa/enroll')->assertOk();
        $secret = $enrollment->json('data.secret');
        $this->assertStringStartsWith('otpauth://totp/', $enrollment->json('data.provisioning_uri'));
        $this->assertNotSame($secret, DB::table('staff_users')->where('id', $staff->id)->value('mfa_secret'));
        $this->continueSession();

        $response = $this->postJson('/api/v1/admin/auth/mfa/confirm', ['code' => $this->code($secret)]);

        $response->assertOk()->assertJsonPath('data.staff.id', $staff->id)->assertJsonCount(10, 'data.recovery_codes');
        $this->assertNotSame($pendingSessionId, session()->getId());
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->assertNull(session('staff.pending'));
        $this->assertNotContains($response->json('data.recovery_codes.0'), $staff->fresh()->recovery_codes);
        $this->continueSession();
        $this->getJson('/api/v1/admin/auth/me')->assertOk()
            ->assertJsonPath('data.mfa_enrolled', true)->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.mfa_secret');
        $this->postJson('/api/v1/admin/auth/mfa/enroll')->assertUnauthorized();
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.login_succeeded', 'actor_id' => $staff->id]);
    }

    public function test_totp_replay_is_rejected_after_another_password_step(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $secret = $this->completeEnrollment($staff)['secret'];
        $this->postJson('/api/v1/admin/auth/logout')->assertOk();
        $this->continueSession();
        $this->passwordStep($staff);

        $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $this->code($secret)])->assertUnprocessable();
        $this->assertGuest('staff');
        $this->travel(31)->seconds();
        $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $this->code($secret)])->assertOk();
    }

    public function test_recovery_code_is_consumed_atomically_and_cannot_be_used_again(): void
    {
        $staff = StaffUser::factory()->create();
        $recoveryCode = $this->completeEnrollment($staff)['recovery_codes'][0];
        $this->postJson('/api/v1/admin/auth/logout')->assertOk();
        $this->continueSession();
        $this->passwordStep($staff);

        $this->postJson('/api/v1/admin/auth/mfa/verify', ['recovery_code' => $recoveryCode])->assertOk();

        $this->assertCount(9, $staff->fresh()->recovery_codes);
        $this->continueSession();
        $this->postJson('/api/v1/admin/auth/logout')->assertOk();
        $this->continueSession();
        $this->passwordStep($staff);
        $this->postJson('/api/v1/admin/auth/mfa/verify', ['recovery_code' => $recoveryCode])->assertUnprocessable();
        $this->assertGuest('staff');
    }

    public function test_login_lockout_survives_new_sessions_and_expires_after_configured_duration(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/admin/auth/login', ['username' => $staff->username, 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson('/api/v1/admin/auth/login', ['username' => $staff->username, 'password' => 'Testing-Staff-Password-42!'])
            ->assertTooManyRequests()->assertHeader('Retry-After', '900');

        $this->travel(901)->seconds();
        $this->passwordStep($staff);
        $this->assertGuest('staff');
    }

    public function test_mfa_failures_lock_account_without_resetting_on_password_reauthentication(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $this->completeEnrollment($staff);
        $this->postJson('/api/v1/admin/auth/logout')->assertOk();
        $this->continueSession();
        $this->passwordStep($staff);
        $wrongCode = '000000';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $wrongCode])->assertUnprocessable();
        }
        $this->passwordStep($staff);

        $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $wrongCode])->assertTooManyRequests();
        $this->assertGuest('staff');
    }

    public function test_pending_context_expires_and_is_invalidated_by_auth_version_change(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $this->passwordStep($staff);
        $this->travel(301)->seconds();
        $this->postJson('/api/v1/admin/auth/mfa/enroll')->assertUnauthorized();
        $this->continueSession();
        $this->passwordStep($staff);
        $staff->increment('auth_version');

        $this->postJson('/api/v1/admin/auth/mfa/enroll')->assertUnauthorized();
    }

    public function test_suspension_revocation_and_inactivity_reject_previously_completed_sessions(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $this->completeEnrollment($staff);
        $staff->forceFill(['status' => 'suspended'])->save();

        $this->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
        $this->assertGuest('staff');
        $staff->forceFill(['status' => 'active'])->save();
        $this->continueSession();
        $this->passwordStep($staff);
        $this->travel(31)->seconds();
        $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $this->code($staff->fresh()->mfa_secret)])->assertOk();
        $this->continueSession();
        $this->travel(1801)->seconds();
        $this->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
    }

    public function test_password_change_checks_current_password_and_revokes_all_sessions(): void
    {
        $staff = StaffUser::factory()->create();
        $this->completeEnrollment($staff);
        $this->postJson('/api/v1/admin/auth/password/change', [
            'current_password' => 'wrong', 'password' => 'New-Strong-Staff-43!', 'password_confirmation' => 'New-Strong-Staff-43!',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/admin/auth/password/change', [
            'current_password' => 'Testing-Staff-Password-42!', 'password' => 'New-Strong-Staff-43!', 'password_confirmation' => 'New-Strong-Staff-43!',
        ])->assertOk()->assertJsonPath('data.reauthentication_required', true);

        $this->assertTrue(Hash::check('New-Strong-Staff-43!', $staff->fresh()->password));
        $this->assertSame(2, $staff->fresh()->auth_version);
        $this->assertGuest('staff');
        $this->continueSession();
        $this->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
    }

    public function test_auth_version_revocation_invalidates_a_completed_session(): void
    {
        $staff = StaffUser::factory()->create();
        $this->completeEnrollment($staff);
        $staff->increment('auth_version');

        $this->getJson('/api/v1/admin/auth/me')->assertUnauthorized();

        $this->assertGuest('staff');
    }

    public function test_database_staff_session_persists_uuid_without_touching_legacy_sessions(): void
    {
        config(['session.driver' => 'database']);
        $staff = StaffUser::factory()->create();

        $this->completeEnrollment($staff);

        $this->assertDatabaseHas('staff_sessions', ['user_id' => $staff->id]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $staff->id]);
        $this->getJson('/api/v1/admin/auth/me')->assertOk()->assertJsonPath('data.id', $staff->id);
    }

    public function test_customer_bearer_token_cannot_authenticate_staff_and_staff_session_is_not_customer_identity(): void
    {
        $customer = User::factory()->create();
        $token = $customer->createToken('test-device')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
        $this->withoutToken();
        $this->continueSession();
        $staff = StaffUser::factory()->create();
        $this->completeEnrollment($staff);

        $this->getJson('/api/v1/mobile/auth/me')->assertUnauthorized();
    }

    public function test_staff_mutations_enforce_csrf_and_official_cookie_endpoint_bootstraps_staff_session(): void
    {
        $staff = StaffUser::factory()->create();
        $this->app->instance('env', 'local');
        $this->getJson('/sanctum/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN')->assertCookie('inside_staff_session');
        $this->continueSession();

        $this->postJson('/api/v1/admin/auth/login', ['username' => $staff->username, 'password' => 'Testing-Staff-Password-42!'])
            ->assertStatus(419)->assertJsonPath('error.code', 'CSRF_TOKEN_MISMATCH');

        $this->postJson('/api/v1/admin/auth/login', ['username' => $staff->username, 'password' => 'Testing-Staff-Password-42!'], ['X-CSRF-TOKEN' => session()->token()])->assertOk();
    }

    private function passwordStep(StaffUser $staff): void
    {
        $this->postJson('/api/v1/admin/auth/login', ['username' => $staff->username, 'password' => 'Testing-Staff-Password-42!'])->assertOk();
        $this->continueSession();
    }

    /** @return array{secret: string, recovery_codes: array<int, string>} */
    private function completeEnrollment(StaffUser $staff): array
    {
        $this->passwordStep($staff);
        $secret = $this->postJson('/api/v1/admin/auth/mfa/enroll')->assertOk()->json('data.secret');
        $this->continueSession();
        $response = $this->postJson('/api/v1/admin/auth/mfa/confirm', ['code' => $this->code($secret)])->assertOk();
        $this->continueSession();

        return ['secret' => $secret, 'recovery_codes' => $response->json('data.recovery_codes')];
    }

    private function code(string $secret): string
    {
        return TOTP::createFromSecret($secret, new InternalClock)->at(now()->timestamp);
    }

    private function continueSession(): void
    {
        $this->withCookie('inside_staff_session', session()->getId());
    }
}
