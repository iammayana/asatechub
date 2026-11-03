ASATECHUB — Order received ({{ $order->reference }})

Hello {{ $customerName ?? $order->customer_name }},

Thank you for your order. Your total is ₦{{ number_format($order->total_amount_kobo / 100, 2) }}.

Please complete your bank transfer using the details on your order page, using {{ $order->reference }} as your reference, then submit your transfer evidence. We will verify payment before fulfilment.

Track Your Order: {{ $trackingUrl ?? url('/orders/' . $order->reference) }}

Stock Reservation Notice: Stock is reserved for 24 hours{{ $order->expires_at ? ' (until ' . $order->expires_at->format('d M Y, h:i A') . ')' : '' }}. If payment is not verified within that window, the order may expire and stock will be released.

---
ASATECHUB — Technology • Reliability • Customer Satisfaction
Kaduna State, Nigeria
