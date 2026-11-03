ASATECHUB — Cancellation request received ({{ $order->reference }})

Hello {{ $customerName ?? $order->customer_name }},

We have received your cancellation request for order {{ $order->reference }}.

Because payment evidence was previously submitted and is pending verification, our staff will review your case to ensure no funds were received before processing cancellation.
@if($order->cancellation_request_reason)
Your stated reason: {{ $order->cancellation_request_reason }}
@endif

Track Your Order: {{ $trackingUrl ?? url('/orders/' . $order->reference) }}

---
ASATECHUB — Technology • Reliability • Customer Satisfaction
Kaduna State, Nigeria
