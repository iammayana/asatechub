import React, { useState } from 'react';
import { Head, useForm, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface UserItem {
  id: number;
  name: string;
  email: string;
}

interface IntakeItem {
  id: number;
  physical_condition_notes: string | null;
  accessories_verified: string | null;
  intake_photos: string[] | null;
  disclosed_fee_kobo: number;
  policy_version: string;
  policy_text_snapshot: string;
  acknowledged_at: string;
  consent_method: string;
  staff_attestation_note: string | null;
  intake_staff: UserItem | null;
}

interface StatusHistoryItem {
  id: number;
  from_status: string | null;
  to_status: string;
  customer_note: string | null;
  internal_note: string | null;
  created_at: string;
  author: UserItem | null;
}

interface ServiceJobDetail {
  id: number;
  reference: string;
  customer_id: number | null;
  customer_name: string;
  customer_email: string;
  customer_phone: string;
  category: string;
  device_brand: string;
  device_model: string;
  serial_number: string | null;
  service_type: string;
  reported_fault: string;
  accessories_included: string | null;
  status: string;
  priority: string;
  assigned_technician_id: number | null;
  assigned_at: string | null;
  device_passcode_provided: boolean;
  diagnostic_notes: string | null;
  created_at: string;
  customer: UserItem | null;
  assigned_technician: UserItem | null;
  intake: IntakeItem | null;
  status_histories: StatusHistoryItem[];
}

interface ServiceShowProps {
  job: ServiceJobDetail;
  technicians: UserItem[];
  statuses: string[];
}

export default function ServiceShow({ job, technicians, statuses }: ServiceShowProps) {
  const { flash } = usePage<any>().props;

  const { data: assignData, setData: setAssignData, post: postAssign, processing: assignProcessing } = useForm({
    assigned_technician_id: job.assigned_technician_id ? String(job.assigned_technician_id) : '',
  });

  const handleAssign = (e: React.FormEvent) => {
    e.preventDefault();
    postAssign(`/admin/services/${job.reference}/assign`);
  };

  return (
    <AdminLayout title={`Service ${job.reference}`}>
      <Head title={`Service ${job.reference} — ASATECHUB`} />

      <div style={{ maxWidth: '1000px', margin: '0 auto', paddingBottom: '48px' }}>
        <div style={{ marginBottom: '16px' }}>
          <Link href="/admin/services" style={{ color: 'var(--color-blue)', textDecoration: 'none', fontSize: '0.9rem' }}>
            ← Back to Services Workbench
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

        {/* Header Summary */}
        <div
          style={{
            background: 'var(--color-surface)',
            border: '1px solid var(--color-border)',
            borderRadius: 'var(--radius-lg)',
            padding: '24px',
            marginBottom: '24px',
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'flex-start',
            flexWrap: 'wrap',
            gap: '16px',
          }}
        >
          <div>
            <div style={{ display: 'flex', alignItems: 'center', gap: '10px', marginBottom: '6px' }}>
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
              Created on {new Date(job.created_at).toLocaleString()} • {job.service_type.replace('_', ' ').toUpperCase()}
            </p>
          </div>

          <div>
            {!job.intake && (
              <Link
                href={`/admin/services/create?reference=${job.reference}`}
                className="btn btn-n"
                style={{ backgroundColor: 'var(--color-blue)', color: '#FFFFFF', fontWeight: 600, minHeight: '40px' }}
              >
                Perform Physical Intake
              </Link>
            )}
          </div>
        </div>

        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(300px, 1fr))', gap: '20px', marginBottom: '24px' }}>
          {/* Customer Details Card */}
          <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '20px' }}>
            <h3 style={{ margin: '0 0 12px', color: 'var(--color-navy)', fontSize: '1.1rem' }}>Customer Profile</h3>
            <div style={{ display: 'flex', flexDirection: 'column', gap: '8px', fontSize: '0.9rem' }}>
              <div><strong>Name:</strong> {job.customer_name}</div>
              <div><strong>Phone:</strong> {job.customer_phone}</div>
              <div><strong>Email:</strong> {job.customer_email}</div>
              <div><strong>Account:</strong> {job.customer_id ? `Registered (User #${job.customer_id})` : 'Guest Customer'}</div>
            </div>
          </div>

          {/* Hardware Specifications Card */}
          <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '20px' }}>
            <h3 style={{ margin: '0 0 12px', color: 'var(--color-navy)', fontSize: '1.1rem' }}>Device Hardware</h3>
            <div style={{ display: 'flex', flexDirection: 'column', gap: '8px', fontSize: '0.9rem' }}>
              <div><strong>Category:</strong> {job.category.replace('_', ' ').toUpperCase()}</div>
              <div><strong>Model:</strong> {job.device_brand} {job.device_model}</div>
              <div><strong>Serial Number:</strong> {job.serial_number || 'None provided'}</div>
              <div><strong>Reported Fault:</strong> {job.reported_fault}</div>
              <div><strong>Accessories:</strong> {job.accessories_included || 'None'}</div>
            </div>
          </div>
        </div>

        {/* Technician Assignment Card */}
        <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '20px', marginBottom: '24px' }}>
          <h3 style={{ margin: '0 0 12px', color: 'var(--color-navy)', fontSize: '1.1rem' }}>Technician Bench Assignment</h3>
          <form onSubmit={handleAssign} style={{ display: 'flex', alignItems: 'center', gap: '12px', flexWrap: 'wrap' }}>
            <div style={{ flex: '1 1 240px' }}>
              <select
                className="input"
                style={{ width: '100%', minHeight: '44px' }}
                value={assignData.assigned_technician_id}
                onChange={(e) => setAssignData('assigned_technician_id', e.target.value)}
                required
              >
                <option value="">Select Technician...</option>
                {technicians.map((t) => (
                  <option key={t.id} value={t.id}>{t.name} ({t.email})</option>
                ))}
              </select>
            </div>
            <div>
              <button
                type="submit"
                disabled={assignProcessing}
                className="btn btn-n"
                style={{ backgroundColor: 'var(--color-navy)', color: '#FFFFFF', minHeight: '44px', fontWeight: 600 }}
              >
                {assignProcessing ? 'Assigning...' : job.assigned_technician ? 'Reassign Technician' : 'Assign to Bench'}
              </button>
            </div>
          </form>
          {job.assigned_technician && (
            <p style={{ margin: '8px 0 0', fontSize: '0.85rem', color: 'var(--color-muted)' }}>
              Currently assigned to <strong>{job.assigned_technician.name}</strong> on {new Date(job.assigned_at || '').toLocaleDateString()}.
            </p>
          )}
        </div>

        {/* Intake Custody & Consent Card (if completed) */}
        {job.intake && (
          <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '20px', marginBottom: '24px' }}>
            <h3 style={{ margin: '0 0 12px', color: 'var(--color-navy)', fontSize: '1.1rem' }}>
              Physical Intake Custody &amp; Legal Consent Snapshot
            </h3>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: '16px', fontSize: '0.9rem' }}>
              <div>
                <strong>Disclosed Fee:</strong> ₦{(job.intake.disclosed_fee_kobo / 100).toFixed(2)}
              </div>
              <div>
                <strong>Intake Staff:</strong> {job.intake.intake_staff?.name || 'Staff'}
              </div>
              <div>
                <strong>Consent Method:</strong> {job.intake.consent_method.replace(/_/g, ' ')}
              </div>
              <div>
                <strong>Acknowledged At:</strong> {new Date(job.intake.acknowledged_at).toLocaleString()}
              </div>
            </div>

            {job.intake.staff_attestation_note && (
              <div style={{ marginTop: '12px', background: 'var(--color-surface-alt)', padding: '10px 14px', borderRadius: 'var(--radius-sm)', fontSize: '0.85rem' }}>
                <strong>Staff Attestation:</strong> {job.intake.staff_attestation_note}
              </div>
            )}

            <div style={{ marginTop: '12px', fontSize: '0.85rem', color: 'var(--color-muted)' }}>
              <strong>Policy Snapshot:</strong> "{job.intake.policy_text_snapshot}"
            </div>

            {job.intake.physical_condition_notes && (
              <div style={{ marginTop: '12px' }}>
                <strong>Physical Condition Observed:</strong>
                <p style={{ margin: '4px 0 0', fontSize: '0.9rem' }}>{job.intake.physical_condition_notes}</p>
              </div>
            )}

            {/* Photos Gallery */}
            {job.intake.intake_photos && job.intake.intake_photos.length > 0 && (
              <div style={{ marginTop: '16px' }}>
                <strong>Intake Photographs ({job.intake.intake_photos.length}):</strong>
                <div className="service-photo-grid">
                  {job.intake.intake_photos.map((_, idx) => (
                    <a
                      key={idx}
                      href={`/admin/services/${job.reference}/photos/${idx}`}
                      target="_blank"
                      rel="noopener noreferrer"
                      style={{ textDecoration: 'none' }}
                    >
                      <img
                        src={`/admin/services/${job.reference}/photos/${idx}`}
                        alt={`Intake Photo ${idx + 1}`}
                        className="service-photo-thumb"
                      />
                    </a>
                  ))}
                </div>
              </div>
            )}
          </div>
        )}

        {/* Append-Only Status Timeline */}
        <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '20px' }}>
          <h3 style={{ margin: '0 0 16px', color: 'var(--color-navy)', fontSize: '1.1rem' }}>
            Operational Timeline &amp; Status Logs
          </h3>
          <div className="service-timeline">
            {job.status_histories.map((hist, idx) => (
              <div key={hist.id} className={`service-timeline-item ${idx === job.status_histories.length - 1 ? 'active' : ''}`}>
                <div className="service-timeline-item-title">
                  {hist.to_status.replace('_', ' ').toUpperCase()}
                  {hist.from_status && <span style={{ color: 'var(--color-muted)', fontWeight: 400 }}> (from {hist.from_status.replace('_', ' ')})</span>}
                </div>
                <div className="service-timeline-item-date">
                  {new Date(hist.created_at).toLocaleString()} {hist.author && `• by ${hist.author.name}`}
                </div>
                {hist.customer_note && (
                  <div className="service-timeline-item-note">
                    <strong>Customer Note:</strong> {hist.customer_note}
                  </div>
                )}
                {hist.internal_note && (
                  <div style={{ fontSize: '0.85rem', color: '#6D28D9', background: '#F5F3FF', padding: '6px 10px', borderRadius: '4px', marginTop: '4px' }}>
                    <strong>Internal Staff Note:</strong> {hist.internal_note}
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
