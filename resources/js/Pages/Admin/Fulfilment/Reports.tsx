import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';

interface FulfilmentReportData {
  has_data: boolean;
  message: string | null;
  period: { start_date: string; end_date: string; timezone: string };
  summary: {
    paid_orders_count: number;
    orders_fulfilled_count: number;
    delayed_orders_count: number;
    delivery_problems_count: number;
    eta_tracked_delivered_count: number;
    on_time_delivered_count: number;
    late_delivered_count: number;
    on_time_rate_percent: number | null;
    on_time_notice: string;
  };
  stage_breakdown: Record<string, number>;
  turnaround: {
    paid_to_dispatched: { sample_count: number; average_hours: number | null };
    dispatched_to_delivered: { sample_count: number; average_hours: number | null };
    paid_to_ready_for_collection: { sample_count: number; average_hours: number | null };
  };
  delay_reasons: Record<string, number>;
  problem_outcomes: Record<string, number>;
  split: {
    delivery_orders_count: number;
    collection_orders_count: number;
    awaiting_pickup_count: number;
    overdue_threshold_days: number | null;
    overdue_pickup_count: number | null;
    overdue_notice: string;
  };
  recent_problems: Array<{
    reference: string;
    order_reference: string;
    problem_type: string;
    status: string;
    triage_decision: string | null;
    reported_at: string | null;
  }>;
}

interface ReportsProps {
  report: FulfilmentReportData;
  period: { start_date: string; end_date: string; timezone: string };
}

