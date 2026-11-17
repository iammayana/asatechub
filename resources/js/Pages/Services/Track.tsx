import React from 'react';
import { Head, useForm, Link, usePage } from '@inertiajs/react';
import StorefrontLayout from '../../Layouts/StorefrontLayout';

interface StatusHistoryItem {
  id: number;
  status: string;
  customer_note: string | null;
  created_at: string;
}

interface VerifiedJob {
  reference: string;
  category: string;
  device_brand: string;
  device_model: string;
  serial_number: string | null;
  service_type: string;
  reported_fault: string;
  accessories_included: string | null;
  status: string;
  priority: string;
  created_at: string;
  status_histories: StatusHistoryItem[];
  paid_amount_kobo?: number;
  payable_total_kobo?: number;
  outstanding_balance_kobo?: number;
  financial_settlement_status?: string;
  evidence_review_status?: string;
  is_fully_paid?: boolean;
  has_receipt?: boolean;
  pay_url?: string;
  receipt_url?: string | null;
  is_customer_owner?: boolean;
  collection_code?: string | null;
  collection_code_formatted?: string | null;
  collection_code_expires_at?: string | null;
  customer_email_masked?: string | null;
  has_warranty?: boolean;
  warranty_reference?: string | null;
  warranty_is_active?: boolean;
  warranty_expires_at?: string | null;
  warranty_url?: string | null;
  warranty_pdf_url?: string | null;
}

interface ServiceTrackProps {
  initialReference: string;
  verifiedJob: VerifiedJob | null;
}

const STATUS_PROGRESS = [
  { key: 'booked', label: 'Booked Online' },
  { key: 'received', label: 'Device Received' },
  { key: 'diagnosing', label: 'Under Diagnosis' },
  { key: 'in_repair', label: 'In Repair' },
  { key: 'ready', label: 'Ready for Collection' },
  { key: 'completed', label: 'Completed' },
];

