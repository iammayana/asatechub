<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject ?? 'ASATECHUB Order Notification' }}</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #F8FAFC;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #0F172A;
            -webkit-font-smoothing: antialiased;
        }
        table {
            border-collapse: collapse;
        }
        .email-container {
            max-width: 600px;
            margin: 0 auto;
            width: 100%;
        }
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
        .brand-accent {
            color: #00C8F8;
        }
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
        p {
            font-size: 15px;
            line-height: 1.6;
            color: #0F172A;
            margin: 0 0 16px 0;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        .badge-warning {
            background-color: #FEF3C7;
            color: #92400E;
        }
        .badge-success {
            background-color: #DCFCE7;
            color: #166534;
        }
        .badge-danger {
            background-color: #FEE2E2;
            color: #991B1B;
        }
        .btn-cyan {
            display: inline-block;
            background-color: #00C8F8;
            color: #04263A;
            font-size: 15px;
            font-weight: 800;
            text-decoration: none;
            padding: 12px 28px;
            border-radius: 8px;
            min-height: 44px;
            box-sizing: border-box;
            text-align: center;
        }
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
        .footer p {
            margin: 4px 0;
            font-size: 12px;
            color: #64748B;
        }
    </style>
</head>
<body style="margin: 0; padding: 24px 0; background-color: #F8FAFC;">
    <center>
        <table class="email-container" cellpadding="0" cellspacing="0" border="0" style="width: 100%; max-width: 600px; margin: 0 auto; text-align: left;">
            <!-- Header -->
            <tr>
                <td class="header" style="background-color: #050B50; padding: 24px 32px; border-top-left-radius: 12px; border-top-right-radius: 12px;">
                    <table width="100%" cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td>
                                <span class="brand-title" style="color: #FFFFFF; font-size: 22px; font-weight: 900; letter-spacing: -0.5px;">ASATECH<span class="brand-accent" style="color: #00C8F8;">UB</span></span>
                            </td>
                            <td align="right" style="color: #94A3B8; font-size: 12px; font-weight: 600;">
                                Reference: <strong style="color: #FFFFFF;">{{ $order->reference }}</strong>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <!-- Body Content -->
            <tr>
                <td class="card-body" style="background-color: #FFFFFF; border-left: 1px solid #E2E8F0; border-right: 1px solid #E2E8F0; border-bottom: 1px solid #E2E8F0; border-bottom-left-radius: 12px; border-bottom-right-radius: 12px; padding: 32px;">
                    @yield('content')
                </td>
            </tr>

            <!-- Footer -->
            <tr>
                <td class="footer" style="padding: 24px 16px; text-align: center; font-size: 12px; color: #64748B; line-height: 1.5;">
                    <p style="font-weight: 700; color: #0F172A; margin: 0 0 4px 0;">ASATECHUB</p>
                    <p style="margin: 0 0 4px 0;">Technology • Reliability • Customer Satisfaction</p>
                    <p style="margin: 0 0 8px 0;">Your Partner for Computer Products and ICT Solutions — Kaduna State, Nigeria</p>
                    <p style="color: #94A3B8; font-size: 11px; margin: 0;">This is an automated transactional message regarding order {{ $order->reference }}. Never disclose your account passwords or personal PINs.</p>
                </td>
            </tr>
        </table>
    </center>
</body>
</html>
