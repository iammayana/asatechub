<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject ?? 'ASATECHUB Account Notification' }}</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #F8FAFC;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #0F172A;
            -webkit-font-smoothing: antialiased;
        }
        table { border-collapse: collapse; }
        .email-container { max-width: 600px; margin: 0 auto; width: 100%; }
        .header {
            background-color: #050B50;
            padding: 24px 32px;
            border-top-left-radius: 12px;
            border-top-right-radius: 12px;
        }
        .brand-title {
            color: #FFFFFF;
            font-size: 22px;
            font-weight: 900;
            letter-spacing: -0.5px;
            margin: 0;
            text-decoration: none;
        }
        .brand-accent { color: #00C8F8; }
        .card-body {
            background-color: #FFFFFF;
            border-left: 1px solid #E2E8F0;
            border-right: 1px solid #E2E8F0;
            border-bottom: 1px solid #E2E8F0;
            border-bottom-left-radius: 12px;
            border-bottom-right-radius: 12px;
            padding: 32px;
        }
        h2 {
            font-size: 20px;
            font-weight: 800;
            color: #050B50;
            margin-top: 0;
            margin-bottom: 16px;
            letter-spacing: -0.3px;
        }
        p { font-size: 15px; line-height: 1.6; color: #0F172A; margin: 0 0 16px 0; }
        .btn-navy {
            display: inline-block;
            background-color: #050B50;
            color: #FFFFFF;
            font-size: 15px;
            font-weight: 800;
            text-decoration: none;
            padding: 12px 28px;
            border-radius: 8px;
            min-height: 44px;
            box-sizing: border-box;
            text-align: center;
        }
        .muted-box {
            background-color: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 8px;
            padding: 16px;
            margin: 20px 0;
            font-size: 13px;
            color: #64748B;
            line-height: 1.5;
        }
        .footer {
            padding: 24px 16px;
            text-align: center;
            font-size: 12px;
            color: #64748B;
            line-height: 1.5;
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #F8FAFC; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #0F172A;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #F8FAFC; padding: 24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" class="email-container" width="600" cellspacing="0" cellpadding="0" border="0" style="max-width: 600px; width: 100%; margin: 0 auto;">
                    <tr>
                        <td class="header" style="background-color: #050B50; padding: 24px 32px; border-top-left-radius: 12px; border-top-right-radius: 12px;">
                            <div class="brand-title" style="color: #FFFFFF; font-size: 22px; font-weight: 900; letter-spacing: -0.5px; margin: 0;">
                                ASATECH<span class="brand-accent" style="color: #00C8F8;">UB</span>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td class="card-body" style="background-color: #FFFFFF; border-left: 1px solid #E2E8F0; border-right: 1px solid #E2E8F0; border-bottom: 1px solid #E2E8F0; border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; padding: 32px;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td class="footer" style="padding: 24px 16px; text-align: center; font-size: 12px; color: #64748B; line-height: 1.5;">
                            <strong>ASATECHUB</strong> — Technology &bull; Reliability &bull; Customer Satisfaction<br>
                            Your Partner for Computer Products and ICT Solutions &bull; Kaduna State, Nigeria<br>
                            <span style="color: #94A3B8;">Staff will never ask for your password. Full bank account numbers are never sent by email.</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
