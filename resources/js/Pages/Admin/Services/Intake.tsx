import React, { useState } from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface ExistingJob {
  id: number;
  reference: string;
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
}

interface ServiceIntakeProps {
  existingJob: ExistingJob | null;
  categories: string[];
  serviceTypes: string[];
  diagnosisFeeKobo: number | null;
  diagnosisFeeNaira: string | null;
  policyTextPreview: string | null;
}

export default function ServiceIntake({
  existingJob,
  categories,
  serviceTypes,
  diagnosisFeeKobo,
  diagnosisFeeNaira,
  policyTextPreview,
}: ServiceIntakeProps) {
  const isFeeConfigured = diagnosisFeeKobo !== null && diagnosisFeeKobo > 0;

  const { data, setData, post, processing, errors } = useForm<{
    service_job_id: number | null;
    reference: string;
    customer_name: string;
    customer_email: string;
    customer_phone: string;
    category: string;
    device_brand: string;
    device_model: string;
    serial_number: string;
    service_type: string;
    reported_fault: string;
    accessories_included: string;
    physical_condition_notes: string;
    accessories_verified: string;
    photos: File[];
    consent_method: string;
    staff_attestation_note: string;
    device_passcode_provided: boolean;
    priority: string;
  }>({
    service_job_id: existingJob?.id || null,
    reference: existingJob?.reference || '',
    customer_name: existingJob?.customer_name || '',
    customer_email: existingJob?.customer_email || '',
    customer_phone: existingJob?.customer_phone || '',
    category: existingJob?.category || 'laptops',
    device_brand: existingJob?.device_brand || '',
    device_model: existingJob?.device_model || '',
    serial_number: existingJob?.serial_number || '',
    service_type: existingJob?.service_type || 'repair',
    reported_fault: existingJob?.reported_fault || '',
    accessories_included: existingJob?.accessories_included || '',
    physical_condition_notes: '',
    accessories_verified: existingJob?.accessories_included || '',
    photos: [],
    consent_method: 'in_person_digital_counter_tick',
    staff_attestation_note: '',
    device_passcode_provided: false,
    priority: 'standard',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/admin/services/intake');
  };

  return (
    <AdminLayout title="Physical Counter Intake">
      <Head title="Physical Counter Intake — ASATECHUB" />

      <div style={{ maxWidth: '900px', margin: '0 auto', paddingBottom: '48px' }}>
        <div style={{ marginBottom: '16px' }}>
          <Link href="/admin/services" style={{ color: 'var(--color-blue)', textDecoration: 'none', fontSize: '0.9rem' }}>
            ← Back to Services Workbench
          </Link>
        </div>

        <div style={{ background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-lg)', padding: '32px' }}>
          <h1 style={{ color: 'var(--color-navy)', margin: '0 0 8px', fontSize: '1.6rem' }}>
            Physical Counter Intake &amp; Consent Capture
          </h1>
          <p style={{ color: 'var(--color-muted)', margin: '0 0 24px', fontSize: '0.95rem' }}>
            Inspect incoming device hardware, record physical custody evidence, capture private photos, and record an immutable legal consent snapshot.
          </p>

          {/* Fail-Closed Banner */}
          {!isFeeConfigured ? (
            <div className="service-intake-consent-box is-fail-closed" style={{ marginBottom: '24px' }}>
              <h3 style={{ margin: '0 0 8px', color: '#991B1B' }}>⚠️ FAIL-CLOSED BLOCKED: Diagnosis Fee Unconfigured</h3>
              <p style={{ margin: 0, fontSize: '0.9rem' }}>
                The Business Owner has not configured the technical diagnosis fee (<code>service_diagnosis_fee_kobo</code>) in Launch Setup. Under DEC-02 governance rules, chargeable physical intake cannot proceed without an authoritative fee setting. Please configure the setting before proceeding.
              </p>
            </div>
          ) : (
            <div
              style={{
                background: '#F0FDF4',
                border: '1px solid #BBF7D0',
                borderRadius: 'var(--radius-sm)',
                padding: '12px 16px',
                marginBottom: '24px',
                fontSize: '0.9rem',
                color: '#15803D',
              }}
            >
              ✓ DEC-02 Diagnosis Policy Active: Disclosed fee is <strong>₦{diagnosisFeeNaira}</strong> (100% credited toward repair upon estimate approval).
            </div>
          )}

          <form onSubmit={handleSubmit}>
            {/* If checking in from online booking */}
            {existingJob ? (
              <div style={{ background: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '16px', marginBottom: '24px' }}>
                <span style={{ fontSize: '0.75rem', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>
                  ONLINE BOOKING FOUND
                </span>
                <h3 style={{ margin: '4px 0 8px', color: 'var(--color-navy)' }}>
                  {existingJob.reference} — {existingJob.customer_name}
                </h3>
                <p style={{ margin: 0, fontSize: '0.9rem' }}>
                  <strong>Device:</strong> {existingJob.device_brand} {existingJob.device_model} ({existingJob.category}) • <strong>Fault:</strong> {existingJob.reported_fault}
                </p>
              </div>
            ) : (
              /* Walk-in Customer Form */
              <div style={{ marginBottom: '24px' }}>
                <h3 style={{ color: 'var(--color-navy)', fontSize: '1.1rem', marginBottom: '12px' }}>
                  1. Walk-in Customer &amp; Equipment Registration
                </h3>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: '16px' }}>
                  <div>
                    <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Customer Name *</label>
                    <input
                      type="text"
                      className="input"
                      style={{ width: '100%' }}
                      value={data.customer_name}
                      onChange={(e) => setData('customer_name', e.target.value)}
                      required
                    />
                    {errors.customer_name && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem' }}>{errors.customer_name}</p>}
                  </div>

                  <div>
                    <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Customer Phone *</label>
                    <input
                      type="tel"
                      className="input"
                      style={{ width: '100%' }}
                      value={data.customer_phone}
                      onChange={(e) => setData('customer_phone', e.target.value)}
                      required
                    />
                    {errors.customer_phone && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem' }}>{errors.customer_phone}</p>}
                  </div>

                  <div>
                    <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Customer Email *</label>
                    <input
                      type="email"
                      className="input"
                      style={{ width: '100%' }}
                      value={data.customer_email}
                      onChange={(e) => setData('customer_email', e.target.value)}
                      required
                    />
                    {errors.customer_email && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem' }}>{errors.customer_email}</p>}
                  </div>

                  <div>
                    <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Hardware Category *</label>
                    <select
                      className="input"
                      style={{ width: '100%' }}
                      value={data.category}
                      onChange={(e) => setData('category', e.target.value)}
                    >
                      {categories.map((c) => (
                        <option key={c} value={c}>{c.replace('_', ' ').toUpperCase()}</option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Device Brand *</label>
                    <input
                      type="text"
                      className="input"
                      style={{ width: '100%' }}
                      placeholder="e.g. Dell, HP, Epson"
                      value={data.device_brand}
                      onChange={(e) => setData('device_brand', e.target.value)}
                      required
                    />
                  </div>

                  <div>
                    <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Device Model *</label>
                    <input
                      type="text"
                      className="input"
                      style={{ width: '100%' }}
                      placeholder="e.g. Latitude 5420"
                      value={data.device_model}
                      onChange={(e) => setData('device_model', e.target.value)}
                      required
                    />
                  </div>
                </div>

                <div style={{ marginTop: '12px' }}>
                  <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Reported Problem / Fault *</label>
                  <textarea
                    className="input"
                    rows={3}
                    style={{ width: '100%' }}
                    value={data.reported_fault}
                    onChange={(e) => setData('reported_fault', e.target.value)}
                    required
                  />
                </div>
              </div>
            )}

            {/* 2. Physical Inspection & Custody Checklist */}
            <h3 style={{ color: 'var(--color-navy)', fontSize: '1.1rem', marginBottom: '12px', borderTop: '1px solid var(--color-border)', paddingTop: '20px' }}>
              2. Physical Condition &amp; Custody Evidence
            </h3>

            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: '16px' }}>
              <div>
                <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Device Serial Number</label>
                <input
                  type="text"
                  className="input"
                  style={{ width: '100%' }}
                  placeholder="Record serial number from chassis"
                  value={data.serial_number}
                  onChange={(e) => setData('serial_number', e.target.value)}
                />
              </div>

              <div>
                <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>Priority Level</label>
                <select
                  className="input"
                  style={{ width: '100%' }}
                  value={data.priority}
                  onChange={(e) => setData('priority', e.target.value)}
                >
                  <option value="standard">Standard Bench Queue</option>
                  <option value="urgent">Urgent / Critical ICT Need</option>
                </select>
              </div>
            </div>

            <div style={{ marginTop: '16px' }}>
              <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>
                Physical Condition Notes (Scratches, Dents, Cracks, Missing Screws, Liquid Signs)
              </label>
              <textarea
                className="input"
                rows={3}
                style={{ width: '100%' }}
                placeholder="Record exact physical condition observed at the counter with the customer present."
                value={data.physical_condition_notes}
                onChange={(e) => setData('physical_condition_notes', e.target.value)}
              />
            </div>

            <div style={{ marginTop: '16px' }}>
              <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>
                Accessories Physically Handed In (Charger, Cable, Bag, Adapter)
              </label>
              <input
                type="text"
                className="input"
                style={{ width: '100%' }}
                placeholder="e.g. Original HP 65W AC Adapter + Power Cord"
                value={data.accessories_verified}
                onChange={(e) => setData('accessories_verified', e.target.value)}
              />
            </div>

            <div style={{ marginTop: '16px' }}>
              <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>
                Private Intake Photographs (Up to 10 photos of device chassis, screen, ports)
              </label>
              <input
                type="file"
                multiple
                accept="image/jpeg,image/png,image/webp"
                className="input"
                style={{ width: '100%' }}
                onChange={(e) => {
                  if (e.target.files) {
                    setData('photos', Array.from(e.target.files));
                  }
                }}
              />
              <p style={{ color: 'var(--color-muted)', fontSize: '0.75rem', marginTop: '4px' }}>
                Stored in isolated private storage. Accessible only to authorized staff and assigned technicians.
              </p>
            </div>

            {/* Safe Passcode Procedure Checklist */}
            <div style={{ marginTop: '20px', padding: '16px', background: 'var(--color-surface-alt)', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}>
              <label style={{ display: 'flex', alignItems: 'flex-start', gap: '10px', cursor: 'pointer' }}>
                <input
                  type="checkbox"
                  style={{ marginTop: '3px', width: '18px', height: '18px' }}
                  checked={data.device_passcode_provided}
                  onChange={(e) => setData('device_passcode_provided', e.target.checked)}
                />
                <span style={{ fontSize: '0.9rem', color: 'var(--color-ink)' }}>
                  <strong>Diagnostic Access Authorized:</strong> Customer demonstrated fault in-person or authorized hardware testing via external boot media.
                  <span style={{ display: 'block', color: 'var(--color-muted)', fontSize: '0.8rem', marginTop: '4px' }}>
                    Zero Paper Slips Policy: Staff must NEVER solicit, write down, or store master passwords on paper or in notes.
                  </span>
                </span>
              </label>
            </div>

            {/* 3. DEC-02 Legal Consent Snapshot */}
            <h3 style={{ color: 'var(--color-navy)', fontSize: '1.1rem', marginTop: '24px', marginBottom: '12px', borderTop: '1px solid var(--color-border)', paddingTop: '20px' }}>
              3. Statutory Legal Consent &amp; Diagnosis Fee Snapshot
            </h3>

            <div className="service-intake-consent-box">
              <h4 style={{ margin: '0 0 8px', color: 'var(--color-navy)' }}>
                Immutable Policy Snapshot Preview (DEC-02)
              </h4>
              <p style={{ margin: '0 0 16px', fontSize: '0.85rem', color: 'var(--color-ink)', fontStyle: 'italic', background: '#FFFFFF', padding: '12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}>
                "{policyTextPreview || 'Awaiting policy configuration...'}"
              </p>

              <div>
                <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '8px' }}>
                  Method of Customer Consent <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <div style={{ display: 'flex', flexDirection: 'column', gap: '8px' }}>
                  <label style={{ display: 'flex', alignItems: 'center', gap: '8px', cursor: 'pointer' }}>
                    <input
                      type="radio"
                      name="consent_method"
                      value="in_person_digital_counter_tick"
                      checked={data.consent_method === 'in_person_digital_counter_tick'}
                      onChange={(e) => setData('consent_method', e.target.value)}
                    />
                    <span>Customer digitally acknowledged terms at counter screen</span>
                  </label>
                  <label style={{ display: 'flex', alignItems: 'center', gap: '8px', cursor: 'pointer' }}>
                    <input
                      type="radio"
                      name="consent_method"
                      value="in_person_verbal_staff_recorded"
                      checked={data.consent_method === 'in_person_verbal_staff_recorded'}
                      onChange={(e) => setData('consent_method', e.target.value)}
                    />
                    <span>Customer verbally agreed to terms in-person (Staff attestation required)</span>
                  </label>
                </div>
              </div>

              {data.consent_method === 'in_person_verbal_staff_recorded' && (
                <div style={{ marginTop: '16px' }}>
                  <label style={{ display: 'block', fontWeight: 600, fontSize: '0.85rem', marginBottom: '4px' }}>
                    Staff Attestation Note <span style={{ color: 'var(--color-danger)' }}>*</span>
                  </label>
                  <input
                    type="text"
                    className="input"
                    style={{ width: '100%' }}
                    placeholder="e.g. Terms read aloud to customer, fee acknowledged verbally at desk."
                    value={data.staff_attestation_note}
                    onChange={(e) => setData('staff_attestation_note', e.target.value)}
                    required
                  />
                  {errors.staff_attestation_note && (
                    <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>
                      {errors.staff_attestation_note}
                    </p>
                  )}
                </div>
              )}
            </div>

            <div style={{ marginTop: '32px' }}>
              <button
                type="submit"
                disabled={processing || !isFeeConfigured}
                className="btn btn-n"
                style={{
                  width: '100%',
                  minHeight: '48px',
                  fontSize: '1rem',
                  fontWeight: 700,
                  backgroundColor: isFeeConfigured ? 'var(--color-blue)' : '#94A3B8',
                  color: '#FFFFFF',
                  cursor: isFeeConfigured ? 'pointer' : 'not-allowed',
                }}
              >
                {processing ? 'Processing Intake...' : 'Complete Physical Intake & Snapshot Consent'}
              </button>
            </div>
          </form>
        </div>
      </div>
    </AdminLayout>
  );
}
