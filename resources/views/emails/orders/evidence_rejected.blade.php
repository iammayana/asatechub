@extends('emails.layouts.order_transactional')

@section('content')
    <h2>Payment could not be verified</h2>
    <p>Hello {{ $customerName ?? $order->customer_name }},</p>
    <p>We could not match a payment for order <strong>{{ $order->reference }}</strong> for the reason: <strong>{{ $reasonLabel }}</strong>.</p>
    <p>Please check your transfer and resubmit your evidence from your order page, or contact us quoting <strong>{{ $order->reference }}</strong>.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-cyan" href="{{ $trackingUrl ?? url('/orders/' . $order->reference) }}" style="display: inline-block; background-color: #00C8F8; color: #04263A; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">Resubmit Evidence</a>
    </div>

    @if($order->expires_at && now()->lt($order->expires_at))
        <div class="muted-box" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 16px; margin: 20px 0; font-size: 13px; color: #64748B; line-height: 1.5;">
            <strong>Window Notice:</strong> Your remaining payment reservation window is active until {{ $order->expires_at->format('d M Y, h:i A') }}.
        </div>
    @endif
@endsection
