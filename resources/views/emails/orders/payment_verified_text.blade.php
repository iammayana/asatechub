ASATECHUB — Payment verified — receipt ready ({{ $order->reference }})

Hello {{ $customerName ?? $order->customer_name }},

Your payment for order {{ $order->reference }} (₦{{ number_format($order->total_amount_kobo / 100, 2) }}) has been verified by our team. Your order is now being processed.

View Receipt: {{ $receiptUrl ?? url('/orders/' . $order->reference . '/receipt') }}
Track Order: {{ $trackingUrl ?? url('/orders/' . $order->reference) }}

---
ASATECHUB — Technology • Reliability • Customer Satisfaction
Kaduna State, Nigeria
