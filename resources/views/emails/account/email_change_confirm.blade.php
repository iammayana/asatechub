@extends('emails.layouts.transactional')

@section('content')
    <h2>Confirm your new email address</h2>
    <p>Hello {{ $customerName }},</p>
    <p>You asked to change the email address on your ASATECHUB account to <strong>{{ $newEmail }}</strong>. Please confirm your new address by tapping the button below.</p>
    <p>Your old email stays active until you open the confirmation page and confirm this change.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-navy" href="{{ $confirmUrl }}" style="display: inline-block; background-color: #050B50; color: #FFFFFF; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">Confirm New Email Address</a>
    </div>

    <div class="muted-box" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 16px; margin: 20px 0; font-size: 13px; color: #64748B; line-height: 1.5;">
        This link expires in {{ $expiresMinutes }} minutes and can only be used once. If you did not request this change, do not tap the button and contact ASATECHUB support.
    </div>
@endsection
