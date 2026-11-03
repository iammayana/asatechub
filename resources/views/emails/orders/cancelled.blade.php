@extends('emails.layouts.order_transactional')

@section('content')
    <h2>Order cancelled — {{ $order->reference }}</h2>
    <p>Hello {{ $customerName ?? $order->customer_name }},</p>
    <p>Your order <strong>{{ $order->reference }}</strong> has been cancelled and its reserved stock has been released.</p>
    @if($order->cancellation_reason)
        <p><strong>Reason:</strong> {{ $order->cancellation_reason }}</p>
    @endif
    <p>If this cancellation was in error or you wish to order again, please browse our catalog or contact support.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-cyan" href="{{ $trackingUrl ?? url('/orders/' . $order->reference) }}" style="display: inline-block; background-color: #00C8F8; color: #04263A; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">View Order</a>
    </div>
@endsection
