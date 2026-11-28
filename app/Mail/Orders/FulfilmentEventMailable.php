<?php

declare(strict_types=1);

namespace App\Mail\Orders;

use App\Models\Order;
use App\Models\OrderNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class FulfilmentEventMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $eventType,
        public array $eventMetadata = []
    ) {}

    public function envelope(): Envelope
    {
        $ref = $this->order->reference;
        $subject = match ($this->eventType) {
            OrderNotification::TYPE_ORDER_SHIPPED => "Order dispatched — {$ref}",
            OrderNotification::TYPE_ORDER_DELAYED => "Delivery update: Order delayed — {$ref}",
            OrderNotification::TYPE_ORDER_DELIVERED => "Order delivered — {$ref}",
            OrderNotification::TYPE_DELIVERY_FAILED_ATTEMPT => "Delivery attempt update — {$ref}",
            OrderNotification::TYPE_DELIVERY_PROBLEM_REPORTED => ($this->eventMetadata['recipient_scope'] ?? '') === 'staff'
                ? "Action needed: Delivery problem reported ({$this->eventMetadata['problem_reference']})"
                : "Delivery problem received — {$ref}",
            OrderNotification::TYPE_DELIVERY_PROBLEM_TRIAGED => "Delivery problem update — {$this->eventMetadata['problem_reference']} ({$ref})",
            default => "Order fulfilment update — {$ref}",
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $isStaff = ($this->eventMetadata['recipient_scope'] ?? '') === 'staff';
        $actionUrl = $isStaff
            ? url('/admin/fulfilment/' . $this->order->reference)
            : ($this->order->user_id !== null
                ? url('/orders/' . $this->order->reference)
                : URL::signedRoute('orders.show', ['reference' => $this->order->reference], now()->addDays(30)));

        $safeCustomerName = trim(str_replace(["\r", "\n"], '', $this->order->customer_name));

        return new Content(
            view: 'emails.orders.fulfilment_event',
            text: 'emails.orders.fulfilment_event_text',
            with: [
                'order' => $this->order,
                'customerName' => $safeCustomerName,
                'eventType' => $this->eventType,
                'meta' => $this->eventMetadata,
                'isStaff' => $isStaff,
                'actionUrl' => $actionUrl,
            ],
        );
    }
}
