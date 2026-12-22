<?php

namespace Modules\AccessControl\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\AccessControl\Database\Seeders\AccessControlDatabaseSeeder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffInvitation;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Mail\StaffInvitationMail;
use OTPHP\InternalClock;
use OTPHP\TOTP;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

/** UC-48: a new staff member is invited by email to set the password, then signs in and enrolls MFA. */
class StaffInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Chosen-Staff-Password-42!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlDatabaseSeeder::class);
        Mail::fake();
        config(['inside.dashboard_url' => 'https://dashboard.inside.test/']);
    }

    public function test_creating_staff_without_a_password_emails_an_invitation_and_blocks_sign_in(): void
    {
        $this->freezeTime();
        $administrator = $this->administrator();
        $this->signIn($administrator);

        $response = $this->invite()->assertCreated()
            ->assertJsonPath('data.staff.username', 'invitee')
            ->assertJsonPath('data.staff.status', 'invited')
            ->assertJsonPath('data.staff.invitation.status', 'pending')
            ->assertJsonPath('data.staff.invitation.sent_at', now()->toIso8601String())
            ->assertJsonPath('data.staff.invitation.expires_at', now()->addHours(72)->toIso8601String())
            ->assertJsonMissingPath('data.staff.invitation.token');

        $staff = StaffUser::query()->findOrFail($response->json('data.staff.id'));
        $token = $this->sentToken('invitee@example.test');
        $this->assertSame(64, strlen($token));
        $invitation = StaffInvitation::query()->where('staff_user_id', $staff->id)->sole();
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertSame($administrator->id, $invitation->invited_by);
        $this->assertDatabaseMissing('staff_invitations', ['token_hash' => $token]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.created', 'target_id' => $staff->id]);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.invited', 'target_id' => $staff->id, 'actor_id' => $administrator->id]);

        $mail = Mail::sent(StaffInvitationMail::class)->sole();
        $this->assertSame('https://dashboard.inside.test/accept-invitation?token='.$token, $mail->acceptUrl);
        $mail->assertSeeInHtml($mail->acceptUrl)->assertSeeInHtml('قبول الدعوة')->assertSeeInHtml('Accept invitation')
            ->assertSeeInText($mail->acceptUrl)->assertSeeInText('invitee');

        $this->withoutToken()->postJson('/api/v1/admin/auth/login', ['login' => 'invitee', 'password' => self::PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrorFor('credentials', 'error.details');
        $this->postJson('/api/v1/admin/auth/login', ['login' => 'invitee@example.test', 'password' => $token])
            ->assertUnprocessable()->assertJsonValidationErrorFor('credentials', 'error.details');

        $this->signIn($administrator);
        $this->getJson('/api/v1/admin/staff?status=invited')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $staff->id)
            ->assertJsonPath('data.items.0.invitation.status', 'pending')
            ->assertJsonPath('data.items.0.invitation.expires_at', now()->addHours(72)->toIso8601String());
        $this->getJson("/api/v1/admin/staff/{$administrator->id}")->assertOk()->assertJsonPath('data.staff.invitation', null);
    }

    public function test_an_invitation_needs_an_email_address(): void
    {
        $this->signIn($this->administrator());

        $this->postJson('/api/v1/admin/staff', ['username' => 'no.email', 'full_name' => 'No Email'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('email', 'error.details');

        $this->assertDatabaseMissing('staff_users', ['username' => 'no.email']);
        Mail::assertNothingSent();
    }

    public function test_invitation_expiry_is_configurable(): void
    {
        $this->freezeTime();
        config(['identity.staff_invitation_ttl_hours' => 24]);
        $this->signIn($this->administrator());

        $this->invite()->assertCreated()->assertJsonPath('data.staff.invitation.expires_at', now()->addHours(24)->toIso8601String());
    }

    public function test_accepting_sets_the_password_and_the_member_signs_in_with_forced_mfa_enrollment(): void
    {
        $this->freezeTime();
        $administrator = $this->administrator();
        $this->signIn($administrator);
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        $token = $this->sentToken('invitee@example.test');

        $this->accept($token)->assertOk()
            ->assertJsonPath('data.invitation_accepted', true)
            ->assertJsonPath('data.username', 'invitee')
            ->assertJsonPath('data.mfa_enrollment_required', true)
            ->assertHeader('Cache-Control', 'no-store, private');

        $staff = StaffUser::query()->findOrFail($staffId);
        $this->assertSame('active', $staff->status);
        $this->assertTrue(Hash::check(self::PASSWORD, $staff->password));
        $this->assertNotNull($staff->password_changed_at);
        $this->assertNull($staff->mfa_confirmed_at);
        $this->assertNotNull(StaffInvitation::query()->where('staff_user_id', $staffId)->sole()->accepted_at);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.invitation_accepted', 'target_id' => $staffId, 'actor_id' => $staffId]);

        $challenge = $this->postJson('/api/v1/admin/auth/login', ['login' => 'invitee', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.mfa_required', true)->assertJsonPath('data.enrollment_required', true)
            ->json('data.challenge_token');
        $this->withToken($challenge)->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
        $secret = $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/enroll')->assertOk()->json('data.secret');
        $accessToken = $this->withToken($challenge)->postJson('/api/v1/admin/auth/mfa/confirm', ['code' => $this->code($secret)])
            ->assertOk()->assertJsonPath('data.staff.id', $staffId)->json('data.token');
        $this->withToken($accessToken)->getJson('/api/v1/admin/auth/me')->assertOk()->assertJsonPath('data.id', $staffId);

        $this->signIn($administrator);
        $this->getJson("/api/v1/admin/staff/{$staffId}")->assertOk()
            ->assertJsonPath('data.staff.status', 'active')
            ->assertJsonPath('data.staff.invitation.status', 'accepted');
    }

    public function test_a_used_token_cannot_be_accepted_again(): void
    {
        $this->signIn($this->administrator());
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        $token = $this->sentToken('invitee@example.test');
        $this->accept($token)->assertOk();
        $passwordHash = StaffUser::query()->findOrFail($staffId)->password;

        $this->accept($token, 'Another-Staff-Password-42!')
            ->assertUnprocessable()->assertJsonPath('error.code', 'STAFF_INVITATION_INVALID');

        $this->assertSame($passwordHash, StaffUser::query()->findOrFail($staffId)->password);
    }

    public function test_unknown_token_and_weak_password_are_rejected(): void
    {
        $this->signIn($this->administrator());
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        $token = $this->sentToken('invitee@example.test');

        $this->accept(bin2hex(random_bytes(32)))->assertUnprocessable()->assertJsonPath('error.code', 'STAFF_INVITATION_INVALID');
        $this->withoutToken()->postJson('/api/v1/admin/auth/invitations/accept', ['token' => $token, 'password' => 'weak', 'password_confirmation' => 'weak'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_ERROR')->assertJsonValidationErrorFor('password', 'error.details');
        $this->withoutToken()->postJson('/api/v1/admin/auth/invitations/accept', ['token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => 'Different-Password-42!'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('password', 'error.details');

        $this->assertSame('invited', StaffUser::query()->findOrFail($staffId)->status);
    }

    public function test_an_expired_token_is_rejected_until_the_invitation_is_resent(): void
    {
        $this->freezeTime();
        $administrator = $this->administrator();
        $this->signIn($administrator);
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        $token = $this->sentToken('invitee@example.test');
        $this->travel(72)->hours();
        $this->travel(1)->second();

        $this->accept($token)->assertUnprocessable()->assertJsonPath('error.code', 'STAFF_INVITATION_EXPIRED');
        $this->assertSame('invited', StaffUser::query()->findOrFail($staffId)->status);

        $this->signIn($administrator);
        $this->getJson("/api/v1/admin/staff/{$staffId}")->assertOk()->assertJsonPath('data.staff.invitation.status', 'expired');
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertOk()
            ->assertJsonPath('data.staff.invitation.status', 'pending')
            ->assertJsonPath('data.staff.invitation.expires_at', now()->addHours(72)->toIso8601String());

        $this->accept($token)->assertUnprocessable()->assertJsonPath('error.code', 'STAFF_INVITATION_INVALID');
        $this->accept($this->sentToken('invitee@example.test'))->assertOk();
    }

    public function test_resend_revokes_the_previous_token_and_emails_a_new_one(): void
    {
        $administrator = $this->administrator();
        $this->signIn($administrator);
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        $firstToken = $this->sentToken('invitee@example.test');

        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertOk()
            ->assertJsonPath('data.staff.id', $staffId)
            ->assertJsonPath('data.staff.status', 'invited')
            ->assertJsonPath('data.staff.invitation.status', 'pending');

        Mail::assertSentCount(2);
        $secondToken = $this->sentToken('invitee@example.test');
        $this->assertNotSame($firstToken, $secondToken);
        $this->assertNotNull(StaffInvitation::query()->where('token_hash', hash('sha256', $firstToken))->sole()->revoked_at);
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.invitation_resent', 'target_id' => $staffId, 'actor_id' => $administrator->id]);

        $this->accept($firstToken)->assertUnprocessable()->assertJsonPath('error.code', 'STAFF_INVITATION_INVALID');
        $this->accept($secondToken)->assertOk();
    }

    public function test_resend_needs_a_pending_invitation(): void
    {
        $this->signIn($this->administrator());
        $createdWithPassword = $this->member();
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        $this->accept($this->sentToken('invitee@example.test'))->assertOk();

        $this->signIn($this->administrator());
        $this->postJson("/api/v1/admin/staff/{$createdWithPassword->id}/invitation/resend")
            ->assertConflict()->assertJsonPath('error.code', 'STAFF_INVITATION_NOT_PENDING');
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")
            ->assertConflict()->assertJsonPath('error.code', 'STAFF_INVITATION_NOT_PENDING');
        $this->postJson('/api/v1/admin/staff/'.Str::uuid().'/invitation/resend')->assertNotFound();

        Mail::assertSentCount(1);
    }

    public function test_creating_staff_with_a_password_activates_the_account_without_an_invitation(): void
    {
        $this->signIn($this->administrator());

        $this->postJson('/api/v1/admin/staff', [
            'username' => 'direct', 'full_name' => 'Direct Member', 'email' => 'direct@example.test',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ])->assertCreated()->assertJsonPath('data.staff.status', 'active')->assertJsonPath('data.staff.invitation', null);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('staff_invitations', 0);
        $this->withoutToken()->postJson('/api/v1/admin/auth/login', ['login' => 'direct', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.enrollment_required', true);
    }

    public function test_inviting_and_resending_require_the_staff_create_permission(): void
    {
        $administrator = $this->administrator();
        $this->signIn($administrator);
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');

        $reviewer = $this->member();
        $reviewer->assignRole('reviewer');
        $this->signIn($reviewer);
        $this->invite(['username' => 'second', 'email' => 'second@example.test'])->assertForbidden();
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertForbidden();

        $viewer = $this->member();
        $viewer->givePermissionTo('staff.view');
        $this->signIn($viewer);
        $this->getJson("/api/v1/admin/staff/{$staffId}")->assertOk()->assertJsonPath('data.staff.invitation.status', 'pending');
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertForbidden();

        $creator = $this->member();
        $creator->givePermissionTo('staff.create');
        $this->signIn($creator);
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertOk();
        $this->invite(['username' => 'third', 'email' => 'third@example.test'])->assertCreated();

        $this->withoutToken()->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertUnauthorized();
        $this->assertDatabaseMissing('staff_users', ['username' => 'second']);
        Mail::assertSentCount(3);
    }

    public function test_a_delegated_creator_cannot_resend_for_a_member_holding_more_permissions(): void
    {
        $this->signIn($this->administrator());
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        StaffUser::query()->findOrFail($staffId)->assignRole('admin');

        $creator = $this->member();
        $creator->givePermissionTo('staff.create');
        $this->signIn($creator);

        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertForbidden();
        Mail::assertSentCount(1);
    }

    public function test_suspension_revokes_the_link_and_reactivation_returns_the_member_to_invited(): void
    {
        $this->signIn($this->administrator());
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        $token = $this->sentToken('invitee@example.test');

        $this->postJson("/api/v1/admin/staff/{$staffId}/reactivate", ['reason' => 'Nothing to reactivate'])->assertOk()
            ->assertJsonPath('data.staff.status', 'invited')->assertJsonPath('data.staff.invitation.status', 'pending');
        $this->postJson("/api/v1/admin/staff/{$staffId}/suspend", ['reason' => 'Hiring cancelled'])->assertOk()
            ->assertJsonPath('data.staff.status', 'suspended')->assertJsonPath('data.staff.invitation.status', 'revoked');
        $this->assertDatabaseHas('audit_logs', ['event_type' => 'staff.invitation_revoked', 'target_id' => $staffId]);
        $this->accept($token)->assertUnprocessable()->assertJsonPath('error.code', 'STAFF_INVITATION_INVALID');

        $this->signIn($this->administrator());
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertConflict();
        $this->postJson("/api/v1/admin/staff/{$staffId}/reactivate", ['reason' => 'Hiring resumed'])->assertOk()
            ->assertJsonPath('data.staff.status', 'invited');
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertOk();
        $this->accept($this->sentToken('invitee@example.test'))->assertOk();
        $this->assertSame('active', StaffUser::query()->findOrFail($staffId)->status);
    }

    public function test_changing_the_email_of_an_invited_member_revokes_the_link(): void
    {
        $this->signIn($this->administrator());
        $staffId = $this->invite()->assertCreated()->json('data.staff.id');
        $token = $this->sentToken('invitee@example.test');

        $this->patchJson("/api/v1/admin/staff/{$staffId}", ['email' => null])
            ->assertUnprocessable()->assertJsonValidationErrorFor('email', 'error.details');
        $this->patchJson("/api/v1/admin/staff/{$staffId}", ['email' => 'corrected@example.test'])->assertOk()
            ->assertJsonPath('data.staff.invitation.status', 'revoked');
        $this->accept($token)->assertUnprocessable()->assertJsonPath('error.code', 'STAFF_INVITATION_INVALID');

        $this->signIn($this->administrator());
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertOk();
        $this->accept($this->sentToken('corrected@example.test'))->assertOk();
    }

    public function test_a_mail_transport_failure_keeps_the_account_and_leaves_the_invitation_unsent(): void
    {
        $this->signIn($this->administrator());
        $mailFake = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new TransportException('Mail server unavailable'));

        $staffId = $this->invite()->assertCreated()
            ->assertJsonPath('data.staff.status', 'invited')
            ->assertJsonPath('data.staff.invitation.status', 'pending')
            ->assertJsonPath('data.staff.invitation.sent_at', null)
            ->json('data.staff.id');

        Mail::swap($mailFake);
        $this->postJson("/api/v1/admin/staff/{$staffId}/invitation/resend")->assertOk()
            ->assertJsonPath('data.staff.invitation.sent_at', fn (mixed $sentAt): bool => is_string($sentAt));
        $this->accept($this->sentToken('invitee@example.test'))->assertOk();
    }

    public function test_acceptance_is_rate_limited_with_the_other_staff_auth_endpoints(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->accept(bin2hex(random_bytes(32)))->assertUnprocessable();
        }

        $this->accept(bin2hex(random_bytes(32)))->assertTooManyRequests()->assertJsonPath('error.code', 'RATE_LIMITED');
        $this->postJson('/api/v1/admin/auth/login', ['login' => 'anyone', 'password' => self::PASSWORD])->assertTooManyRequests();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<Response>
     */
    private function invite(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/admin/staff', [
            'username' => 'invitee', 'full_name' => 'Invited Member', 'email' => 'invitee@example.test', ...$overrides,
        ]);
    }

    /** @return TestResponse<Response> */
    private function accept(string $token, string $password = self::PASSWORD): TestResponse
    {
        return $this->withoutToken()->postJson('/api/v1/admin/auth/invitations/accept', [
            'token' => $token, 'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    /** The token in the latest invitation emailed to the address. */
    private function sentToken(string $email): string
    {
        $mail = Mail::sent(StaffInvitationMail::class, fn (StaffInvitationMail $mail): bool => $mail->hasTo($email))->last();
        $this->assertInstanceOf(StaffInvitationMail::class, $mail);
        parse_str((string) parse_url($mail->acceptUrl, PHP_URL_QUERY), $query);
        $this->assertIsString($query['token'] ?? null);

        return $query['token'];
    }

    private function code(string $secret): string
    {
        return TOTP::createFromSecret($secret, new InternalClock)->at(now()->timestamp);
    }

    private function member(): StaffUser
    {
        return StaffUser::factory()->create(['mfa_confirmed_at' => now()]);
    }

    private function administrator(): StaffUser
    {
        $staff = $this->member();
        $staff->assignRole('admin');

        return $staff;
    }

    private function signIn(StaffUser $staff): void
    {
        $this->actingAsStaff($staff);
    }
}
