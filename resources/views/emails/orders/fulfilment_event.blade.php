@extends('emails.layouts.order_transactional')

@section('content')
    @if($eventType === \App\Models\OrderNotification::TYPE_ORDER_DELAYED)
        <h2>Delivery Update — Delayed ({{ $order->reference }})</h2>
        <p>Hello {{ $customerName }},</p>
        <p>Your order <strong>{{ $order->reference }}</strong> has been marked <strong>Delayed</strong>.</p>
        <div class="muted-box" style="background-color:#FFFBEB;border:1px solid #FDE68A;border-radius:8px;padding:16px;margin:16px 0;font-size:14px;">
            <div><strong>Reason:</strong> {{ $meta['delay_reason'] ?? 'Operational delay' }}</div>
            @if(!empty($meta['delay_new_eta']))
                <div style="margin-top:6px;"><strong>Revised Estimated Date:</strong> {{ $meta['delay_new_eta'] }}</div>
            @endif
            @if(!empty($meta['delay_customer_message']))
                <div style="margin-top:8px;">{{ $meta['delay_customer_message'] }}</div>
            @endif
        </div>
    @elseif($eventType === \App\Models\OrderNotification::TYPE_ORDER_SHIPPED)
        <h2>Order Dispatched — {{ $order->reference }}</h2>
        <p>Hello {{ $customerName }},</p>
        <p>{{ !empty($meta['is_redelivery']) ? 'Your redelivery parcel has been dispatched.' : 'Your order has been handed over to our courier for delivery.' }}</p>
        <div class="muted-box" style="background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:16px;margin:16px 0;font-size:14px;">
            <div><strong>Delivery Partner:</strong> {{ $meta['courier_name'] ?? 'ASATECHUB Dispatch' }}</div>
            @if(!empty($meta['courier_tracking_reference']))
                <div><strong>Tracking Reference:</strong> {{ $meta['courier_tracking_reference'] }}</div>
            @endif
            @if(!empty($meta['promised_eta']))
                <div><strong>Estimated Delivery:</strong> {{ $meta['promised_eta'] }}</div>
            @endif
        </div>
    @elseif($eventType === \App\Models\OrderNotification::TYPE_ORDER_DELIVERED)
        <h2>Order Delivered — {{ $order->reference }}</h2>
        <p>Hello {{ $customerName }},</p>
        <p>Your order <strong>{{ $order->reference }}</strong> has been marked delivered{{ !empty($meta['delivered_at']) ? ' on ' . $meta['delivered_at'] : '' }}.</p>
        @if(!empty($meta['received_by_name']))
            <p><strong>Received by:</strong> {{ $meta['received_by_name'] }}</p>
        @endif
        <p>You can confirm receipt or report a delivery problem directly on your order tracking page.</p>
    @elseif($eventType === \App\Models\OrderNotification::TYPE_DELIVERY_FAILED_ATTEMPT)
        <h2>Delivery Attempt Update — {{ $order->reference }}</h2>
        <p>Hello {{ $customerName }},</p>
        <p>A delivery attempt for order <strong>{{ $order->reference }}</strong> was unsuccessful ({{ $meta['failure_reason'] ?? 'Attempt failed' }}).</p>
        <p><strong>Next Estimated Attempt:</strong> {{ $meta['next_attempt_eta'] ?? 'To be confirmed' }}</p>
        @if(!empty($meta['customer_message']))
            <p>{{ $meta['customer_message'] }}</p>
        @endif
    @elseif($eventType === \App\Models\OrderNotification::TYPE_DELIVERY_PROBLEM_REPORTED)
        @if($isStaff)
            <h2>Delivery Problem Reported — {{ $meta['problem_reference'] ?? '' }}</h2>
            <p>A delivery/collection problem was logged for order <strong>{{ $order->reference }}</strong>.</p>
            <p><strong>Issue:</strong> {{ $meta['problem_type'] ?? 'Delivery issue' }}</p>
            <p>Please review the evidence and record a triage decision in the Fulfilment Workspace.</p>
        @else
            <h2>Delivery Problem Received — {{ $meta['problem_reference'] ?? $order->reference }}</h2>
            <p>Hello {{ $customerName }},</p>
            <p>We have received your delivery problem report (<strong>{{ $meta['problem_reference'] ?? '' }}</strong>) for order <strong>{{ $order->reference }}</strong> ({{ $meta['problem_type'] ?? '' }}).</p>
            <p>Our team will review it and update your tracking page with the next step.</p>
        @endif
    @else
        <h2>Delivery Problem Update — {{ $meta['problem_reference'] ?? $order->reference }}</h2>
        <p>Hello {{ $customerName }},</p>
        <p>There is an update on your delivery problem report <strong>{{ $meta['problem_reference'] ?? '' }}</strong> for order <strong>{{ $order->reference }}</strong>.</p>
        @if(!empty($meta['triage_decision']))
            <p><strong>Triage Decision:</strong> {{ ucfirst(str_replace('_', ' ', $meta['triage_decision'])) }}</p>
        @endif
        @if(!empty($meta['customer_resolution_note']))
            <div class="muted-box" style="background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:16px;margin:16px 0;font-size:14px;">
                {{ $meta['customer_resolution_note'] }}
            </div>
        @endif
    @endif

    <div style="margin:28px 0;text-align:center;">
        <a class="btn-navy" href="{{ $actionUrl }}" style="display:inline-block;background-color:#050B50;color:#FFFFFF;font-size:15px;font-weight:800;text-decoration:none;padding:12px 28px;border-radius:8px;min-height:44px;box-sizing:border-box;text-align:center;">
            {{ $isStaff ? 'Open Fulfilment Workspace' : 'View Order Tracking' }}
        </a>
    </div>
@endsection
