ASATECHUB — Order cancelled ({{ $order->reference }})

Hello {{ $customerName ?? $order->customer_name }},

Your order {{ $order->reference }} has been cancelled and its reserved stock has been released.
@if($order->cancellation_reason)
Reason: {{ $order->cancellation_reason }}
@endif

If you wish to order again, please browse our catalog or contact support.

View Order: {{ $trackingUrl ?? url('/orders/' . $order->reference) }}

---
ASATECHUB — Technology • Reliability • Customer Satisfaction
Kaduna State, Nigeria
