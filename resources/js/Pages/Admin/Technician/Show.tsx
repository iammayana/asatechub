import React, { useState } from 'react';
import { Head, useForm, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface CustomerMini {
  id: number;
  name: string;
}

interface IntakeMini {
  id: number;
  physical_condition_notes: string | null;
  accessories_verified: string | null;
  intake_photos: string[] | null;
  created_at: string;
}

interface StatusHistoryItem {
  id: number;
  from_status: string | null;
  to_status: string;
  customer_note: string | null;
  internal_note: string | null;
  created_at: string;
  author: { id: number; name: string } | null;
}

interface TechnicianJobDetail {
  id: number;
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
  diagnostic_notes: string | null;
  device_passcode_provided: boolean;
  created_at: string;
  customer: CustomerMini | null;
  intake: IntakeMini | null;
  status_histories: StatusHistoryItem[];
}

interface TechnicianShowProps {
  job: TechnicianJobDetail;
  allowedStatuses: string[];
}

export default function TechnicianShow({ job, allowedStatuses }: TechnicianShowProps) {
  const { flash } = usePage<any>().props;

  const { data, setData, post, processing, errors } = useForm({
    status: job.status,
    customer_note: '',
    internal_note: '',
    diagnostic_notes: job.diagnostic_notes || '',
  });

  const handleUpdate = (e: React.FormEvent) => {
    e.preventDefault();
    post(`/admin/technician/jobs/${job.reference}/status`);
  };

  return (
    <AdminLayout title={`Bench Work — ${job.reference}`}>
      <Head title={`Bench Work — ${job.reference} — ASATECHUB`} />

      <div style={{ maxWidth: '960px', margin: '0 auto', paddingBottom: '48px' }}>
        <div style={{ marginBottom: '16px' }}>
          <Link href="/admin/technician/jobs" style={{ color: 'var(--color-blue)', textDecoration: 'none', fontSize: '0.9rem' }}>
            ← Back to My Assigned Jobs
          </Link>
        </div>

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

        {/* Header */}
        <div
          style={{
            background: 'var(--color-surface)',
            border: '1px solid var(--color-border)',
            borderRadius: 'var(--radius-lg)',
            padding: '24px',
            marginBottom: '24px',
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            flexWrap: 'wrap',
            gap: '16px',
          }}
        >
          <div>
            <div style={{ display: 'flex', alignItems: 'center', gap: '10px', marginBottom: '4px' }}>
              <h1 style={{ margin: 0, color: 'var(--color-navy)', fontSize: '1.6rem' }}>
                {job.reference}
              </h1>
              <span className={`status-pill status-pill-${job.status}`}>
                {job.status.replace('_', ' ')}
              </span>
              {job.priority === 'urgent' && (
                <span style={{ background: '#FEF2F2', color: '#B91C1C', padding: '2px 8px', borderRadius: '4px', fontSize: '0.75rem', fontWeight: 700 }}>
                  URGENT
                </span>
              )}
            </div>
            <p style={{ margin: 0, color: 'var(--color-muted)', fontSize: '0.9rem' }}>
              Customer: {job.customer?.name || 'Customer'} • Hardware: {job.device_brand} {job.device_model} ({job.category})
            </p>
          </div>
        </div>

        {/* Hardware & Intake Findings */}
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(280px, 1fr))', gap: '20px', marginBottom: '24px' }}>
          <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '20px' }}>
            <h3 style={{ margin: '0 0 12px', color: 'var(--color-navy)', fontSize: '1.1rem' }}>Device Fault &amp; Accessories</h3>
            <div style={{ fontSize: '0.9rem', lineHeight: 1.6 }}>
              <div><strong>Serial Number:</strong> {job.serial_number || 'Not recorded'}</div>
              <div><strong>Reported Fault:</strong> {job.reported_fault}</div>
              <div><strong>Accessories Checked In:</strong> {job.intake?.accessories_verified || job.accessories_included || 'None'}</div>
              <div style={{ marginTop: '8px' }}>
                <span style={{ background: '#EFF6FF', color: '#1D4ED8', padding: '2px 6px', borderRadius: '4px', fontSize: '0.8rem' }}>
                  {job.device_passcode_provided ? '✓ Diagnostic Boot Access Authorized' : 'Standard External Boot Diagnostics'}
                </span>
              </div>
            </div>
          </div>

          <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '20px' }}>
            <h3 style={{ margin: '0 0 12px', color: 'var(--color-navy)', fontSize: '1.1rem' }}>Physical Intake Condition</h3>
            <p style={{ margin: 0, fontSize: '0.9rem', color: 'var(--color-ink)' }}>
              {job.intake?.physical_condition_notes || 'No visual defects noted at counter intake.'}
            </p>

            {job.intake?.intake_photos && job.intake.intake_photos.length > 0 && (
              <div style={{ marginTop: '16px' }}>
                <strong style={{ fontSize: '0.85rem' }}>Intake Photographs ({job.intake.intake_photos.length}):</strong>
                <div className="service-photo-grid">
                  {job.intake.intake_photos.map((_, idx) => (
                    <a
                      key={idx}
                      href={`/admin/services/${job.reference}/photos/${idx}`}
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      <img
                        src={`/admin/services/${job.reference}/photos/${idx}`}
                        alt={`Photo ${idx + 1}`}
                        className="service-photo-thumb"
                      />
                    </a>
                  ))}
                </div>
              </div>
            )}
          </div>
        </div>

        {/* Bench Update Form */}
        <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '24px', marginBottom: '24px' }}>
          <h2 style={{ color: 'var(--color-navy)', margin: '0 0 8px', fontSize: '1.3rem' }}>
            Update Bench Status &amp; Diagnostic Progress
          </h2>
          <p style={{ color: 'var(--color-muted)', fontSize: '0.85rem', marginBottom: '20px' }}>
            Update the active job status, record technical bench observations, and provide customer-visible updates.
          </p>

          <form onSubmit={handleUpdate}>
            <div style={{ marginBottom: '16px' }}>
              <label htmlFor="status" style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '6px' }}>
                Transition Bench Status
              </label>
              <select
                id="status"
                className="input"
                style={{ width: '100%', minHeight: '44px' }}
                value={data.status}
                onChange={(e) => setData('status', e.target.value)}
              >
                {allowedStatuses.map((st) => (
                  <option key={st} value={st}>
                    {st.replace('_', ' ').toUpperCase()}
                  </option>
                ))}
              </select>
            </div>

            <div style={{ marginBottom: '16px' }}>
              <label htmlFor="diagnostic_notes" style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '6px' }}>
                Technical Diagnostic Findings &amp; Parts Required
              </label>
              <textarea
                id="diagnostic_notes"
                className="input"
                rows={3}
                style={{ width: '100%' }}
                placeholder="Record component-level diagnosis, voltage rails tested, parts to order, or repair procedures applied."
                value={data.diagnostic_notes}
                onChange={(e) => setData('diagnostic_notes', e.target.value)}
              />
            </div>

            <div style={{ marginBottom: '16px' }}>
              <label htmlFor="customer_note" style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '6px' }}>
                Customer-Visible Progress Note (Appears on Tracking Timeline)
              </label>
              <input
                id="customer_note"
                type="text"
                className="input"
                style={{ width: '100%', minHeight: '44px' }}
                placeholder="e.g. Diagnostic testing complete. Bench repair proceeding."
                value={data.customer_note}
                onChange={(e) => setData('customer_note', e.target.value)}
              />
            </div>

            <div style={{ marginBottom: '24px' }}>
              <label htmlFor="internal_note" style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '6px' }}>
                Internal Staff Bench Note (Hidden from Customer)
              </label>
              <input
                id="internal_note"
                type="text"
                className="input"
                style={{ width: '100%', minHeight: '44px' }}
                placeholder="Staff-only diagnostic or testing notes."
                value={data.internal_note}
                onChange={(e) => setData('internal_note', e.target.value)}
              />
            </div>

            <div>
              <button
                type="submit"
                disabled={processing}
                className="btn btn-n"
                style={{ backgroundColor: 'var(--color-navy)', color: '#FFFFFF', minHeight: '44px', fontWeight: 600, padding: '0 24px' }}
              >
                {processing ? 'Saving...' : 'Update Bench Status & Timeline'}
              </button>
            </div>
          </form>
        </div>

        {/* Timeline */}
        <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '20px' }}>
          <h3 style={{ margin: '0 0 16px', color: 'var(--color-navy)', fontSize: '1.1rem' }}>
            Job Progress Timeline
          </h3>
          <div className="service-timeline">
            {job.status_histories.map((hist, idx) => (
              <div key={hist.id} className={`service-timeline-item ${idx === job.status_histories.length - 1 ? 'active' : ''}`}>
                <div className="service-timeline-item-title">
                  {hist.to_status.replace('_', ' ').toUpperCase()}
                </div>
                <div className="service-timeline-item-date">
                  {new Date(hist.created_at).toLocaleString()} {hist.author && `• ${hist.author.name}`}
                </div>
                {hist.customer_note && (
                  <div className="service-timeline-item-note">
                    <strong>Customer Summary:</strong> {hist.customer_note}
                  </div>
                )}
                {hist.internal_note && (
                  <div style={{ fontSize: '0.85rem', color: '#6D28D9', background: '#F5F3FF', padding: '6px 10px', borderRadius: '4px', marginTop: '4px' }}>
                    <strong>Internal Note:</strong> {hist.internal_note}
                  </div>
                )}
              </div>
            ))}
          </div>
        </div>
      </div>
    </AdminLayout>
  );
}
