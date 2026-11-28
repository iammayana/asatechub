import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';

interface DelayedOrderRow {
  reference: string;
  customer_name: string;
  fulfilment_type: 'delivery' | 'collection';
  fulfilment_status: string;
  delay_reason: string | null;
  delay_reason_label: string | null;
  delay_new_eta: string | null;
  delayed_at: string | null;
  delay_customer_message: string | null;
}

interface DeliveryProblemRow {
  id: number;
  reference: string;
  order_reference: string | null;
  customer_name: string | null;
  fulfilment_type: 'delivery' | 'collection' | null;
  fulfilment_status: string | null;
  problem_type: string;
  problem_type_label: string;
  affected_product_name: string | null;
  description: string;
  status: string;
  is_open: boolean;
  triage_decision: string | null;
  triage_notes: string | null;
  customer_resolution_note: string | null;
  triaged_by_name: string | null;
  triaged_at: string | null;
  resolved_by_name: string | null;
  resolved_at: string | null;
  created_at: string | null;
  evidence_count: number;
}

interface ProblemsProps {
  problems: {
    data: DeliveryProblemRow[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  delayedOrders: DelayedOrderRow[];
  filters: {
    status: string;
    search?: string | null;
  };
  counts: {
    open: number;
    reported: number;
    investigating: number;
    redeliver: number;
    replace: number;
    refund: number;
    resolved: number;
    all: number;
    delayed_active: number;
  };
}

export default function FulfilmentProblems({ problems, delayedOrders, filters, counts }: ProblemsProps) {
  const [searchTerm, setSearchTerm] = useState(filters.search || '');
  const [activeTriageRef, setActiveTriageRef] = useState<string | null>(null);
  const [triageDecision, setTriageDecision] = useState<'investigate' | 'redeliver' | 'replace' | 'refund'>('investigate');
  const [customerNote, setCustomerNote] = useState('');
  const [triageNotes, setTriageNotes] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const handleStatusFilter = (status: string) => {
    router.get('/admin/fulfilment/problems', { ...filters, status, page: 1 }, { preserveState: true });
  };

  const handleSearchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/admin/fulfilment/problems', { ...filters, search: searchTerm || undefined, page: 1 }, { preserveState: true });
  };

  const openTriage = (row: DeliveryProblemRow) => {
    setActiveTriageRef(row.reference);
    setTriageDecision((row.triage_decision as 'investigate' | 'redeliver' | 'replace' | 'refund') || 'investigate');
    setCustomerNote(row.customer_resolution_note || '');
    setTriageNotes(row.triage_notes || '');
  };

  const submitTriage = (e: React.FormEvent, reference: string) => {
    e.preventDefault();
    setSubmitting(true);
    router.post(
      `/admin/fulfilment/problems/${reference}/triage`,
      {
        triage_decision: triageDecision,
        customer_resolution_note: customerNote,
        triage_notes: triageNotes,
      },
      {
        preserveScroll: true,
        onFinish: () => setSubmitting(false),
        onSuccess: () => setActiveTriageRef(null),
      }
    );
  };

  const handleResolve = (row: DeliveryProblemRow) => {
    const note = prompt(
      `Enter factual resolution message shown to customer for ${row.reference}:`,
      row.customer_resolution_note || 'Delivery problem has been resolved and closed.'
    );
    if (!note || note.trim().length < 10) {
      return;
    }

    router.post(
      `/admin/fulfilment/problems/${row.reference}/resolve`,
      {
        customer_resolution_note: note.trim(),
        triage_notes: `Resolved from Triage Workbench on ${new Date().toISOString()}`,
      },
      { preserveScroll: true }
    );
  };

  return (
    <AdminLayout title="Delayed Orders & Delivery Problems — ASATECHUB Admin">
      <Head title="Delayed Orders & Delivery Problems — ASATECHUB Admin" />

      <div className="admin-page-header" style={{ flexWrap: 'wrap', gap: '12px' }}>
        <div>
          <div style={{ display: 'flex', gap: '8px', alignItems: 'center', marginBottom: '6px' }}>
            <Link href="/admin/fulfilment" className="btn btn-outline" style={{ minHeight: '44px' }}>
              ← Back to Fulfilment Queue
            </Link>
          </div>
          <h1 className="admin-page-title">Delayed Orders &amp; Delivery Problem Triage</h1>
          <p className="admin-page-subtitle">
            Track active fulfilment delays and triage customer-reported problems without auto-refunds or duplicate stock deductions.
          </p>
        </div>
        <div className="admin-header-actions">
          <Link href="/admin/fulfilment/reports" className="btn btn-secondary" style={{ minHeight: '44px' }}>
            Fulfilment Reports
          </Link>
        </div>
      </div>

      {/* Delayed Orders Active Section */}
      <div className="admin-card" style={{ padding: '20px', marginBottom: '24px' }}>
        <h2 style={{ margin: '0 0 12px 0', fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
          Active Delayed Orders ({counts.delayed_active})
        </h2>

        {delayedOrders.length === 0 ? (
          <p style={{ margin: 0, color: 'var(--color-muted)', fontSize: '14px' }}>
            No orders currently marked Delayed. Historical delay events remain preserved in each order's timeline and reports.
          </p>
        ) : (
          <div className="table-container" style={{ marginBottom: 0 }}>
            <table className="table">
              <thead>
                <tr>
                  <th>Order</th>
                  <th>Customer / Stage</th>
                  <th>Delay Reason</th>
                  <th>Revised ETA</th>
                  <th>Customer Notice</th>
                  <th style={{ textAlign: 'right' }}>Action</th>
                </tr>
              </thead>
              <tbody>
                {delayedOrders.map((o) => (
                  <tr key={o.reference}>
                    <td style={{ fontWeight: 800, color: 'var(--color-blue)' }}>{o.reference}</td>
                    <td>
                      <div style={{ fontWeight: 700 }}>{o.customer_name}</div>
                      <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                        {o.fulfilment_type} • {o.fulfilment_status.replace(/_/g, ' ')}
                      </div>
                    </td>
                    <td>
                      <span className="badge" style={{ background: '#FEF3C7', color: '#92400E' }}>
                        {o.delay_reason_label}
                      </span>
                    </td>
                    <td style={{ fontWeight: 700 }}>{o.delay_new_eta || 'Required'}</td>
                    <td style={{ maxWidth: '300px', fontSize: '13px' }}>{o.delay_customer_message}</td>
                    <td style={{ textAlign: 'right' }}>
                      <Link
                        href={`/admin/fulfilment/${o.reference}`}
                        className="btn btn-primary"
                        style={{ minHeight: '44px', display: 'inline-flex', alignItems: 'center' }}
                      >
                        Manage Delay →
                      </Link>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Problem Triage Filters */}
      <div className="filter-tabs-container" style={{ marginBottom: '16px', display: 'flex', flexWrap: 'wrap', gap: '8px' }}>
        {[
          ['open', `Open (${counts.open})`],
          ['reported', `New (${counts.reported})`],
          ['investigating', `Investigating (${counts.investigating})`],
          ['redeliver', `Redeliver (${counts.redeliver})`],
          ['replace', `Replace (${counts.replace})`],
          ['refund', `Refund Queue (${counts.refund})`],
          ['resolved', `Resolved (${counts.resolved})`],
          ['all', `All (${counts.all})`],
        ].map(([key, label]) => (
          <button
            key={key}
            type="button"
            className={`filter-tab ${filters.status === key ? 'active' : ''}`}
            style={{ minHeight: '44px' }}
            onClick={() => handleStatusFilter(key)}
          >
            {label}
          </button>
        ))}
      </div>

      {/* Problem Search */}
      <form onSubmit={handleSearchSubmit} style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', maxWidth: '460px', marginBottom: '20px' }}>
        <input
          type="text"
          className="search-input"
          style={{ minHeight: '44px', flex: '1 1 200px' }}
          placeholder="Search PRB ref, ASH ref, or customer..."
          aria-label="Search delivery problems"
          value={searchTerm}
          onChange={(e) => setSearchTerm(e.target.value)}
        />
        <button type="submit" className="btn-secondary" style={{ minHeight: '44px', padding: '0 16px' }}>
          Search
        </button>
      </form>

      {/* Delivery Problems List */}
      <div className="admin-card" style={{ padding: '20px' }}>
        <h2 style={{ margin: '0 0 16px 0', fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
          Delivery &amp; Collection Problem Triage Queue
        </h2>

        {problems.data.length === 0 ? (
          <p style={{ margin: 0, color: 'var(--color-muted)', fontSize: '14px' }}>
            No delivery problem reports match this filter.
          </p>
        ) : (
          <div style={{ display: 'flex', flexDirection: 'column', gap: '16px' }}>
            {problems.data.map((row) => (
              <div
                key={row.reference}
                style={{
                  border: '1px solid var(--color-border)',
                  borderRadius: 'var(--radius-md)',
                  padding: '16px',
                  background: row.is_open ? '#FFFFFF' : 'var(--color-surface-alt)',
                }}
              >
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', flexWrap: 'wrap', gap: '12px' }}>
                  <div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
                      <strong style={{ color: 'var(--color-navy)', fontSize: '15px' }}>{row.reference}</strong>
                      <span className="badge" style={{ background: row.is_open ? '#FEE2E2' : '#DCFCE7', color: row.is_open ? '#991B1B' : '#166534' }}>
                        {row.status.replace(/_/g, ' ').toUpperCase()}
                      </span>
                      {row.triage_decision && (
                        <span className="badge" style={{ background: '#E0F2FE', color: '#0369A1' }}>
                          Decision: {row.triage_decision.toUpperCase()}
                        </span>
                      )}
                    </div>
                    <div style={{ fontSize: '13px', marginTop: '6px' }}>
                      Order{' '}
                      <Link href={`/admin/fulfilment/${row.order_reference}`} style={{ fontWeight: 700, color: 'var(--color-blue)', display: 'inline-flex', alignItems: 'center', minHeight: '44px' }}>
                        {row.order_reference}
                      </Link>{' '}
                      • {row.customer_name} • <strong>{row.problem_type_label}</strong>
                      {row.affected_product_name && ` (${row.affected_product_name})`}
                    </div>
                    <p style={{ margin: '8px 0 6px 0', fontSize: '14px', color: 'var(--color-ink)' }}>{row.description}</p>
                    <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                      Reported: {row.created_at} • Evidence attachments: {row.evidence_count}
                      {row.triaged_by_name && ` • Triaged by ${row.triaged_by_name} (${row.triaged_at})`}
                    </div>
                  </div>

                  <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                    <Link href={`/admin/fulfilment/${row.order_reference}`} className="btn btn-outline" style={{ minHeight: '44px', display: 'inline-flex', alignItems: 'center' }}>
                      Open Order
                    </Link>
                    {row.is_open && (
                      <>
                        <button type="button" className="btn btn-primary" style={{ minHeight: '44px' }} onClick={() => openTriage(row)}>
                          Triage
                        </button>
                        <button type="button" className="btn btn-secondary" style={{ minHeight: '44px' }} onClick={() => handleResolve(row)}>
                          Resolve
                        </button>
                      </>
                    )}
                  </div>
                </div>

                {activeTriageRef === row.reference && (
                  <form
                    onSubmit={(e) => submitTriage(e, row.reference)}
                    style={{ marginTop: '16px', paddingTop: '16px', borderTop: '1px solid var(--color-border)' }}
                  >
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: '12px' }}>
                      <div>
                        <label htmlFor={`decision-${row.reference}`} style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                          Triage Decision *
                        </label>
                        <select
                          id={`decision-${row.reference}`}
                          className="form-input"
                          style={{ minHeight: '44px', width: '100%' }}
                          value={triageDecision}
                          onChange={(e) => setTriageDecision(e.target.value as 'investigate' | 'redeliver' | 'replace' | 'refund')}
                        >
                          <option value="investigate">Investigate — contact courier / customer first</option>
                          <option value="redeliver">Redeliver — same items, new fulfilment task (no duplicate stock deduction)</option>
                          <option value="replace">Replace — swap item task (no silent SKU substitution)</option>
                          <option value="refund">Refund — route to Refund workflow (no auto-refund)</option>
                        </select>
                      </div>

                      <div>
                        <label htmlFor={`cust-note-${row.reference}`} style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                          Customer-Facing Next Step *
                        </label>
                        <textarea
                          id={`cust-note-${row.reference}`}
                          className="form-input"
                          rows={2}
                          required
                          minLength={10}
                          value={customerNote}
                          onChange={(e) => setCustomerNote(e.target.value)}
                          placeholder="Plain, factual message shown on customer tracking page..."
                        />
                      </div>

                      <div style={{ gridColumn: '1 / -1' }}>
                        <label htmlFor={`staff-note-${row.reference}`} style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                          Internal Staff Triage Notes (Never shown to customer) *
                        </label>
                        <textarea
                          id={`staff-note-${row.reference}`}
                          className="form-input"
                          rows={2}
                          required
                          minLength={5}
                          value={triageNotes}
                          onChange={(e) => setTriageNotes(e.target.value)}
                          placeholder="Internal courier/warehouse/refund escalation findings..."
                        />
                      </div>
                    </div>

                    <div style={{ display: 'flex', gap: '8px', marginTop: '12px', flexWrap: 'wrap' }}>
                      <button type="submit" className="btn btn-primary" style={{ minHeight: '44px' }} disabled={submitting}>
                        {submitting ? 'Saving Triage...' : 'Save Triage Decision'}
                      </button>
                      <button type="button" className="btn btn-outline" style={{ minHeight: '44px' }} onClick={() => setActiveTriageRef(null)}>
                        Cancel
                      </button>
                    </div>
                  </form>
                )}
              </div>
            ))}
          </div>
        )}
      </div>
    </AdminLayout>
  );
}
