@extends('emails.layouts.order_transactional')

@section('content')
    <h2>Order received — {{ $order->reference }}</h2>
    <p>Hello {{ $customerName ?? $order->customer_name }},</p>
    <p>Thank you for your order. Your total is <strong>₦{{ number_format($order->total_amount_kobo / 100, 2) }}</strong>.</p>
    <p>Please complete your bank transfer using the details on your order page, using <strong>{{ $order->reference }}</strong> as your reference, then submit your transfer evidence. We will verify payment before fulfilment.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-cyan" href="{{ $trackingUrl ?? url('/orders/' . $order->reference) }}" style="display: inline-block; background-color: #00C8F8; color: #04263A; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">Track Your Order</a>
    </div>

    <div class="muted-box" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 16px; margin: 20px 0; font-size: 13px; color: #64748B; line-height: 1.5;">
        <strong>Stock Reservation Notice:</strong> Stock is reserved for 24 hours{{ $order->expires_at ? ' (until ' . $order->expires_at->format('d M Y, h:i A') . ')' : '' }}. If payment is not verified within that window, the order may expire and stock will be released.
    </div>
@endsection
