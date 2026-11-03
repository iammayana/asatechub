ASATECHUB — Payment could not be verified ({{ $order->reference }})

Hello {{ $customerName ?? $order->customer_name }},

We could not match a payment for order {{ $order->reference }} for the reason: {{ $reasonLabel }}.

Please check your transfer and resubmit your evidence from your order page, or contact us quoting {{ $order->reference }}.

Resubmit Evidence: {{ $trackingUrl ?? url('/orders/' . $order->reference) }}

---
ASATECHUB — Technology • Reliability • Customer Satisfaction
Kaduna State, Nigeria
