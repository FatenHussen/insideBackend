<?php

namespace Modules\Identity\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Domain\Exceptions\StaffInvitationException;
use Modules\Identity\Infrastructure\Persistence\Models\StaffInvitation;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Mail\StaffInvitationMail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * UC-48 staff invitations. A staff member created without a password has the
 * status "invited", which sign-in rejects, and an unusable random password.
 * The emailed link carries a random token of which only the SHA-256 is
 * stored; accepting it sets the password and activates the account, after
 * which the normal sign-in forces MFA enrollment.
 */
final class StaffInvitations
{
    public const ACCEPT_PATH = '/accept-invitation';

    public function __construct(private AuditRecorder $audit) {}

    /**
     * Opens a new invitation for an account still waiting to set its password
     * and revokes every earlier open one. Runs inside the caller's
     * transaction. The plain token is returned once and never stored.
     *
     * @return array{invitation: StaffInvitation, token: string}
     */
    public function issue(StaffUser $staff, StaffUser $inviter): array
    {
        if ($staff->status !== 'invited' || $staff->email === null) {
            throw StaffInvitationException::notPending();
        }

        $this->revokeOpen($staff);
        $token = bin2hex(random_bytes(32));
        $invitation = new StaffInvitation;
        $invitation->forceFill([
            'staff_user_id' => $staff->id,
            'token_hash' => $this->hash($token),
            'invited_by' => $inviter->id,
            'expires_at' => now()->addHours(max(1, (int) config('identity.staff_invitation_ttl_hours'))),
        ])->save();

        return ['invitation' => $invitation, 'token' => $token];
    }

    /**
     * Emails the link once the issuing transaction has committed. A transport
     * failure is reported and leaves sent_at empty, so the dashboard shows the
     * invitation as not sent and the administrator can resend it; the account
     * and the invitation stay as they are.
     */
    public function send(StaffUser $staff, StaffInvitation $invitation, string $token): void
    {
        $acceptUrl = rtrim((string) config('inside.dashboard_url'), '/').self::ACCEPT_PATH.'?'.http_build_query(['token' => $token]);

        try {
            Mail::to((string) $staff->email)->send(new StaffInvitationMail($staff->full_name, $staff->username, $acceptUrl, $invitation->expires_at));
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return;
        }

        $invitation->forceFill(['sent_at' => now()])->save();
    }

    /** Revokes every open (pending or expired) invitation of the account and returns how many. */
    public function revokeOpen(StaffUser $staff): int
    {
        return $staff->invitations()->whereNull('accepted_at')->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /** True for an account created by invitation that has never accepted one. */
    public function awaitsAcceptance(StaffUser $staff): bool
    {
        return $staff->invitations()->exists()
            && ! $staff->invitations()->whereNotNull('accepted_at')->exists();
    }

    /**
     * Sets the first password and lets the account sign in. The account row is
     * locked before the invitation row, the same order a resend uses, so a
     * concurrent resend or second acceptance waits and then sees the outcome.
     */
    public function accept(string $token, string $password): StaffUser
    {
        $tokenHash = $this->hash($token);

        return DB::transaction(function () use ($tokenHash, $password): StaffUser {
            $staffId = StaffInvitation::query()->where('token_hash', $tokenHash)->value('staff_user_id');
            $staff = is_string($staffId) ? StaffUser::query()->whereKey($staffId)->lockForUpdate()->first() : null;
            $invitation = StaffInvitation::query()->where('token_hash', $tokenHash)->lockForUpdate()->first();

            if ($staff === null || $invitation === null || $invitation->accepted_at !== null
                || $invitation->revoked_at !== null || $staff->status !== 'invited') {
                throw StaffInvitationException::invalid();
            }
            if ($invitation->expires_at->isPast()) {
                throw StaffInvitationException::expired();
            }

            $staff->forceFill(['password' => $password, 'password_changed_at' => now(), 'status' => 'active'])->save();
            $invitation->forceFill(['accepted_at' => now()])->save();
            $this->audit->record('staff.invitation_accepted', $staff, 'staff_user', $staff->id, ['invitation_id' => $invitation->id]);

            return $staff;
        }, 3);
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
