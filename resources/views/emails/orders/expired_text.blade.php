ASATECHUB — Order expired — please do not pay the old reference ({{ $order->reference }})

Hello {{ $customerName ?? $order->customer_name }},

Your order {{ $order->reference }} has expired because payment was not verified within the 24-hour window, and its reserved stock has been released.

PLEASE DO NOT PAY AGAINST {{ $order->reference }}.

To buy these items, please place a new order on the ASATECHUB website or contact us quoting the old reference.

View Order: {{ $trackingUrl ?? url('/orders/' . $order->reference) }}

---
ASATECHUB — Technology • Reliability • Customer Satisfaction
Kaduna State, Nigeria
