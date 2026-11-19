<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ASATECHUB Staff Invitation</title>
</head>
<body style="margin: 0; padding: 0; background-color: #F8FAFC; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #0F172A;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #F8FAFC; padding: 32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; background-color: #FFFFFF; border-radius: 12px; border: 1px solid #E2E8F0; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);">
                    <!-- Brand Header -->
                    <tr>
                        <td style="background-color: #FFFFFF; padding: 0; text-align: center; border-bottom: 1px solid #E2E8F0;">
                            <img src="{{ url('/images/brand/asatechub-email-header-600.png') }}" alt="ASATECHUB — Technology • Reliability • Customer Satisfaction" width="600" height="140" style="display: block; width: 100%; max-width: 600px; height: auto; border: 0; outline: none; margin: 0 auto;" />
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #050B50; padding: 12px 32px; text-align: left;">
                            <span style="color: #FFFFFF; font-size: 13px; font-weight: 700; letter-spacing: 0.5px;">ASATECH<span style="color: #00C8F8;">UB</span></span>
                            <span style="color: #94A3B8; font-size: 12px; margin-left: 8px;">&bull; Official Staff Invitation</span>
                        </td>
                    </tr>
                    <!-- Main Content -->
                    <tr>
                        <td style="padding: 32px;">
                            <h2 style="margin: 0 0 16px 0; color: #0F172A; font-size: 20px; font-weight: 600;">Welcome to the Team, {{ $name }}</h2>
                            <p style="margin: 0 0 16px 0; color: #475569; font-size: 15px; line-height: 1.6;">
                                You have been invited to join the ASATECHUB platform with the role of <strong>{{ $roleName }}</strong>.
                            </p>
                            <p style="margin: 0 0 24px 0; color: #475569; font-size: 15px; line-height: 1.6;">
                                Please click the button below to accept your invitation and set up your secure staff password. This invitation is single-use and will expire on <strong>{{ $expiresAt }}</strong> (72 hours from issuance).
                            </p>
                            <!-- Action Button -->
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin: 0 0 28px 0;">
                                <tr>
                                    <td align="center" style="border-radius: 8px; background-color: #0737A6;">
                                        <a href="{{ $acceptUrl }}" target="_blank" style="display: inline-block; padding: 14px 28px; font-size: 15px; font-weight: 600; color: #FFFFFF; text-decoration: none; border-radius: 8px; min-height: 44px; line-height: 20px;">Accept Invitation & Set Password</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin: 0 0 8px 0; color: #64748B; font-size: 13px; line-height: 1.5;">
                                If the button above does not work, copy and paste this link into your browser:
                            </p>
                            <p style="margin: 0 0 24px 0; word-break: break-all; color: #0737A6; font-size: 12px;">
                                {{ $acceptUrl }}
                            </p>
                            <div style="border-top: 1px solid #E2E8F0; padding-top: 16px;">
                                <p style="margin: 0; color: #94A3B8; font-size: 12px; line-height: 1.5;">
                                    If you were not expecting this invitation, please disregard this email. Your email address will remain unassociated with ASATECHUB.
                                </p>
                            </div>
                        </td>
                    </tr>
                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #F8FAFC; border-top: 1px solid #E2E8F0; padding: 20px 32px; text-align: center;">
                            <p style="margin: 0; color: #64748B; font-size: 12px;">
                                ASATECHUB — Kaduna State, Nigeria • Confidential Internal Invitation
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
