import React, { useState } from 'react';
import { Head, useForm, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';

interface EvidenceItem {
  id: number;
  service_job_id: number;
  file_name: string;
  transfer_reference: string | null;
  amount_declared_kobo: number | null;
  customer_notes: string | null;
  created_at: string;
  job: {
    id: number;
    reference: string;
    device_brand: string;
    device_model: string;
    customer_name: string;
    customer_phone: string;
    current_estimate?: {
      total_kobo: number;
    } | null;
  };
}

interface ConfiguredBank {
  bank_name: string;
  account_name: string;
  account_number: string;
}

interface Props {
  pendingEvidence: {
    data: EvidenceItem[];
    links: any[];
  };
  configuredBank: ConfiguredBank;
  currentTab: string;
}

export default function VerificationQueue({ pendingEvidence, configuredBank, currentTab }: Props) {
  const { flash } = usePage<any>().props;

  const [selectedEvidence, setSelectedEvidence] = useState<EvidenceItem | null>(null);
  const [rejectingEvidence, setRejectingEvidence] = useState<EvidenceItem | null>(null);

  // Verification Form
  const {
    data: verifyData,
    setData: setVerifyData,
    post: postVerify,
    processing: verifyProcessing,
    errors: verifyErrors,
    reset: resetVerify,
  } = useForm({
    staff_attestation: false,
    receiving_bank_name: configuredBank.bank_name || '',
    receiving_account_number: configuredBank.account_number || '',
    bank_transaction_id: '',
    verified_amount_kobo: 0,
    staff_note: '',
    payment_evidence_id: null as number | null,
  });

  // Rejection Form
  const {
    data: rejectData,
    setData: setRejectData,
    post: postReject,
    processing: rejectProcessing,
    errors: rejectErrors,
    reset: resetReject,
  } = useForm({
    rejection_reason: 'transfer_not_found',
    staff_rejection_note: '',
  });

  const openVerifyModal = (item: EvidenceItem) => {
    setSelectedEvidence(item);
    setVerifyData({
      staff_attestation: false,
      receiving_bank_name: configuredBank.bank_name || '',
      receiving_account_number: configuredBank.account_number || '',
      bank_transaction_id: item.transfer_reference || '',
      verified_amount_kobo: item.amount_declared_kobo || item.job.current_estimate?.total_kobo || 0,
      staff_note: '',
      payment_evidence_id: item.id,
    });
  };

  const handleVerifySubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedEvidence) return;

    postVerify(`/admin/services/${selectedEvidence.job.id}/verify-payment`, {
      onSuccess: () => {
        setSelectedEvidence(null);
        resetVerify();
      },
    });
  };

  const handleRejectSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!rejectingEvidence) return;

    postReject(`/admin/services/${rejectingEvidence.job.id}/evidence/${rejectingEvidence.id}/reject`, {
      onSuccess: () => {
        setRejectingEvidence(null);
        resetReject();
      },
    });
  };

  const formatNaira = (kobo: number) => {
    return '₦' + (kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  return (
    <AdminLayout>
      <Head title="Service Payments Verification Queue | ASATECHUB Admin" />

      <AdminPageHeader
        title="Service Payments Workbench"
        subtitle="Independent staff bank transfer verification and financial audit ledger"
      />

      {/* Flash Messages */}
      {flash?.success && (
        <div style={{ marginBottom: '1.25rem', padding: '1rem', background: '#DCFCE7', border: '1px solid #16A34A', borderRadius: '8px', color: '#166534' }}>
          {flash.success}
        </div>
      )}

      {/* Tabs */}
      <div className="sp-admin-tabs">
        <Link href="/admin/services/payments?tab=queue" className={`sp-tab-btn ${currentTab === 'queue' ? 'active' : ''}`}>
          Verification Queue ({pendingEvidence.data.length})
        </Link>
        <Link href="/admin/services/payments?tab=ledger" className={`sp-tab-btn ${currentTab === 'ledger' ? 'active' : ''}`}>
          Verified Payment Ledger
        </Link>
        <Link href="/admin/services/payments?tab=excess" className={`sp-tab-btn ${currentTab === 'excess' ? 'active' : ''}`}>
          Excess & Refund Obligations
        </Link>
      </div>

      {/* Queue Table */}
      <div className="card" style={{ background: '#FFFFFF', border: '1px solid var(--color-border)', borderRadius: '12px', padding: '1.5rem', overflowX: 'auto' }}>
        <table className="sp-table">
          <thead>
            <tr>
              <th>Job Reference</th>
              <th>Customer</th>
              <th>Device</th>
              <th>Declared Amount</th>
              <th>Declared Ref</th>
              <th>Uploaded</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            {pendingEvidence.data.length === 0 ? (
              <tr>
                <td colSpan={7} style={{ textAlign: 'center', padding: '3rem 1rem', color: 'var(--color-muted)' }}>
                  No pending payment evidence in queue. All service transfers verified.
                </td>
              </tr>
            ) : (
              pendingEvidence.data.map((item) => (
                <tr key={item.id}>
                  <td>
                    <Link href={`/admin/services/${item.job.reference}`} style={{ fontWeight: 700, color: 'var(--color-blue)', textDecoration: 'none' }}>
                      {item.job.reference}
                    </Link>
                  </td>
                  <td>
                    <div style={{ fontWeight: 600 }}>{item.job.customer_name}</div>
                    <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>{item.job.customer_phone}</div>
                  </td>
                  <td>{item.job.device_brand} {item.job.device_model}</td>
                  <td style={{ fontWeight: 700 }}>
                    {item.amount_declared_kobo ? formatNaira(item.amount_declared_kobo) : 'Unspecified'}
                  </td>
                  <td>{item.transfer_reference || 'N/A'}</td>
                  <td style={{ fontSize: '0.8125rem', color: 'var(--color-muted)' }}>
                    {new Date(item.created_at).toLocaleString('en-GB')}
                  </td>
                  <td>
                    <div style={{ display: 'flex', gap: '0.5rem' }}>
                      <a
                        href={`/admin/services/${item.job.id}/payments/${item.id}/evidence`}
                        target="_blank"
                        rel="noreferrer"
                        className="btn"
                        style={{ padding: '0.375rem 0.625rem', background: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '6px', fontSize: '0.75rem', textDecoration: 'none', color: 'var(--color-ink)' }}
                      >
                        View File
                      </a>
                      <button
                        type="button"
                        onClick={() => openVerifyModal(item)}
                        className="btn"
                        style={{ padding: '0.375rem 0.75rem', background: 'var(--color-blue)', color: '#FFFFFF', border: 'none', borderRadius: '6px', fontSize: '0.75rem', fontWeight: 600, cursor: 'pointer' }}
                      >
                        Verify
                      </button>
                      <button
                        type="button"
                        onClick={() => setRejectingEvidence(item)}
                        className="btn"
                        style={{ padding: '0.375rem 0.625rem', background: '#FEE2E2', color: '#991B1B', border: 'none', borderRadius: '6px', fontSize: '0.75rem', fontWeight: 600, cursor: 'pointer' }}
                      >
                        Reject
                      </button>
                    </div>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      {/* Verify Modal */}
      {selectedEvidence && (
        <div style={{ position: 'fixed', inset: 0, background: 'rgba(15, 23, 42, 0.6)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 100, padding: '1rem' }}>
          <div style={{ background: '#FFFFFF', borderRadius: '12px', width: '100%', maxWidth: '520px', padding: '1.75rem', maxHeight: '90vh', overflowY: 'auto' }}>
            <h2 style={{ margin: '0 0 0.5rem', fontSize: '1.25rem', fontWeight: 700 }}>
              Verify Bank Payment ({selectedEvidence.job.reference})
            </h2>
            <p style={{ margin: '0 0 1.25rem', fontSize: '0.875rem', color: 'var(--color-muted)' }}>
              Independently verify funds in official bank statements before approving.
            </p>

            <form onSubmit={handleVerifySubmit}>
              <div className="sp-attestation-banner">
                <label className="sp-attestation-checkbox">
                  <input
                    type="checkbox"
                    checked={verifyData.staff_attestation}
                    onChange={(e) => setVerifyData('staff_attestation', e.target.checked)}
                    required
                  />
                  <span>
                    I attest that I have independently inspected the official receiving bank portal or statement and confirmed the arrival of these funds.
                  </span>
                </label>
                {verifyErrors.staff_attestation && (
                  <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>
                    {verifyErrors.staff_attestation}
                  </div>
                )}
              </div>

              <div className="sp-form-group">
                <label className="sp-form-label">Receiving Bank</label>
                <input
                  type="text"
                  className="sp-form-input"
                  value={verifyData.receiving_bank_name}
                  onChange={(e) => setVerifyData('receiving_bank_name', e.target.value)}
                  required
                />
              </div>

              <div className="sp-form-group">
                <label className="sp-form-label">Receiving Account Number</label>
                <input
                  type="text"
                  className="sp-form-input"
                  value={verifyData.receiving_account_number}
                  onChange={(e) => setVerifyData('receiving_account_number', e.target.value)}
                  required
                />
              </div>

              <div className="sp-form-group">
                <label className="sp-form-label">
                  Official Bank Transaction ID <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <input
                  type="text"
                  className="sp-form-input"
                  value={verifyData.bank_transaction_id}
                  onChange={(e) => setVerifyData('bank_transaction_id', e.target.value)}
                  placeholder="e.g. FT26111701 or Session ID"
                  required
                />
                {verifyErrors.bank_transaction_id && (
                  <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>
                    {verifyErrors.bank_transaction_id}
                  </div>
                )}
              </div>

              <div className="sp-form-group">
                <label className="sp-form-label">
                  Verified Amount in Kobo <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <input
                  type="number"
                  className="sp-form-input"
                  value={verifyData.verified_amount_kobo}
                  onChange={(e) => setVerifyData('verified_amount_kobo', parseInt(e.target.value) || 0)}
                  required
                />
                <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)', marginTop: '0.25rem' }}>
                  Equivalent: {formatNaira(verifyData.verified_amount_kobo)}
                </div>
                {verifyErrors.verified_amount_kobo && (
                  <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>
                    {verifyErrors.verified_amount_kobo}
                  </div>
                )}
              </div>

              <div className="sp-form-group">
                <label className="sp-form-label">Staff Verification Note</label>
                <input
                  type="text"
                  className="sp-form-input"
                  value={verifyData.staff_note}
                  onChange={(e) => setVerifyData('staff_note', e.target.value)}
                  placeholder="Confirmed on portal / statement line reference"
                />
              </div>

              <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '0.75rem', marginTop: '1.5rem' }}>
                <button
                  type="button"
                  onClick={() => setSelectedEvidence(null)}
                  className="btn"
                  style={{ padding: '0.625rem 1.25rem', background: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '6px', cursor: 'pointer' }}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={verifyProcessing}
                  className="btn"
                  style={{ padding: '0.625rem 1.5rem', background: 'var(--color-blue)', color: '#FFFFFF', border: 'none', borderRadius: '6px', fontWeight: 700, cursor: verifyProcessing ? 'not-allowed' : 'pointer' }}
                >
                  {verifyProcessing ? 'Verifying...' : 'Approve & Settle'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Reject Modal */}
      {rejectingEvidence && (
        <div style={{ position: 'fixed', inset: 0, background: 'rgba(15, 23, 42, 0.6)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 100, padding: '1rem' }}>
          <div style={{ background: '#FFFFFF', borderRadius: '12px', width: '100%', maxWidth: '480px', padding: '1.75rem' }}>
            <h2 style={{ margin: '0 0 0.5rem', fontSize: '1.25rem', fontWeight: 700, color: 'var(--color-danger)' }}>
              Reject Payment Evidence
            </h2>
            <p style={{ margin: '0 0 1.25rem', fontSize: '0.875rem', color: 'var(--color-muted)' }}>
              Job: <strong>{rejectingEvidence.job.reference}</strong> ({rejectingEvidence.job.customer_name})
            </p>

            <form onSubmit={handleRejectSubmit}>
              <div className="sp-form-group">
                <label className="sp-form-label">Rejection Reason</label>
                <select
                  className="sp-form-select"
                  value={rejectData.rejection_reason}
                  onChange={(e) => setRejectData('rejection_reason', e.target.value)}
                  required
                >
                  <option value="transfer_not_found">Transfer not found on bank statement</option>
                  <option value="amount_mismatch">Amount mismatch with declared deposit</option>
                  <option value="receipt_unclear">Receipt image blurry / unreadable</option>
                  <option value="wrong_reference">Wrong reference / narration</option>
                </select>
              </div>

              <div className="sp-form-group">
                <label className="sp-form-label">Staff Rejection Explanation</label>
                <textarea
                  className="sp-form-textarea"
                  rows={3}
                  value={rejectData.staff_rejection_note}
                  onChange={(e) => setRejectData('staff_rejection_note', e.target.value)}
                  placeholder="Explain why evidence is rejected to help customer re-upload..."
                />
              </div>

              <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '0.75rem', marginTop: '1.5rem' }}>
                <button
                  type="button"
                  onClick={() => setRejectingEvidence(null)}
                  className="btn"
                  style={{ padding: '0.625rem 1.25rem', background: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '6px', cursor: 'pointer' }}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={rejectProcessing}
                  className="btn"
                  style={{ padding: '0.625rem 1.5rem', background: 'var(--color-danger)', color: '#FFFFFF', border: 'none', borderRadius: '6px', fontWeight: 700, cursor: rejectProcessing ? 'not-allowed' : 'pointer' }}
                >
                  {rejectProcessing ? 'Rejecting...' : 'Confirm Rejection'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminLayout>
  );
}