export default function FulfilmentReports({ report, period }: ReportsProps) {
  const [startDate, setStartDate] = useState(period.start_date);
  const [endDate, setEndDate] = useState(period.end_date);

  const handleRunReport = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/admin/fulfilment/reports', { start_date: startDate, end_date: endDate }, { preserveState: true });
  };

  const maxStageCount = Math.max(1, ...Object.values(report.stage_breakdown));

  const exportQuery = `?start_date=${encodeURIComponent(startDate)}&end_date=${encodeURIComponent(endDate)}`;

  return (
    <AdminLayout title="Fulfilment & Delivery Reports — ASATECHUB Admin">
      <Head title="Fulfilment & Delivery Reports — ASATECHUB Admin" />

      <div className="admin-page-header" style={{ flexWrap: 'wrap', gap: '12px' }}>
        <div>
          <div style={{ display: 'flex', gap: '8px', alignItems: 'center', marginBottom: '6px' }}>
            <Link href="/admin/fulfilment" className="btn btn-outline" style={{ minHeight: '44px' }}>
              ← Back to Fulfilment Queue
            </Link>
          </div>
          <h1 className="admin-page-title">Fulfilment &amp; Delivery Reports</h1>
          <p className="admin-page-subtitle">
            Role-safe operational turnaround, delay reasons, problem outcomes, and collection split ({period.start_date} to {period.end_date} • {period.timezone}).
          </p>
        </div>

        <div className="admin-header-actions" style={{ display: 'flex', flexWrap: 'wrap', gap: '8px' }}>
          <a
            href={`/admin/fulfilment/reports/export/csv${exportQuery}`}
            className="btn btn-outline"
            style={{ minHeight: '44px', display: 'inline-flex', alignItems: 'center' }}
          >
            Export CSV
          </a>
          <a
            href={`/admin/fulfilment/reports/export/pdf${exportQuery}`}
            className="btn btn-secondary"
            style={{ minHeight: '44px', display: 'inline-flex', alignItems: 'center' }}
          >
            Export PDF
          </a>
        </div>
      </div>

      {/* Date Range Controls */}
      <form
        onSubmit={handleRunReport}
        className="admin-card"
        style={{ padding: '16px', marginBottom: '24px', display: 'flex', flexWrap: 'wrap', gap: '12px', alignItems: 'flex-end' }}
      >
        <div>
          <label htmlFor="report-start" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
            From Date
          </label>
          <input
            id="report-start"
            type="date"
            className="form-input"
            style={{ minHeight: '44px' }}
            value={startDate}
            onChange={(e) => setStartDate(e.target.value)}
            required
          />
        </div>
        <div>
          <label htmlFor="report-end" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
            To Date
          </label>
          <input
            id="report-end"
            type="date"
            className="form-input"
            style={{ minHeight: '44px' }}
            value={endDate}
            onChange={(e) => setEndDate(e.target.value)}
            required
          />
        </div>
        <button type="submit" className="btn btn-primary" style={{ minHeight: '44px' }}>
          Run Report
        </button>
      </form>

      {!report.has_data ? (
        <div className="admin-card" style={{ padding: '40px', textAlign: 'center' }}>
          <h2 style={{ margin: '0 0 8px 0', color: 'var(--color-navy)' }}>No data for this period</h2>
          <p style={{ margin: 0, color: 'var(--color-muted)', fontSize: '14px' }}>
            Zero verified paid orders, delay events, or delivery problems were recorded between {period.start_date} and {period.end_date}.
          </p>
        </div>
      ) : (
        <>
          {/* 4 Summary KPIs */}
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '16px', marginBottom: '20px' }}>
            <div className="admin-card" style={{ padding: '18px' }}>
              <div style={{ fontSize: '12px', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>Orders Fulfilled</div>
              <div style={{ fontSize: '1.75rem', fontWeight: 900, color: 'var(--color-navy)', marginTop: '6px' }}>
                {report.summary.orders_fulfilled_count}
              </div>
              <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>Out of {report.summary.paid_orders_count} paid order(s)</div>
            </div>

            <div className="admin-card" style={{ padding: '18px' }}>
              <div style={{ fontSize: '12px', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>Delivered On Time*</div>
              <div style={{ fontSize: '1.75rem', fontWeight: 900, color: 'var(--color-blue)', marginTop: '6px' }}>
                {report.summary.on_time_rate_percent !== null ? `${report.summary.on_time_rate_percent}%` : 'Not available'}
              </div>
              <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>{report.summary.on_time_notice}</div>
            </div>

            <div className="admin-card" style={{ padding: '18px' }}>
              <div style={{ fontSize: '12px', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>Delayed Orders</div>
              <div style={{ fontSize: '1.75rem', fontWeight: 900, color: 'var(--color-warning)', marginTop: '6px' }}>
                {report.summary.delayed_orders_count}
              </div>
            </div>

            <div className="admin-card" style={{ padding: '18px' }}>
              <div style={{ fontSize: '12px', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>Delivery Problems</div>
              <div style={{ fontSize: '1.75rem', fontWeight: 900, color: 'var(--color-danger)', marginTop: '6px' }}>
                {report.summary.delivery_problems_count}
              </div>
            </div>
          </div>

          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(290px, 1fr))', gap: '20px', marginBottom: '24px' }}>
            {/* Orders by Stage & Average Times */}
            <div className="admin-card" style={{ padding: '20px' }}>
              <h2 style={{ margin: '0 0 14px 0', fontSize: '1.05rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                Orders by Fulfilment Stage
              </h2>
              <div style={{ display: 'flex', flexDirection: 'column', gap: '10px', marginBottom: '20px' }}>
                {Object.entries(report.stage_breakdown).map(([stage, count]) => (
                  <div key={stage}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: '13px', fontWeight: 600, marginBottom: '4px' }}>
                      <span>{stage.replace(/_/g, ' ').toUpperCase()}</span>
                      <span>{count}</span>
                    </div>
                    <div className="report-bar-track">
                      <div className="report-bar-fill" style={{ width: `${Math.round((count / maxStageCount) * 100)}%` }} />
                    </div>
                  </div>
                ))}
              </div>

              <h3 style={{ margin: '16px 0 8px 0', fontSize: '0.95rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                Average Turnaround Times
              </h3>
              <ul style={{ margin: 0, paddingLeft: '18px', fontSize: '13px', lineHeight: 1.7 }}>
                <li>
                  <strong>Paid → Dispatched (Delivery):</strong>{' '}
                  {report.turnaround.paid_to_dispatched.average_hours !== null
                    ? `${report.turnaround.paid_to_dispatched.average_hours} hrs (${report.turnaround.paid_to_dispatched.sample_count} sample(s))`
                    : 'No completed samples'}
                </li>
                <li>
                  <strong>Dispatched → Delivered (Delivery):</strong>{' '}
                  {report.turnaround.dispatched_to_delivered.average_hours !== null
                    ? `${report.turnaround.dispatched_to_delivered.average_hours} hrs (${report.turnaround.dispatched_to_delivered.sample_count} sample(s))`
                    : 'No completed samples'}
                </li>
                <li>
                  <strong>Paid → Ready for Collection (Pickup):</strong>{' '}
                  {report.turnaround.paid_to_ready_for_collection.average_hours !== null
                    ? `${report.turnaround.paid_to_ready_for_collection.average_hours} hrs (${report.turnaround.paid_to_ready_for_collection.sample_count} sample(s))`
                    : 'No completed samples'}
                </li>
              </ul>
            </div>

            {/* Delayed Reasons, Problem Outcomes & Split */}
            <div className="admin-card" style={{ padding: '20px' }}>
              <h2 style={{ margin: '0 0 12px 0', fontSize: '1.05rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                Delayed Orders by Reason
              </h2>
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', marginBottom: '18px' }}>
                {Object.entries(report.delay_reasons).map(([reason, count]) => (
                  <span key={reason} className="badge" style={{ background: '#FEF3C7', color: '#92400E' }}>
                    {reason.replace(/_/g, ' ')}: {count}
                  </span>
                ))}
              </div>

              <h2 style={{ margin: '0 0 12px 0', fontSize: '1.05rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                Delivery Problems by Outcome
              </h2>
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', marginBottom: '18px' }}>
                {Object.entries(report.problem_outcomes).map(([outcome, count]) => (
                  <span key={outcome} className="badge" style={{ background: '#E0F2FE', color: '#0369A1' }}>
                    {outcome.replace(/_/g, ' ')}: {count}
                  </span>
                ))}
              </div>

              <h2 style={{ margin: '0 0 8px 0', fontSize: '1.05rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                Collection vs Delivery Split
              </h2>
              <p style={{ margin: '0 0 6px 0', fontSize: '14px' }}>
                <strong>Delivery:</strong> {report.split.delivery_orders_count} • <strong>Collection:</strong> {report.split.collection_orders_count} • <strong>Awaiting Pickup:</strong> {report.split.awaiting_pickup_count}
                {report.split.overdue_pickup_count !== null && ` • Overdue: ${report.split.overdue_pickup_count}`}
              </p>
              <div className="notice-box" style={{ padding: '10px 12px', fontSize: '12px', background: '#FFFBEB', border: '1px solid #FDE68A', borderRadius: '8px' }}>
                {report.split.overdue_notice}
              </div>
            </div>
          </div>
        </>
      )}
    </AdminLayout>
  );
}
