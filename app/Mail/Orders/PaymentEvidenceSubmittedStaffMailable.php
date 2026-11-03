<?php

declare(strict_types=1);

namespace App\Mail\Orders;

use App\Models\Order;
use App\Models\PaymentEvidence;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentEvidenceSubmittedStaffMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public ?PaymentEvidence $evidence = null
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Payment evidence submitted — {$this->order->reference} (staff)",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.orders.evidence_submitted_staff',
            text: 'emails.orders.evidence_submitted_staff_text',
            with: [
                'order' => $this->order,
                'evidence' => $this->evidence ?? $this->order->latestEvidence,
            ],
        );
    }
}
