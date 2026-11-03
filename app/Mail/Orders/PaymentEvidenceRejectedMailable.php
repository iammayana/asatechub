<?php

declare(strict_types=1);

namespace App\Mail\Orders;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class PaymentEvidenceRejectedMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $reason
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Payment could not be verified — {$this->order->reference}",
        );
    }

    public function content(): Content
    {
        $reasonLabels = [
            'amount_mismatch' => 'Amount does not match payable total',
            'transfer_not_found' => 'Transfer not found in bank statement',
            'receipt_unclear' => 'Receipt screenshot or document unclear/unreadable',
            'wrong_reference' => 'Incorrect payment reference used in narration',
        ];

        $trackingUrl = $this->order->user_id !== null
            ? url('/orders/' . $this->order->reference)
            : URL::signedRoute('orders.show', ['reference' => $this->order->reference], now()->addDays(30));

        $safeCustomerName = trim(str_replace(["\r", "\n"], '', $this->order->customer_name));

        return new Content(
            view: 'emails.orders.evidence_rejected',
            text: 'emails.orders.evidence_rejected_text',
            with: [
                'order' => $this->order,
                'customerName' => $safeCustomerName,
                'reason' => $this->reason,
                'reasonLabel' => $reasonLabels[$this->reason] ?? 'Payment could not be confirmed',
                'trackingUrl' => $trackingUrl,
            ],
        );
    }
}
