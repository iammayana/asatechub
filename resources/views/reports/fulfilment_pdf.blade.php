<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ASATECHUB Fulfilment &amp; Delivery Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0F172A; font-size: 12px; line-height: 1.45; margin: 24px; }
        .header { border-bottom: 3px solid #050B50; padding-bottom: 12px; margin-bottom: 18px; }
        .brand { font-size: 20px; font-weight: bold; color: #050B50; }
        .brand span { color: #0737A6; }
        .meta { color: #64748B; font-size: 11px; margin-top: 4px; }
        h2 { color: #050B50; font-size: 14px; margin: 18px 0 8px 0; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #E2E8F0; padding: 6px 8px; text-align: left; }
        th { background-color: #F8FAFC; font-weight: bold; color: #050B50; font-size: 11px; }
        .notice { background-color: #FFFBEB; border: 1px solid #FDE68A; padding: 10px; border-radius: 4px; margin-bottom: 14px; font-size: 11px; }
        .footer { margin-top: 24px; border-top: 1px solid #E2E8F0; padding-top: 8px; font-size: 10px; color: #64748B; }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">ASATECH<span>UB</span> — Fulfilment &amp; Delivery Report</div>
        <div class="meta">
            Date Range: {{ $report['period']['start_date'] }} to {{ $report['period']['end_date'] }} ({{ $report['period']['timezone'] }}) •
            Viewer Role: {{ $viewerRole }} • Generated: {{ $generatedAt }}
        </div>
    </div>

    @if(!$report['has_data'])
        <div class="notice">
            <strong>No data for this period.</strong> Zero paid orders, delay events, or delivery problems were recorded between {{ $report['period']['start_date'] }} and {{ $report['period']['end_date'] }}.
        </div>
    @else
        <h2>1. Summary Metrics</h2>
        <table>
            <tr><th>Paid Orders</th><th>Orders Fulfilled</th><th>Delayed Orders</th><th>Delivery Problems</th><th>Delivered On Time*</th></tr>
            <tr>
                <td>{{ $report['summary']['paid_orders_count'] }}</td>
                <td>{{ $report['summary']['orders_fulfilled_count'] }}</td>
                <td>{{ $report['summary']['delayed_orders_count'] }}</td>
                <td>{{ $report['summary']['delivery_problems_count'] }}</td>
                <td>{{ $report['summary']['on_time_rate_percent'] !== null ? $report['summary']['on_time_rate_percent'] . '%' : 'Not available' }}</td>
            </tr>
        </table>
        <div class="notice">* {{ $report['summary']['on_time_notice'] }}</div>

        <h2>2. Average Turnaround Times</h2>
        <table>
            <tr><th>Metric</th><th>Average Hours</th><th>Completed Samples</th></tr>
            <tr>
                <td>Paid → Dispatched (Delivery)</td>
                <td>{{ $report['turnaround']['paid_to_dispatched']['average_hours'] ?? 'No data' }}</td>
                <td>{{ $report['turnaround']['paid_to_dispatched']['sample_count'] }}</td>
            </tr>
            <tr>
                <td>Dispatched → Delivered (Delivery)</td>
                <td>{{ $report['turnaround']['dispatched_to_delivered']['average_hours'] ?? 'No data' }}</td>
                <td>{{ $report['turnaround']['dispatched_to_delivered']['sample_count'] }}</td>
            </tr>
            <tr>
                <td>Paid → Ready for Collection (Pickup)</td>
                <td>{{ $report['turnaround']['paid_to_ready_for_collection']['average_hours'] ?? 'No data' }}</td>
                <td>{{ $report['turnaround']['paid_to_ready_for_collection']['sample_count'] }}</td>
            </tr>
        </table>

        <h2>3. Stage Breakdown, Delay Reasons &amp; Problem Outcomes</h2>
        <table>
            <tr><th>Stage</th><th>Orders</th><th>Delay Reason</th><th>Count</th><th>Problem Outcome</th><th>Count</th></tr>
            <tr>
                <td>Processing</td><td>{{ $report['stage_breakdown']['processing'] }}</td>
                <td>Stock / Picking</td><td>{{ $report['delay_reasons']['stock_picking'] }}</td>
                <td>Redeliver</td><td>{{ $report['problem_outcomes']['redeliver'] }}</td>
            </tr>
            <tr>
                <td>Picking / Packed</td><td>{{ $report['stage_breakdown']['picking'] + $report['stage_breakdown']['packed'] }}</td>
                <td>Courier / Transport</td><td>{{ $report['delay_reasons']['courier_transport'] }}</td>
                <td>Replace</td><td>{{ $report['problem_outcomes']['replace'] }}</td>
            </tr>
            <tr>
                <td>Ready / Shipped</td><td>{{ $report['stage_breakdown']['ready'] + $report['stage_breakdown']['shipped'] }}</td>
                <td>Customer Unavailable</td><td>{{ $report['delay_reasons']['customer_unavailable'] }}</td>
                <td>Refund Escalated</td><td>{{ $report['problem_outcomes']['refund'] }}</td>
            </tr>
            <tr>
                <td>Delivered / Collected</td><td>{{ $report['stage_breakdown']['delivered'] + $report['stage_breakdown']['collected'] }}</td>
                <td>Weather / Road / Other</td><td>{{ $report['delay_reasons']['weather_road'] + $report['delay_reasons']['other'] }}</td>
                <td>Investigate / Unreviewed</td><td>{{ $report['problem_outcomes']['investigate'] + $report['problem_outcomes']['unreviewed'] }}</td>
            </tr>
        </table>

        <h2>4. Collection vs Delivery Split</h2>
        <table>
            <tr><th>Delivery Orders</th><th>Collection Orders</th><th>Awaiting Pickup</th><th>Overdue Policy Note</th></tr>
            <tr>
                <td>{{ $report['split']['delivery_orders_count'] }}</td>
                <td>{{ $report['split']['collection_orders_count'] }}</td>
                <td>{{ $report['split']['awaiting_pickup_count'] }}</td>
                <td>{{ $report['split']['overdue_notice'] }}</td>
            </tr>
        </table>
    @endif

    <div class="footer">
        ASATECHUB Fulfilment Report Export • Role-safe output: zero cost prices, margins, full bank account numbers, or internal staff notes included.
    </div>
</body>
</html>
