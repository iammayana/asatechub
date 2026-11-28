<?php

declare(strict_types=1);

namespace App\Mail\Account;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerEmailChangeConfirmMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $customerName,
        public string $newEmail,
        public string $confirmUrl,
        public int $expiresMinutes = 60
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Confirm your new ASATECHUB email address',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.account.email_change_confirm',
            text: 'emails.account.email_change_confirm_text',
            with: [
                'subject' => 'Confirm your new ASATECHUB email address',
                'customerName' => $this->customerName,
                'newEmail' => $this->newEmail,
                'confirmUrl' => $this->confirmUrl,
                'expiresMinutes' => $this->expiresMinutes,
            ],
        );
    }
}
