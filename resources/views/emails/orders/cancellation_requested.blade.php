@extends('emails.layouts.order_transactional')

@section('content')
    <h2>Cancellation request received — {{ $order->reference }}</h2>
    <p>Hello {{ $customerName ?? $order->customer_name }},</p>
    <p>We have received your cancellation request for order <strong>{{ $order->reference }}</strong>.</p>
    <p>Because payment evidence was previously submitted and is pending verification, our staff will review your case to ensure no funds were received before processing cancellation.</p>
    @if($order->cancellation_request_reason)
        <p><strong>Your stated reason:</strong> {{ $order->cancellation_request_reason }}</p>
    @endif
    <p>We will update you as soon as our team has reviewed your request.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-cyan" href="{{ $trackingUrl ?? url('/orders/' . $order->reference) }}" style="display: inline-block; background-color: #00C8F8; color: #04263A; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">Track Your Order</a>
    </div>
@endsection
