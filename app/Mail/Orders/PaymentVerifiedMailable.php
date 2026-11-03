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

class PaymentVerifiedMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Payment verified — receipt ready ({$this->order->reference})",
        );
    }

    public function content(): Content
    {
        $receiptUrl = $this->order->user_id !== null
            ? url('/orders/' . $this->order->reference . '/receipt')
            : URL::signedRoute('orders.receipt', ['reference' => $this->order->reference], now()->addDays(30));

        $trackingUrl = $this->order->user_id !== null
            ? url('/orders/' . $this->order->reference)
            : URL::signedRoute('orders.show', ['reference' => $this->order->reference], now()->addDays(30));

        $safeCustomerName = trim(str_replace(["\r", "\n"], '', $this->order->customer_name));

        return new Content(
            view: 'emails.orders.payment_verified',
            text: 'emails.orders.payment_verified_text',
            with: [
                'order' => $this->order,
                'customerName' => $safeCustomerName,
                'receiptUrl' => $receiptUrl,
                'trackingUrl' => $trackingUrl,
            ],
        );
    }
}