export default function ServiceTrack({ initialReference, verifiedJob }: ServiceTrackProps) {
  const { flash } = usePage<any>().props;

  const { data, setData, post, processing, errors } = useForm({
    reference: initialReference || '',
    contact: '',
  });

  const handleLookup = (e: React.FormEvent) => {
    e.preventDefault();
    post('/services/track/lookup');
  };

  const getStatusIndex = (status: string) => {
    switch (status) {
      case 'booked':
        return 0;
      case 'received':
        return 1;
      case 'diagnosing':
      case 'estimate_sent':
        return 2;
      case 'in_repair':
      case 'awaiting_parts':
        return 3;
      case 'ready':
      case 'awaiting_collection':
        return 4;
      case 'collected':
      case 'completed':
        return 5;
      default:
        return 0;
    }
  };

  const currentStep = verifiedJob ? getStatusIndex(verifiedJob.status) : 0;

  return (
    <StorefrontLayout>
      <Head title="Track Service & Repair Status — ASATECHUB" />

      <div className="wrap" style={{ maxWidth: '1200px', margin: '0 auto', padding: '24px 16px 48px' }}>
        <div style={{ marginBottom: '20px' }}>
          <Link href="/services" style={{ color: 'var(--color-blue)', textDecoration: 'none', fontSize: '0.9rem' }}>
            ← Back to Services Overview
          </Link>
        </div>

        <div className="service-track-wrapper">
          {flash?.success && (
            <div
              style={{
                background: '#F0FDF4',
                border: '1px solid #BBF7D0',
                color: '#15803D',
                padding: '12px 16px',
                borderRadius: 'var(--radius-sm)',
                marginBottom: '20px',
                fontSize: '0.95rem',
              }}
            >
              {flash.success}
            </div>
          )}

          {flash?.error && (
            <div
              style={{
                background: '#FEF2F2',
                border: '1px solid #FECACA',
                color: '#B91C1C',
                padding: '12px 16px',
                borderRadius: 'var(--radius-sm)',
                marginBottom: '20px',
                fontSize: '0.95rem',
              }}
            >
              {flash.error}
            </div>
          )}

          {/* 1. Two-Field Lookup Card */}
          <div className="service-track-lookup-card">
            <h2 style={{ color: 'var(--color-navy)', marginTop: 0, marginBottom: '8px' }}>
              Service Status Tracking
            </h2>
            <p style={{ color: 'var(--color-muted)', fontSize: '0.9rem', marginBottom: '16px' }}>
              Enter your tracking reference and the phone number or email address registered during booking.
            </p>

            <form onSubmit={handleLookup} style={{ display: 'grid', gridTemplateColumns: '1fr', gap: '12px' }}>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: '12px' }}>
                <div>
                  <label htmlFor="reference" style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>
                    Service Reference
                  </label>
                  <input
                    id="reference"
                    type="text"
                    className="input"
                    placeholder="e.g. SRV-2026-0001"
                    style={{ width: '100%', minHeight: '44px' }}
                    value={data.reference}
                    onChange={(e) => setData('reference', e.target.value.toUpperCase())}
                    required
                  />
                  {errors.reference && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.reference}</p>}
                </div>

                <div>
                  <label htmlFor="contact" style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>
                    Customer Phone or Email
                  </label>
                  <input
                    id="contact"
                    type="text"
                    className="input"
                    placeholder="e.g. 08012345678 or name@example.com"
                    style={{ width: '100%', minHeight: '44px' }}
                    value={data.contact}
                    onChange={(e) => setData('contact', e.target.value)}
                    required
                  />
                  {errors.contact && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.contact}</p>}
                </div>
              </div>

              <div>
                <button
                  type="submit"
                  disabled={processing}
                  className="btn btn-n"
                  style={{
                    minHeight: '44px',
                    padding: '0 24px',
                    backgroundColor: 'var(--color-navy)',
                    color: '#FFFFFF',
                    fontWeight: 600,
                  }}
                >
                  {processing ? 'Verifying Details...' : 'Check Service Status'}
                </button>
              </div>
            </form>
          </div>

          {/* 2. Verified Tracking Overview */}
          {verifiedJob && (
            <div className="service-track-overview">
              <div className="service-track-overview-header">
                <div>
                  <span style={{ fontSize: '0.85rem', color: 'var(--color-muted)' }}>SERVICE REFERENCE</span>
                  <h3 style={{ margin: '4px 0 0', color: 'var(--color-navy)', fontSize: '1.4rem' }}>
                    {verifiedJob.reference}
                  </h3>
                </div>
                <div>
                  <span className={`status-pill status-pill-${verifiedJob.status}`}>
                    {verifiedJob.status.replace('_', ' ')}
                  </span>
                </div>
              </div>

              {/* Progress Steps */}
              <div style={{ margin: '24px 0', padding: '16px 0', borderBottom: '1px solid var(--color-border)' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: '8px', overflowX: 'auto', paddingBottom: '8px' }}>
                  {STATUS_PROGRESS.map((step, idx) => {
                    const isDone = idx <= currentStep;
                    const isCurrent = idx === currentStep;
                    return (
                      <div
                        key={step.key}
                        style={{
                          textAlign: 'center',
                          flex: '1 0 80px',
                          opacity: isDone ? 1 : 0.45,
                        }}
                      >
                        <div
                          style={{
                            width: '28px',
                            height: '28px',
                            borderRadius: '50%',
                            background: isCurrent ? 'var(--color-cyan)' : isDone ? 'var(--color-navy)' : '#E2E8F0',
                            color: isCurrent ? 'var(--color-navy)' : isDone ? '#FFFFFF' : 'var(--color-muted)',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            margin: '0 auto 6px',
                            fontSize: '0.8rem',
                            fontWeight: 700,
                          }}
                        >
                          {idx + 1}
                        </div>
                        <div style={{ fontSize: '0.75rem', fontWeight: isCurrent ? 700 : 500 }}>
                          {step.label}
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>

              {/* Payment Settlement & Balance Action Card */}
              {verifiedJob.payable_total_kobo !== undefined && verifiedJob.payable_total_kobo > 0 && (
                <div style={{ background: verifiedJob.is_fully_paid ? '#F0FDF4' : '#FFFBEB', border: `1px solid ${verifiedJob.is_fully_paid ? '#86EFAC' : '#FDE68A'}`, borderRadius: '12px', padding: '16px 20px', marginBottom: '24px' }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '12px', marginBottom: '12px' }}>
                    <div>
                      <span style={{ fontSize: '0.75rem', textTransform: 'uppercase', fontWeight: 700, color: verifiedJob.is_fully_paid ? '#166534' : '#92400E', letterSpacing: '0.05em' }}>
                        Financial Settlement: {verifiedJob.financial_settlement_status?.replace(/_/g, ' ')}
                      </span>
                      <h3 style={{ margin: '4px 0 0', color: 'var(--color-ink)', fontSize: '1.1rem' }}>
                        {verifiedJob.is_fully_paid ? 'Repair Liability Settled' : `Outstanding Balance: ₦${((verifiedJob.outstanding_balance_kobo || 0) / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}`}
                      </h3>
                    </div>
                    <div>
                      {verifiedJob.has_receipt && verifiedJob.receipt_url ? (
                        <Link href={verifiedJob.receipt_url} className="btn" style={{ padding: '8px 16px', background: 'var(--color-navy)', color: '#FFFFFF', borderRadius: '6px', textDecoration: 'none', fontWeight: 600, fontSize: '0.85rem' }}>
                          View Official Receipt →
                        </Link>
                      ) : verifiedJob.pay_url ? (
                        <Link href={verifiedJob.pay_url} className="btn" style={{ padding: '8px 16px', background: 'var(--color-blue)', color: '#FFFFFF', borderRadius: '6px', textDecoration: 'none', fontWeight: 600, fontSize: '0.85rem' }}>
                          Pay / Upload Transfer Evidence →
                        </Link>
                      ) : null}
                    </div>
                  </div>

                  <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(140px, 1fr))', gap: '8px', fontSize: '0.85rem' }}>
                    <div>
                      <span style={{ color: 'var(--color-muted)' }}>Approved Total:</span>{' '}
                      <strong>₦{((verifiedJob.payable_total_kobo || 0) / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}</strong>
                    </div>
                    <div>
                      <span style={{ color: 'var(--color-muted)' }}>Verified Paid:</span>{' '}
                      <strong style={{ color: '#16A34A' }}>₦{((verifiedJob.paid_amount_kobo || 0) / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}</strong>
                    </div>
                    {verifiedJob.evidence_review_status === 'submitted' && (
                      <div style={{ color: '#B45309', fontWeight: 600 }}>
                        ⏳ Evidence submitted (under review)
                      </div>
                    )}
                    {verifiedJob.evidence_review_status === 'rejected' && (
                      <div style={{ color: '#DC2626', fontWeight: 600 }}>
                        ⚠️ Evidence rejected (re-upload needed)
                      </div>
                    )}
                  </div>
                </div>
              )}

              {/* Stage 3.5: Collection Verification Code Card (Awaiting Collection) */}
              {verifiedJob.status === 'awaiting_collection' && (
                <div style={{ background: '#EFF6FF', border: '2px solid var(--color-blue)', borderRadius: '12px', padding: '20px', marginBottom: '24px' }}>
                  {verifiedJob.is_customer_owner && verifiedJob.collection_code_formatted ? (
                    <div>
                      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '8px', marginBottom: '8px' }}>
                        <span style={{ fontSize: '0.8rem', fontWeight: 700, color: 'var(--color-blue)', textTransform: 'uppercase', letterSpacing: '0.05em' }}>
                          🔑 Your Collection Verification Code
                        </span>
                        {verifiedJob.collection_code_expires_at && (
                          <span style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                            Valid until {new Date(verifiedJob.collection_code_expires_at).toLocaleDateString()}
                          </span>
                        )}
                      </div>
                      <div style={{ textAlign: 'center', padding: '16px 0' }}>
                        <div className="collection-code-display" style={{ fontFamily: 'monospace', fontSize: '2rem', fontWeight: 800, color: 'var(--color-navy)', letterSpacing: '4px', background: '#FFFFFF', display: 'inline-block', padding: '8px 24px', borderRadius: '8px', border: '1px solid var(--color-border)' }}>
                          {verifiedJob.collection_code_formatted}
                        </div>
                      </div>
                      <p style={{ margin: '8px 0 0', fontSize: '0.85rem', color: 'var(--color-ink)', lineHeight: 1.5 }}>
                        Please present this verification code at our counter when collecting your hardware. If you are dispatching an authorized representative, share this code with them; they will be required to present a valid government-issued photo ID at the counter.
                      </p>
                    </div>
                  ) : (
                    <div>
                      <span style={{ fontSize: '0.8rem', fontWeight: 700, color: 'var(--color-blue)', textTransform: 'uppercase', letterSpacing: '0.05em' }}>
                        📦 Device Ready for Pickup
                      </span>
                      <h4 style={{ margin: '4px 0 8px', color: 'var(--color-navy)' }}>
                        Collection Verification Code Sent via Email
                      </h4>
                      <p style={{ margin: 0, fontSize: '0.85rem', color: 'var(--color-ink)', lineHeight: 1.5 }}>
                        Your single-use 6-character Collection Verification Code was dispatched to your email on file ({verifiedJob.customer_email_masked || 'your verified inbox'}). Please bring this verification code along with a valid ID to the ASATECHUB Service Center counter to collect your device.
                      </p>
                      <p style={{ margin: '8px 0 0', fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                        Did not receive your code? Log into your ASATECHUB account to view your code directly, or visit our pickup counter for Owner-assisted identity verification.
                      </p>
                    </div>
                  )}
                </div>
              )}

              {/* Stage 3.5: Post-Repair Warranty Card (Completed) */}
              {verifiedJob.has_warranty && verifiedJob.warranty_reference && (
                <div style={{ background: '#F0FDF4', border: '2px solid #16A34A', borderRadius: '12px', padding: '16px 20px', marginBottom: '24px' }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '12px' }}>
                    <div>
                      <span style={{ fontSize: '0.75rem', fontWeight: 700, color: '#166534', textTransform: 'uppercase', letterSpacing: '0.05em' }}>
                        🛡️ 30-Day Repair Warranty Active
                      </span>
                      <h4 style={{ margin: '2px 0 0', color: 'var(--color-navy)', fontFamily: 'monospace', fontSize: '1.1rem' }}>
                        {verifiedJob.warranty_reference}
                      </h4>
                      <span style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                        Coverage valid until: {verifiedJob.warranty_expires_at}
                      </span>
                    </div>
                    <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                      {verifiedJob.warranty_url && (
                        <Link href={verifiedJob.warranty_url} className="btn" style={{ padding: '8px 14px', background: 'var(--color-navy)', color: '#FFFFFF', borderRadius: '6px', textDecoration: 'none', fontWeight: 600, fontSize: '0.85rem' }}>
                          View Certificate →
                        </Link>
                      )}
                      {verifiedJob.warranty_pdf_url && (
                        <a href={verifiedJob.warranty_pdf_url} className="btn" style={{ padding: '8px 14px', background: 'var(--color-surface)', color: 'var(--color-navy)', border: '1px solid var(--color-border)', borderRadius: '6px', textDecoration: 'none', fontWeight: 600, fontSize: '0.85rem' }}>
                          Download PDF 📄
                        </a>
                      )}
                    </div>
                  </div>
                </div>
              )}

              {/* Device Overview */}
              <div className="service-track-meta-grid">
                <div>
                  <span style={{ fontSize: '0.8rem', color: 'var(--color-muted)' }}>HARDWARE</span>
                  <p style={{ margin: '2px 0 0', fontWeight: 600 }}>
                    {verifiedJob.device_brand} {verifiedJob.device_model}
                  </p>
                  <span style={{ fontSize: '0.75rem', color: 'var(--color-muted)', textTransform: 'capitalize' }}>
                    Category: {verifiedJob.category.replace('_', ' ')}
                  </span>
                </div>

                <div>
                  <span style={{ fontSize: '0.8rem', color: 'var(--color-muted)' }}>SERIAL NUMBER</span>
                  <p style={{ margin: '2px 0 0', fontWeight: 500, fontFamily: 'monospace' }}>
                    {verifiedJob.serial_number || 'Not recorded'}
                  </p>
                </div>

                <div style={{ gridColumn: '1 / -1' }}>
                  <span style={{ fontSize: '0.8rem', color: 'var(--color-muted)' }}>REPORTED FAULT</span>
                  <p style={{ margin: '2px 0 0', fontSize: '0.9rem', color: 'var(--color-ink)' }}>
                    {verifiedJob.reported_fault}
                  </p>
                </div>
              </div>

              {/* Status Timeline */}
              <h4 style={{ color: 'var(--color-navy)', marginTop: '28px', marginBottom: '12px' }}>
                Service History &amp; Progress Updates
              </h4>
              <div className="service-timeline">
                {verifiedJob.status_histories.map((hist, idx) => (
                  <div key={hist.id} className={`service-timeline-item ${idx === verifiedJob.status_histories.length - 1 ? 'active' : ''}`}>
                    <div className="service-timeline-item-title">
                      Status: {hist.status.replace('_', ' ').toUpperCase()}
                    </div>
                    <div className="service-timeline-item-date">
                      {new Date(hist.created_at).toLocaleString()}
                    </div>
                    {hist.customer_note && (
                      <div className="service-timeline-item-note">
                        {hist.customer_note}
                      </div>
                    )}
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      </div>
    </StorefrontLayout>
  );
}
