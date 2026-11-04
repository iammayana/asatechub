<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\StaffInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StaffInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $acceptUrl;

    public function __construct(
        public StaffInvitation $invitation,
        public string $rawToken
    ) {
        $this->acceptUrl = url('/admin/invitations/accept?token=' . urlencode($this->rawToken));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Invitation to Join ASATECHUB Staff — Account Setup',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.staff-invitation',
            with: [
                'name' => $this->invitation->name,
                'roleName' => $this->invitation->role?->display_name ?? ucfirst($this->invitation->role?->name ?? 'Staff'),
                'acceptUrl' => $this->acceptUrl,
                'expiresAt' => $this->invitation->expires_at->format('j M Y, H:i T'),
            ],
        );
    }
}
