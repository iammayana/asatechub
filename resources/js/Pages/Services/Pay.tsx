import React, { useState } from 'react';
import { Head, useForm, Link, usePage } from '@inertiajs/react';
import StorefrontLayout from '../../Layouts/StorefrontLayout';

interface JobData {
  id: number;
  reference: string;
  category: string;
  device_brand: string;
  device_model: string;
  status: string;
  financial_settlement_status: string;
  evidence_review_status: string;
  paid_amount_kobo: number;
  payable_total_kobo: number;
  outstanding_balance_kobo: number;
  excess_liability_kobo: number;
  is_fully_paid: boolean;
  customer_name: string;
  customer_email: string | null;
  customer_phone: string;
}

interface EstimateItem {
  id: number;
  description: string;
  amount_kobo: number;
  type: string;
}

interface EstimateData {
  version: number;
  status: string;
  labor_cost_kobo: number;
  parts_cost_kobo: number;
  total_kobo: number;
  items: EstimateItem[];
}

interface BankDetails {
  bank_name: string;
  account_name: string;
  account_number: string;
}

interface EvidenceData {
  id: number;
  file_name: string;
  review_status: string;
  rejection_reason: string | null;
  staff_rejection_note: string | null;
  amount_declared_kobo: number | null;
  transfer_reference: string | null;
  created_at: string;
}

interface Props {
  job: JobData;
  estimate: EstimateData | null;
  bankDetails: BankDetails;
  latestEvidence: EvidenceData | null;
}

