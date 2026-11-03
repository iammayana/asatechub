@extends('emails.layouts.order_transactional')

@section('content')
    <h2>Payment evidence submitted — {{ $order->reference }} (staff)</h2>
    <p>Hello Staff,</p>
    <p>Payment evidence has been submitted for order <strong>{{ $order->reference }}</strong> (₦{{ number_format($order->total_amount_kobo / 100, 2) }}, transfer ref <strong>{{ $evidence->transfer_reference ?? 'N/A' }}</strong>).</p>
    <p>The order is in <strong>Verification Pending</strong> status — it has <strong>not</strong> been marked Paid.</p>
    <p>Please independently verify against the official receiving bank records before marking Paid.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-navy" href="{{ url('/admin/payments') }}" style="display: inline-block; background-color: #050B50; color: #FFFFFF; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">Open Payment Verification</a>
    </div>

    <div class="muted-box" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 16px; margin: 20px 0; font-size: 13px; color: #64748B; line-height: 1.5;">
        <strong>Staff Verification Gate:</strong> Never verify a payment based solely on a customer-supplied transfer receipt or screenshot. Independent confirmation on bank records is required per constitution.
    </div>
@endsection
