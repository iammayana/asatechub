@extends('emails.layouts.order_transactional')

@section('content')
    <h2>Payment verified — receipt ready</h2>
    <p>Hello {{ $customerName ?? $order->customer_name }},</p>
    <p>Your payment for order <strong>{{ $order->reference }} (₦{{ number_format($order->total_amount_kobo / 100, 2) }})</strong> has been verified by our team. Your order is now being processed.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-navy" href="{{ $receiptUrl ?? url('/orders/' . $order->reference . '/receipt') }}" style="display: inline-block; background-color: #050B50; color: #FFFFFF; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">View Receipt</a>
    </div>

    <p style="font-size: 14px; color: #64748B;">You can also check live status updates at any time on your order tracking page:</p>
    <p><a href="{{ $trackingUrl ?? url('/orders/' . $order->reference) }}" style="color: #0737A6; font-weight: 600; text-decoration: underline;">{{ $trackingUrl ?? url('/orders/' . $order->reference) }}</a></p>
@endsection
