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

class CancellationRequestedMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Cancellation request received — {$this->order->reference}",
        );
    }

    public function content(): Content
    {
        $trackingUrl = $this->order->user_id !== null
            ? url('/orders/' . $this->order->reference)
            : URL::signedRoute('orders.show', ['reference' => $this->order->reference], now()->addDays(30));

        $safeCustomerName = trim(str_replace(["\r", "\n"], '', $this->order->customer_name));

        return new Content(
            view: 'emails.orders.cancellation_requested',
            text: 'emails.orders.cancellation_requested_text',
            with: [
                'order' => $this->order,
                'customerName' => $safeCustomerName,
                'trackingUrl' => $trackingUrl,
            ],
        );
    }
}
