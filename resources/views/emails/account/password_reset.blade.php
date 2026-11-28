@extends('emails.layouts.transactional')

@section('content')
    <h2>Reset your password</h2>
    <p>Hello,</p>
    <p>Tap the button below to reset your ASATECHUB password. This link expires in <strong>{{ $expiresMinutes }} minutes</strong> and can only be used once.</p>

    <div style="margin: 28px 0; text-align: center;">
        <a class="btn-navy" href="{{ $resetUrl }}" style="display: inline-block; background-color: #050B50; color: #FFFFFF; font-size: 15px; font-weight: 800; text-decoration: none; padding: 12px 28px; border-radius: 8px; min-height: 44px; box-sizing: border-box; text-align: center;">Reset Password</a>
    </div>

    <div class="muted-box" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 16px; margin: 20px 0; font-size: 13px; color: #64748B; line-height: 1.5;">
        If you did not request this password reset, you can safely ignore this email. Your password will not change. Staff will never ask you for your password.
    </div>
@endsection
