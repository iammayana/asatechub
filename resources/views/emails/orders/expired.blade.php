@extends('emails.layouts.order_transactional')

@section('content')
    <h2>Order expired — please do not pay the old reference</h2>
    <p>Hello {{ $customerName ?? $order->customer_name }},</p>
    <p>Your order <strong>{{ $order->reference }}</strong> has expired because payment was not verified within the 24-hour window, and its reserved stock has been released.</p>
    <p style="color: #B91C1C; font-weight: 700;">Please do not pay against {{ $order->reference }}.</p>
    <p>To buy these items, please place a new order on the ASATECHUB website or contact us quoting the old reference.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-cyan" href="{{ $trackingUrl ?? url('/orders/' . $order->reference) }}" style="display: inline-block; background-color: #00C8F8; color: #04263A; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">View Order Details</a>
    </div>

    <div class="muted-box" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 16px; margin: 20px 0; font-size: 13px; color: #64748B; line-height: 1.5;">
        <strong>Safety Rule:</strong> Any bank transfer made after expiration will require manual reconciliation and cannot automatically claim the previously reserved stock.
    </div>
@endsection
