import React from 'react';
import { useForm } from '@inertiajs/react';

interface Props {
  job: {
    reference: string;
    status: string;
  };
  diagnosis: {
    internal_bench_notes?: string;
    customer_summary?: string;
    diagnostic_status?: string;
  } | null;
  diagnosticStatuses: string[];
}

export default function TechnicianDiagnosisForm({ job, diagnosis, diagnosticStatuses }: Props) {
  const { data, setData, post, processing, errors } = useForm({
    internal_bench_notes: diagnosis?.internal_bench_notes || '',
    customer_summary: diagnosis?.customer_summary || '',
    diagnostic_status: diagnosis?.diagnostic_status || 'in_progress',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(`/admin/technician/jobs/${job.reference}/findings`);
  };

  const handleStartDiagnosis = () => {
    post(`/admin/technician/jobs/${job.reference}/diagnose/start`);
  };

  return (
    <div className="bench-notes-card">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '8px', marginBottom: '16px' }}>
        <h3 style={{ margin: 0, fontSize: '18px', color: 'var(--color-navy)' }}>Diagnostic Examination & Findings</h3>
        {job.status === 'received' && (
          <button
            type="button"
            onClick={handleStartDiagnosis}
            disabled={processing}
            className="btn btn-primary"
            style={{ minHeight: '38px', padding: '6px 14px', fontSize: '13px' }}
          >
            Start Diagnosis
          </button>
        )}
      </div>

      <form onSubmit={handleSubmit}>
        <div style={{ marginBottom: '16px' }}>
          <label style={{ display: 'block', fontWeight: 600, fontSize: '13px', marginBottom: '6px', color: 'var(--color-ink)' }}>
            Diagnostic Status
          </label>
          <select
            value={data.diagnostic_status}
            onChange={(e) => setData('diagnostic_status', e.target.value)}
            style={{ width: '100%', padding: '8px 12px', border: '1px solid var(--color-border)', borderRadius: '6px' }}
          >
            <option value="in_progress">In Progress (Active Bench Testing)</option>
            <option value="completed">Completed (Fault Identified, Ready for Estimate)</option>
            <option value="unrepairable">Unrepairable (Catastrophic Fault / No-Fix Default)</option>
          </select>
          {errors.diagnostic_status && <p style={{ color: 'var(--color-danger)', fontSize: '12px', margin: '4px 0 0' }}>{errors.diagnostic_status}</p>}
        </div>

        <div style={{ marginBottom: '16px' }}>
          <div className="bench-private-notice">
            <span>🔒</span>
            <span><strong>Private Internal Bench Notes:</strong> Schematic measurements, voltage rails, component markings, internal logs. Strictly private to technicians and staff; never shown to customers.</span>
          </div>
          <textarea
            rows={4}
            value={data.internal_bench_notes}
            onChange={(e) => setData('internal_bench_notes', e.target.value)}
            placeholder="Record technical measurements, component part numbers, oscilloscope traces, motherboard markings..."
            style={{ width: '100%', padding: '10px 12px', border: '1px solid var(--color-border)', borderRadius: '6px', fontSize: '14px', boxSizing: 'border-box' }}
          />
          {errors.internal_bench_notes && <p style={{ color: 'var(--color-danger)', fontSize: '12px', margin: '4px 0 0' }}>{errors.internal_bench_notes}</p>}
        </div>

        <div style={{ marginBottom: '20px' }}>
          <div className="customer-summary-notice">
            <span>📢</span>
            <span><strong>Customer-Facing Diagnostic Summary:</strong> Clear, professional explanation of the diagnosed malfunction. Rendered directly on customer tracking portal and quotation documents.</span>
          </div>
          <textarea
            rows={3}
            value={data.customer_summary}
            onChange={(e) => setData('customer_summary', e.target.value)}
            placeholder="Describe the identified issue and required resolution in professional, plain terms for the customer..."
            style={{ width: '100%', padding: '10px 12px', border: '1px solid var(--color-border)', borderRadius: '6px', fontSize: '14px', boxSizing: 'border-box' }}
          />
          {errors.customer_summary && <p style={{ color: 'var(--color-danger)', fontSize: '12px', margin: '4px 0 0' }}>{errors.customer_summary}</p>}
        </div>

        <div style={{ textAlign: 'right' }}>
          <button
            type="submit"
            disabled={processing}
            className="btn btn-primary"
            style={{ minHeight: '44px', padding: '10px 24px', fontWeight: 600 }}
          >
            {processing ? 'Saving Findings...' : 'Save Diagnostic Findings'}
          </button>
        </div>
      </form>
    </div>
  );
}
