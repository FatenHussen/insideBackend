<?php

namespace Modules\Identity\Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Modules\AccessControl\Application\Services\SecurityAdministration;
use Modules\Identity\Infrastructure\Persistence\Models\PersonalAccessToken;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use OTPHP\InternalClock;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[Group('staff-authentication')]
class StaffAuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const PASSWORD = 'Testing-Staff-Password-42!';

    public function test_password_step_returns_a_challenge_token_that_cannot_reach_admin_routes(): void
    {
        $staff = StaffUser::factory()->create(['username' => 'reviewer']);

        $response = $this->postJson('/api/v1/admin/auth/login', ['login' => 'REVIEWER', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', true)
            ->assertJsonPath('data.enrollment_required', true)
            ->assertJsonPath('data.expires_in', 300)
            ->assertJsonMissingPath('data.token');

        $challenge = $response->json('data.challenge_token');
        $this->assertIsString($challenge);
        $token = PersonalAccessToken::findToken($challenge);
        $this->assertSame($staff->id, $token?->tokenable_id);
        $this->assertSame(['mfa:pending'], $token->abilities);
        $this->assertSame(now()->addSeconds(300)->timestamp, $token->expires_at?->timestamp);
        $this->withToken($challenge)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
    }

    public function test_login_accepts_the_username_or_the_email_case_insensitively(): void
    {
        StaffUser::factory()->create(['username' => 'maria', 'email' => 'Maria@Admin.com']);

        $this->postJson('/api/v1/admin/auth/login', ['login' => 'maria@admin.com', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.mfa_required', true);
        $this->postJson('/api/v1/admin/auth/login', ['login' => ' MARIA ', 'password' => self::PASSWORD])->assertOk();

        $this->postJson('/api/v1/admin/auth/login', ['login' => 'maria@admin.com', 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonPath('error.details.credentials.0', 'The supplied credentials are invalid.');
        $this->postJson('/api/v1/admin/auth/login', ['password' => self::PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrorFor('login', 'error.details');
    }

    public function test_enrollment_returns_an_access_token_and_recovery_codes_once_and_consumes_the_challenge(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $challenge = $this->passwordStep($staff);

        $enrollment = $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/enroll')->assertOk();
        $secret = $enrollment->json('data.secret');
        $this->assertStringStartsWith('otpauth://totp/', $enrollment->json('data.provisioning_uri'));
        $this->assertNotSame($secret, DB::table('staff_users')->where('id', $staff->id)->value('mfa_secret'));

        $response = $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/confirm', ['code' => $this->code($secret)])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_at', now()->addMinutes(720)->toIso8601String())
            ->assertJsonPath('data.staff.id', $staff->id)
            ->assertJsonPath('data.staff.mfa_enrolled', true)
            ->assertJsonCount(10, 'data.recovery_codes');

        $accessToken = $response->json('data.token');
        $this->assertSame(['staff'], PersonalAccessToken::findToken($accessToken)?->abilities);
        $this->assertNull(PersonalAccessToken::findToken($challenge));
        $this->assertNotContains($response->json('data.recovery_codes.0'), $staff->fresh()->recovery_codes);

        $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/enroll')->assertUnauthorized();
        $this->withToken($accessToken)->postJson('/api/v1/admin/auth/mfa/enroll')->assertUnauthorized();
        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')->assertOk()
            ->assertJsonPath('data.id', $staff->id)
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.mfa_secret');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.login_succeeded', 'actor_id' => $staff->id]);
    }

    public function test_verify_returns_an_access_token_without_recovery_codes(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $secret = $this->completeEnrollment($staff)['secret'];
        $this->travel(31)->seconds();
        $challenge = $this->passwordStep($staff);

        $response = $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $this->code($secret)])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.staff.id', $staff->id)
            ->assertJsonMissingPath('data.recovery_codes');

        $this->withToken($response->json('data.token'))->getJson('/api/v1/admin/auth/me')->assertOk();
        $this->assertNull(PersonalAccessToken::findToken($challenge));
    }

    public function test_totp_replay_is_rejected_after_another_password_step(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $secret = $this->completeEnrollment($staff)['secret'];
        $challenge = $this->passwordStep($staff);

        $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $this->code($secret)])
            ->assertUnprocessable()->assertJsonPath('error.details.code.0', 'The verification code is invalid or has already been used.');
        $this->travel(31)->seconds();
        $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $this->code($secret)])->assertOk();
    }

    public function test_recovery_code_is_consumed_and_cannot_be_used_again(): void
    {
        $staff = StaffUser::factory()->create();
        $recoveryCode = $this->completeEnrollment($staff)['recovery_codes'][0];

        $this->withToken($this->passwordStep($staff))->postJson('/api/v1/admin/auth/mfa/verify', ['recovery_code' => $recoveryCode])->assertOk();

        $this->assertCount(9, $staff->fresh()->recovery_codes);
        $this->withToken($this->passwordStep($staff))->postJson('/api/v1/admin/auth/mfa/verify', ['recovery_code' => $recoveryCode])->assertUnprocessable();
    }

    public function test_login_lockout_survives_new_attempts_and_expires_after_configured_duration(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/admin/auth/login', ['login' => $staff->username, 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson('/api/v1/admin/auth/login', ['login' => $staff->username, 'password' => self::PASSWORD])
            ->assertTooManyRequests()->assertHeader('Retry-After', '900')->assertJsonMissingPath('data');

        $this->travel(901)->seconds();
        $this->passwordStep($staff);
    }

    public function test_mfa_failures_lock_the_account_across_password_steps(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $this->completeEnrollment($staff);
        $challenge = $this->passwordStep($staff);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/verify', ['code' => '000000'])->assertUnprocessable();
        }

        $this->withToken($this->passwordStep($staff))->postJson('/api/v1/admin/auth/mfa/verify', ['code' => '000000'])->assertTooManyRequests();
    }

    public function test_challenge_expires_after_five_minutes_and_a_new_password_step_replaces_it(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $expired = $this->passwordStep($staff);
        $this->travel(301)->seconds();

        $this->withToken($expired)->postJson('/api/v1/admin/auth/mfa/enroll')
            ->assertUnauthorized()->assertJsonPath('error.code', 'TOKEN_EXPIRED');
        $this->assertNull(PersonalAccessToken::findToken($expired));

        $first = $this->passwordStep($staff);
        $second = $this->passwordStep($staff);
        $this->withToken($first)->postJson('/api/v1/admin/auth/mfa/enroll')->assertUnauthorized();
        $this->withToken($second)->postJson('/api/v1/admin/auth/mfa/enroll')->assertOk();
    }

    public function test_staff_revocation_deletes_access_and_challenge_tokens(): void
    {
        $staff = StaffUser::factory()->create();
        $accessToken = $this->completeEnrollment($staff)['token'];
        $challenge = $this->passwordStep($staff);

        app(SecurityAdministration::class)->revoke($staff);

        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
        $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/verify', ['code' => '000000'])->assertUnauthorized();
        $this->assertSame(0, $staff->tokens()->count());
    }

    public function test_suspended_staff_token_is_rejected(): void
    {
        $staff = StaffUser::factory()->create();
        $accessToken = $this->completeEnrollment($staff)['token'];
        $staff->forceFill(['status' => 'suspended'])->save();

        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
        $this->assertNull(PersonalAccessToken::findToken($accessToken));
    }

    public function test_inactivity_beyond_the_configured_window_expires_the_token(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $accessToken = $this->completeEnrollment($staff)['token'];

        // Activity inside the 1800 s window keeps the token alive.
        $this->travel(1700)->seconds();
        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')->assertOk();
        $this->travel(1700)->seconds();
        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')->assertOk();

        $this->travel(1800)->seconds();
        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')
            ->assertUnauthorized()->assertJsonPath('error.code', 'TOKEN_EXPIRED');
        $this->assertNull(PersonalAccessToken::findToken($accessToken));
    }

    public function test_access_token_expires_at_its_absolute_lifetime_despite_activity(): void
    {
        $this->freezeTime();
        config(['sanctum.staff_token_ttl_minutes' => 30]);
        $staff = StaffUser::factory()->create();
        $accessToken = $this->completeEnrollment($staff)['token'];

        $this->travel(20)->minutes();
        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')->assertOk();
        $this->travel(11)->minutes();
        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')
            ->assertUnauthorized()->assertJsonPath('error.code', 'TOKEN_EXPIRED');
    }

    public function test_logout_deletes_only_the_current_token(): void
    {
        $this->freezeTime();
        $staff = StaffUser::factory()->create();
        $secret = $this->completeEnrollment($staff)['secret'];
        $this->travel(31)->seconds();
        $laptop = $this->withToken($this->passwordStep($staff))->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $this->code($secret)])->json('data.token');
        $this->travel(31)->seconds();
        $phone = $this->withToken($this->passwordStep($staff))->postJson('/api/v1/admin/auth/mfa/verify', ['code' => $this->code($secret)])->json('data.token');

        $this->withToken($laptop)->postJson('/api/v1/admin/auth/logout')->assertOk()->assertJsonPath('data.logged_out', true);

        $this->withToken($laptop)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
        $this->withToken($phone)->getJson('/api/v1/admin/auth/me')->assertOk();
    }

    public function test_password_change_checks_current_password_and_deletes_every_token(): void
    {
        $staff = StaffUser::factory()->create();
        $accessToken = $this->completeEnrollment($staff)['token'];
        $otherDevice = $staff->createToken('staff-dashboard', ['staff'], now()->addHour())->plainTextToken;

        $this->withToken($accessToken)->postJson('/api/v1/admin/auth/password/change', [
            'current_password' => 'wrong', 'password' => 'New-Strong-Staff-43!', 'password_confirmation' => 'New-Strong-Staff-43!',
        ])->assertUnprocessable();

        $this->withToken($accessToken)->postJson('/api/v1/admin/auth/password/change', [
            'current_password' => self::PASSWORD, 'password' => 'New-Strong-Staff-43!', 'password_confirmation' => 'New-Strong-Staff-43!',
        ])->assertOk()->assertJsonPath('data.reauthentication_required', true);

        $this->assertTrue(Hash::check('New-Strong-Staff-43!', $staff->fresh()->password));
        $this->assertSame(0, $staff->tokens()->count());
        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
        $this->withToken($otherDevice)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
    }

    public function test_customer_and_staff_tokens_cannot_cross_guards(): void
    {
        $customer = User::factory()->create();
        $customerToken = $customer->createToken('test-device', ['*'])->plainTextToken;
        $this->withToken($customerToken)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();

        $staffToken = $this->completeEnrollment(StaffUser::factory()->create())['token'];
        $this->withToken($staffToken)->getJson('/api/v1/mobile/auth/me')->assertUnauthorized();
    }

    public function test_admin_api_is_stateless_without_session_cookies_or_csrf(): void
    {
        $staff = StaffUser::factory()->create();

        $login = $this->postJson('/api/v1/admin/auth/login', ['login' => $staff->username, 'password' => self::PASSWORD])->assertOk();

        $this->assertSame([], $login->headers->getCookies());
        $this->getJson('/sanctum/csrf-cookie')->assertNotFound();
        $this->getJson('/api/v1/admin/auth/me')->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    public function test_login_and_mfa_endpoints_are_rate_limited_per_ip(): void
    {
        $staff = StaffUser::factory()->create();
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => '000000'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/admin/auth/login', ['login' => $staff->username, 'password' => self::PASSWORD])
            ->assertTooManyRequests()->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    private function passwordStep(StaffUser $staff): string
    {
        return $this->withoutToken()
            ->postJson('/api/v1/admin/auth/login', ['login' => $staff->username, 'password' => self::PASSWORD])
            ->assertOk()->json('data.challenge_token');
    }

    /** @return array{secret: string, recovery_codes: array<int, string>, token: string} */
    private function completeEnrollment(StaffUser $staff): array
    {
        $challenge = $this->passwordStep($staff);
        $secret = $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/enroll')->assertOk()->json('data.secret');
        $response = $this->confirm($challenge, $secret);

        return ['secret' => $secret, 'recovery_codes' => $response->json('data.recovery_codes'), 'token' => $response->json('data.token')];
    }

    /** @return TestResponse<Response> */
    private function confirm(string $challenge, string $secret): TestResponse
    {
        return $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/confirm', ['code' => $this->code($secret)])->assertOk();
    }

    private function code(string $secret): string
    {
        return TOTP::createFromSecret($secret, new InternalClock)->at(now()->timestamp);
    }
}
