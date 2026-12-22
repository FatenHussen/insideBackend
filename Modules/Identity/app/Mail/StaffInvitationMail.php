<?php

namespace Modules\Identity\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * UC-48 invitation for a new staff member to set the dashboard password, in
 * Arabic and English. It is sent synchronously and never queued, so the plain
 * token is never written to the jobs table.
 */
class StaffInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $fullName,
        public readonly string $username,
        public readonly string $acceptUrl,
        public readonly CarbonImmutable $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'دعوة للانضمام إلى لوحة تحكم INSIDE | Invitation to the INSIDE dashboard');
    }

    public function content(): Content
    {
        return new Content(
            view: 'identity::mail.staff-invitation',
            text: 'identity::mail.staff-invitation-text',
            with: ['expiresAtUtc' => $this->expiresAt->utc()->format('Y-m-d H:i').' UTC'],
        );
    }
}
