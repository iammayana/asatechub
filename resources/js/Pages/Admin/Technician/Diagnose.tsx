import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TechnicianDiagnosisForm from './Partials/TechnicianDiagnosisForm';
import TechnicianEstimateBuilder from './Partials/TechnicianEstimateBuilder';

interface Props {
  job: {
    id: number;
    reference: string;
    status: string;
    priority: string;
    device_brand: string;
    device_model: string;
    reported_fault: string;
    customer: {
      name: string;
      email: string;
      phone: string;
    };
    intake?: {
      disclosed_fee_kobo: number;
      physical_condition_notes: string | null;
      accessories_verified: string | null;
    };
    diagnosis?: {
      internal_bench_notes: string;
      customer_summary: string;
      diagnostic_status: string;
    } | null;
    estimates: Array<{
      id: number;
      version: number;
      estimate_type: string;
      status: string;
      parts_subtotal_kobo: number;
      labour_subtotal_kobo: number;
      total_payable_kobo: number;
      created_at: string;
      items: Array<{
        id: number;
        item_type: string;
        description: string;
        quantity: number;
        unit_price_kobo: number;
        total_price_kobo: number;
      }>;
    }>;
  };
  diagnosticStatuses: string[];
}

export default function Diagnose({ job, diagnosticStatuses }: Props) {
  const initialEstimateApproved = (job.estimates || []).some((e) => e.version === 1 && e.status === 'approved');

  return (
    <AdminLayout>
      <Head title={`Diagnose & Estimate — ${job.reference}`} />

      <div className="diagnose-page-container">
        {/* Breadcrumb Navigation */}
        <div style={{ marginBottom: '16px', fontSize: '14px', color: 'var(--color-muted)' }}>
          <Link href="/admin/technician/jobs" style={{ color: 'var(--color-blue)', textDecoration: 'none' }}>
            ← Back to Assigned Jobs
          </Link>
          <span style={{ margin: '0 8px' }}>/</span>
          <span>{job.reference}</span>
          <span style={{ margin: '0 8px' }}>/</span>
          <span style={{ color: 'var(--color-ink)', fontWeight: 600 }}>Diagnostic Workbench</span>
        </div>

        {/* Device & Custody Overview Card */}
        <div className="diagnose-overview-card">
          <div>
            <h2 style={{ margin: '0 0 6px', fontSize: '20px', color: 'var(--color-navy)' }}>
              {job.device_brand} {job.device_model}
            </h2>
            <p style={{ margin: 0, fontSize: '14px', color: 'var(--color-muted)' }}>
              Reference: <strong style={{ color: 'var(--color-ink)' }}>{job.reference}</strong> • Customer: <strong style={{ color: 'var(--color-ink)' }}>{job.customer?.name || (job as any).customer_name}</strong> ({job.customer?.phone || (job as any).customer_phone})
            </p>
          </div>
          <div style={{ display: 'flex', alignItems: 'center', gap: '10px' }}>
            <span style={{ display: 'inline-block', padding: '6px 12px', borderRadius: '20px', fontSize: '13px', fontWeight: 600, backgroundColor: '#EFF6FF', color: '#1E40AF' }}>
              Status: {job.status.replace(/_/g, ' ').toUpperCase()}
            </span>
            <span style={{ display: 'inline-block', padding: '6px 12px', borderRadius: '20px', fontSize: '13px', fontWeight: 600, backgroundColor: job.priority === 'urgent' ? '#FEF2F2' : '#F1F5F9', color: job.priority === 'urgent' ? '#991B1B' : '#475569' }}>
              Priority: {job.priority.toUpperCase()}
            </span>
          </div>
        </div>

        {/* Reported Problem & Physical Intake Snapshot */}
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(300px, 1fr))', gap: '16px', marginBottom: '24px' }}>
          <div style={{ backgroundColor: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '8px', padding: '14px' }}>
            <strong style={{ display: 'block', fontSize: '12px', color: 'var(--color-muted)', marginBottom: '4px' }}>REPORTED FAULT / COMPLAINT</strong>
            <p style={{ margin: 0, fontSize: '14px', color: 'var(--color-ink)' }}>{job.reported_fault}</p>
          </div>
          <div style={{ backgroundColor: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '8px', padding: '14px' }}>
            <strong style={{ display: 'block', fontSize: '12px', color: 'var(--color-muted)', marginBottom: '4px' }}>PHYSICAL CUSTODY & ACCESSORIES</strong>
            <p style={{ margin: 0, fontSize: '14px', color: 'var(--color-ink)' }}>
              Condition: {job.intake?.physical_condition_notes || 'No physical defects noted.'} | Accessories: {job.intake?.accessories_verified || 'None'}
            </p>
          </div>
        </div>

        {/* Main Diagnostic & Estimate Split Grid */}
        <div className="diagnose-grid">
          <div>
            <TechnicianDiagnosisForm
              job={job}
              diagnosis={job.diagnosis || null}
              diagnosticStatuses={diagnosticStatuses}
            />
          </div>

          <div>
            <TechnicianEstimateBuilder
              job={job}
              disclosedFeeKobo={job.intake?.disclosed_fee_kobo || 0}
              initialEstimateApproved={initialEstimateApproved}
            />
          </div>
        </div>

        {/* Historical Estimates Table */}
        {job.estimates.length > 0 && (
          <div style={{ marginTop: '32px', backgroundColor: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: '12px', padding: '20px' }}>
            <h3 style={{ margin: '0 0 16px', fontSize: '18px', color: 'var(--color-navy)' }}>Quotation Version History</h3>
            <div style={{ overflowX: 'auto' }}>
              <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: '14px' }}>
                <thead>
                  <tr style={{ backgroundColor: 'var(--color-surface-alt)', textAlign: 'left', borderBottom: '1px solid var(--color-border)' }}>
                    <th style={{ padding: '10px 12px' }}>Version</th>
                    <th style={{ padding: '10px 12px' }}>Type</th>
                    <th style={{ padding: '10px 12px' }}>Status</th>
                    <th style={{ padding: '10px 12px' }}>Parts</th>
                    <th style={{ padding: '10px 12px' }}>Labour</th>
                    <th style={{ padding: '10px 12px' }}>Total Payable</th>
                    <th style={{ padding: '10px 12px' }}>Created</th>
                  </tr>
                </thead>
                <tbody>
                  {job.estimates.map((est) => (
                    <tr key={est.id} style={{ borderBottom: '1px solid var(--color-border)' }}>
                      <td style={{ padding: '10px 12px', fontWeight: 600 }}>v{est.version}</td>
                      <td style={{ padding: '10px 12px' }}>{est.estimate_type.toUpperCase()}</td>
                      <td style={{ padding: '10px 12px' }}>
                        <span style={{
                          display: 'inline-block',
                          padding: '2px 8px',
                          borderRadius: '12px',
                          fontSize: '12px',
                          fontWeight: 600,
                          backgroundColor: est.status === 'approved' ? '#DCFCE7' : est.status === 'declined' ? '#FEE2E2' : '#FEF3C7',
                          color: est.status === 'approved' ? '#15803D' : est.status === 'declined' ? '#B91C1C' : '#92400E',
                        }}>
                          {est.status.toUpperCase()}
                        </span>
                      </td>
                      <td style={{ padding: '10px 12px' }}>₦{(est.parts_subtotal_kobo / 100).toLocaleString()}</td>
                      <td style={{ padding: '10px 12px' }}>₦{(est.labour_subtotal_kobo / 100).toLocaleString()}</td>
                      <td style={{ padding: '10px 12px', fontWeight: 700, color: 'var(--color-blue)' }}>₦{(est.total_payable_kobo / 100).toLocaleString()}</td>
                      <td style={{ padding: '10px 12px', color: 'var(--color-muted)' }}>{new Date(est.created_at).toLocaleDateString()}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}
      </div>
    </AdminLayout>
  );
}