export default function Pay({ job, estimate, bankDetails, latestEvidence }: Props) {
  const { flash } = usePage<any>().props;
  const [copied, setCopied] = useState(false);

  const { data, setData, post, processing, errors, reset } = useForm({
    receipt_file: null as File | null,
    amount_declared_kobo: job.outstanding_balance_kobo || job.payable_total_kobo || 0,
    transfer_reference: '',
    customer_notes: '',
  });

  const handleCopyAccount = () => {
    navigator.clipboard.writeText(bankDetails.account_number);
    setCopied(true);
    setTimeout(() => setCopied(false), 2500);
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(`/services/${job.reference}/pay/evidence`, {
      onSuccess: () => reset('receipt_file', 'transfer_reference', 'customer_notes'),
    });
  };

  const formatNaira = (kobo: number) => {
    return '₦' + (kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  return (
    <StorefrontLayout>
      <Head title={`Pay for Service ${job.reference} | ASATECHUB`} />

      <div className="sp-payment-container">
        {/* Breadcrumb / Back Link */}
        <div style={{ marginBottom: '1rem' }}>
          <Link href={`/services/${job.reference}`} className="text-blue" style={{ textDecoration: 'none', fontSize: '0.875rem' }}>
            ← Back to Tracking ({job.reference})
          </Link>
        </div>

        {/* Flash Messages */}
        {flash?.success && (
          <div className="alert alert-success" style={{ marginBottom: '1.25rem', padding: '1rem', background: '#DCFCE7', border: '1px solid #16A34A', borderRadius: '8px', color: '#166534' }}>
            {flash.success}
          </div>
        )}
        {flash?.error && (
          <div className="alert alert-danger" style={{ marginBottom: '1.25rem', padding: '1rem', background: '#FEE2E2', border: '1px solid #DC2626', borderRadius: '8px', color: '#991B1B' }}>
            {flash.error}
          </div>
        )}

        {/* Balance Status Card */}
        <div className="sp-balance-card">
          <div className="sp-balance-header">
            <div>
              <h1 className="sp-balance-title">Service Payment: {job.reference}</h1>
              <p style={{ margin: '0.25rem 0 0', color: 'var(--color-muted)', fontSize: '0.875rem' }}>
                {job.device_brand} {job.device_model} ({job.category})
              </p>
            </div>
            {job.is_fully_paid ? (
              <Link href={`/services/${job.reference}/receipt`} className="btn" style={{ background: 'var(--color-blue)', color: '#FFFFFF', padding: '0.625rem 1.25rem', borderRadius: '8px', textDecoration: 'none', fontWeight: 600 }}>
                View Official Receipt →
              </Link>
            ) : (
              <span style={{ padding: '0.375rem 0.75rem', borderRadius: '9999px', fontSize: '0.75rem', fontWeight: 700, textTransform: 'uppercase', background: job.paid_amount_kobo > 0 ? '#FEF3C7' : '#F1F5F9', color: job.paid_amount_kobo > 0 ? '#B45309' : '#475569' }}>
                {job.financial_settlement_status.replace(/_/g, ' ')}
              </span>
            )}
          </div>

          <div className="sp-balance-grid">
            <div className="sp-balance-stat">
              <div className="sp-stat-label">Total Repair Invoice</div>
              <div className="sp-stat-value">{formatNaira(job.payable_total_kobo)}</div>
            </div>
            <div className="sp-balance-stat">
              <div className="sp-stat-label">Verified Paid</div>
              <div className="sp-stat-value highlight-paid">{formatNaira(job.paid_amount_kobo)}</div>
            </div>
            <div className="sp-balance-stat">
              <div className="sp-stat-label">Balance Outstanding</div>
              <div className={`sp-stat-value ${job.outstanding_balance_kobo > 0 ? 'highlight-due' : 'highlight-paid'}`}>
                {formatNaira(job.outstanding_balance_kobo)}
              </div>
            </div>
            {job.excess_liability_kobo > 0 && (
              <div className="sp-balance-stat">
                <div className="sp-stat-label">Refundable Credit</div>
                <div className="sp-stat-value highlight-excess">{formatNaira(job.excess_liability_kobo)}</div>
              </div>
            )}
          </div>
        </div>

        {job.is_fully_paid ? (
          <div style={{ background: '#F0FDF4', border: '1px solid #22C55E', borderRadius: '12px', padding: '2rem', textAlign: 'center', marginBottom: '2rem' }}>
            <h2 style={{ color: '#166534', marginTop: 0 }}>Payment Fully Settled</h2>
            <p style={{ color: '#15803D', marginBottom: '1.5rem' }}>
              Your repair liability is completely paid. Your official receipt is ready and your device is cleared for collection.
            </p>
            <Link href={`/services/${job.reference}/receipt`} className="btn" style={{ background: 'var(--color-blue)', color: '#FFFFFF', padding: '0.75rem 1.75rem', borderRadius: '8px', textDecoration: 'none', fontWeight: 700, display: 'inline-block' }}>
              Download / Print Official Receipt
            </Link>
          </div>
        ) : (
          <div className="sp-pay-layout">
            {/* Left Column: Bank Transfer Details */}
            <div>
              <div className="sp-bank-box">
                <h2 className="sp-bank-title">Official Bank Transfer Instructions</h2>
                <p className="sp-bank-desc">
                  Transfer your service payment to ASATECHUB's verified business account. We independently verify funds via official banking portals before releasing devices.
                </p>

                <div className="sp-bank-details-grid">
                  <div className="sp-bank-row">
                    <span className="sp-bank-label">Bank Name</span>
                    <span className="sp-bank-value">{bankDetails.bank_name}</span>
                  </div>
                  <div className="sp-bank-row">
                    <span className="sp-bank-label">Account Name</span>
                    <span className="sp-bank-value">{bankDetails.account_name}</span>
                  </div>
                  <div className="sp-bank-row">
                    <span className="sp-bank-label">Account Number</span>
                    <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem' }}>
                      <span className="sp-bank-value">{bankDetails.account_number}</span>
                      <button type="button" onClick={handleCopyAccount} className="btn" style={{ padding: '0.25rem 0.5rem', fontSize: '0.75rem', background: 'var(--color-navy)', color: '#FFFFFF', borderRadius: '4px', border: 'none', cursor: 'pointer' }}>
                        {copied ? 'Copied!' : 'Copy'}
                      </button>
                    </div>
                  </div>
                </div>

                <div className="sp-bank-narration-alert">
                  <strong>Mandatory Narration:</strong> Please include your Service Job reference <strong>{job.reference}</strong> in your bank transfer narration so our staff can immediately match your payment.
                </div>
              </div>

              {/* Latest Evidence Review Status Banner */}
              {latestEvidence && (
                <div style={{ background: latestEvidence.review_status === 'approved' ? '#F0FDF4' : latestEvidence.review_status === 'rejected' ? '#FEF2F2' : '#FFFBEB', border: `1px solid ${latestEvidence.review_status === 'approved' ? '#86EFAC' : latestEvidence.review_status === 'rejected' ? '#FCA5A5' : '#FDE68A'}`, borderRadius: '12px', padding: '1.25rem', marginBottom: '1.5rem' }}>
                  <h3 style={{ margin: '0 0 0.5rem', fontSize: '1rem', color: latestEvidence.review_status === 'approved' ? '#166534' : latestEvidence.review_status === 'rejected' ? '#991B1B' : '#92400E' }}>
                    Latest Evidence: {latestEvidence.review_status.toUpperCase()}
                  </h3>
                  <p style={{ margin: '0 0 0.5rem', fontSize: '0.875rem' }}>
                    Document: <strong>{latestEvidence.file_name}</strong>
                  </p>
                  {latestEvidence.review_status === 'rejected' && (
                    <div style={{ marginTop: '0.5rem', padding: '0.5rem', background: '#FFFFFF', borderRadius: '6px', fontSize: '0.8125rem', color: '#991B1B' }}>
                      <strong>Rejection Reason:</strong> {latestEvidence.rejection_reason?.replace(/_/g, ' ')}
                      {latestEvidence.staff_rejection_note && <p style={{ margin: '0.25rem 0 0' }}>{latestEvidence.staff_rejection_note}</p>}
                    </div>
                  )}
                  {latestEvidence.review_status === 'pending' && (
                    <p style={{ margin: 0, fontSize: '0.8125rem', color: '#78350F' }}>
                      Our accounting staff are independently inspecting bank statements. Your status will update once credit is confirmed.
                    </p>
                  )}
                </div>
              )}
            </div>

            {/* Right Column: Evidence Upload Form */}
            <div>
              <div className="sp-upload-card">
                <h2 style={{ fontSize: '1.125rem', fontWeight: 700, margin: '0 0 1rem', color: 'var(--color-ink)' }}>
                  Upload Bank Transfer Evidence
                </h2>
                <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', margin: '0 0 1.25rem' }}>
                  Upload a clear screenshot or PDF receipt of your completed bank transfer.
                </p>

                <form onSubmit={handleSubmit}>
                  <div className="sp-form-group">
                    <label className="sp-form-label">
                      Transfer Proof Document <span style={{ color: 'var(--color-danger)' }}>*</span>
                    </label>
                    <div className="sp-file-upload-zone" onClick={() => document.getElementById('receipt_file_input')?.click()}>
                      <div className="sp-upload-icon">📄</div>
                      <div style={{ fontWeight: 600, color: 'var(--color-blue)', fontSize: '0.875rem' }}>
                        {data.receipt_file ? data.receipt_file.name : 'Click to select JPG, PNG, or PDF file'}
                      </div>
                      <div className="sp-upload-hint">Maximum file size: 5MB</div>
                      <input
                        id="receipt_file_input"
                        type="file"
                        accept=".jpg,.jpeg,.png,.pdf"
                        style={{ display: 'none' }}
                        onChange={(e) => setData('receipt_file', e.target.files ? e.target.files[0] : null)}
                      />
                    </div>
                    {errors.receipt_file && <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>{errors.receipt_file}</div>}
                  </div>

                  <div className="sp-form-group">
                    <label className="sp-form-label">
                      Amount Transferred (in Kobo or Naira) <span style={{ color: 'var(--color-danger)' }}>*</span>
                    </label>
                    <input
                      type="number"
                      className="sp-form-input"
                      value={data.amount_declared_kobo}
                      onChange={(e) => setData('amount_declared_kobo', parseInt(e.target.value) || 0)}
                      placeholder="Amount in kobo (e.g. 6000000 for ₦60,000)"
                      required
                    />
                    <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)', marginTop: '0.25rem' }}>
                      Equivalent: {formatNaira(data.amount_declared_kobo)}
                    </div>
                    {errors.amount_declared_kobo && <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>{errors.amount_declared_kobo}</div>}
                  </div>

                  <div className="sp-form-group">
                    <label className="sp-form-label">Bank Transaction Reference / Session ID</label>
                    <input
                      type="text"
                      className="sp-form-input"
                      value={data.transfer_reference}
                      onChange={(e) => setData('transfer_reference', e.target.value)}
                      placeholder="e.g. FT26111701 or Narration used"
                    />
                    {errors.transfer_reference && <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>{errors.transfer_reference}</div>}
                  </div>

                  <div className="sp-form-group">
                    <label className="sp-form-label">Customer Note (Optional)</label>
                    <textarea
                      className="sp-form-textarea"
                      rows={3}
                      value={data.customer_notes}
                      onChange={(e) => setData('customer_notes', e.target.value)}
                      placeholder="Add any additional details about your transfer..."
                    />
                    {errors.customer_notes && <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>{errors.customer_notes}</div>}
                  </div>

                  <button
                    type="submit"
                    disabled={processing}
                    className="btn"
                    style={{ width: '100%', padding: '0.75rem', background: 'var(--color-blue)', color: '#FFFFFF', border: 'none', borderRadius: '8px', fontWeight: 700, fontSize: '1rem', cursor: processing ? 'not-allowed' : 'pointer' }}
                  >
                    {processing ? 'Uploading Evidence...' : 'Submit Payment Evidence'}
                  </button>
                </form>
              </div>
            </div>
          </div>
        )}
      </div>
    </StorefrontLayout>
  );
}
