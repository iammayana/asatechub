ASATECHUB — Fulfilment Update ({{ $order->reference }})

@if(!$isStaff)
Hello {{ $customerName }},
@endif

@if($eventType === \App\Models\OrderNotification::TYPE_ORDER_DELAYED)
Your order {{ $order->reference }} is marked Delayed.
Reason: {{ $meta['delay_reason'] ?? 'Operational delay' }}
@if(!empty($meta['delay_new_eta']))Revised Estimated Date: {{ $meta['delay_new_eta'] }}@endif
{{ $meta['delay_customer_message'] ?? '' }}
@elseif($eventType === \App\Models\OrderNotification::TYPE_ORDER_SHIPPED)
Your order {{ $order->reference }} has been dispatched via {{ $meta['courier_name'] ?? 'ASATECHUB Dispatch' }}.
@if(!empty($meta['courier_tracking_reference']))Tracking Ref: {{ $meta['courier_tracking_reference'] }}@endif
@if(!empty($meta['promised_eta']))Estimated Delivery: {{ $meta['promised_eta'] }}@endif
@elseif($eventType === \App\Models\OrderNotification::TYPE_ORDER_DELIVERED)
Your order {{ $order->reference }} has been delivered{{ !empty($meta['delivered_at']) ? ' on ' . $meta['delivered_at'] : '' }}.
@elseif($eventType === \App\Models\OrderNotification::TYPE_DELIVERY_FAILED_ATTEMPT)
A delivery attempt for order {{ $order->reference }} was unsuccessful ({{ $meta['failure_reason'] ?? '' }}).
Next Attempt ETA: {{ $meta['next_attempt_eta'] ?? '' }}
{{ $meta['customer_message'] ?? '' }}
@elseif($eventType === \App\Models\OrderNotification::TYPE_DELIVERY_PROBLEM_REPORTED)
Delivery problem {{ $meta['problem_reference'] ?? '' }} reported for order {{ $order->reference }} ({{ $meta['problem_type'] ?? '' }}).
@else
Delivery problem {{ $meta['problem_reference'] ?? '' }} updated ({{ $meta['triage_decision'] ?? $meta['status'] ?? '' }}):
{{ $meta['customer_resolution_note'] ?? '' }}
@endif

{{ $isStaff ? 'Open Workspace' : 'View Order Tracking' }}: {{ $actionUrl }}

---
ASATECHUB — Technology • Reliability • Customer Satisfaction
Kaduna State, Nigeria
