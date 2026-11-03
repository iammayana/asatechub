ASATECHUB — Payment evidence submitted (staff) — {{ $order->reference }}

Hello Staff,

Payment evidence has been submitted for order {{ $order->reference }} (₦{{ number_format($order->total_amount_kobo / 100, 2) }}, transfer ref {{ $evidence->transfer_reference ?? 'N/A' }}).

The order is in Verification Pending status — it has NOT been marked Paid.

Please independently verify against the official receiving bank records before marking Paid.

Open Payment Verification: {{ url('/admin/payments') }}

---
ASATECHUB — Technology • Reliability • Customer Satisfaction
Kaduna State, Nigeria
