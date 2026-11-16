import React, { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import CustomerEstimateDeclinedNotice from './Partials/CustomerEstimateDeclinedNotice';
import SupplementaryEstimateCard from './Partials/SupplementaryEstimateCard';

interface Props {
  estimate: {
    id: number;
    version: number;
    estimate_type: string;
    parts_subtotal_kobo: number;
    labour_subtotal_kobo: number;
    absorbed_diagnosis_fee_kobo: number;
    total_payable_kobo: number;
    status: string;
    valid_until: string | null;
    notes_to_customer: string | null;
    customer_decision_at: string | null;
    customer_decline_reason: string | null;
  };
  job: {
    reference: string;
    device_brand: string;
    device_model: string;
    reported_fault: string;
    customer_name: string;
    diagnosis?: {
      customer_summary: string;
    } | null;
    intake?: {
      disclosed_fee_kobo: number;
    } | null;
    fee_assessments?: Array<{
      amount_kobo: number;
      status: string;
      waiver_reason: string | null;
    }>;
  };
  items: Array<{
    id: number;
    item_type: 'part' | 'labour';
    description: string;
    quantity: number;
    unit_price_kobo: number;
    total_price_kobo: number;
    is_absorbed_diagnosis: boolean;
  }>;
  rawToken: string;
  isDecided: boolean;
  isExpired: boolean;
}

export default function CustomerEstimateReview({
  estimate,
  job,
  items,
  rawToken,
  isDecided,
  isExpired,
}: Props) {
  const [showDeclineModal, setShowDeclineModal] = useState(false);

  const { post: postApprove, processing } = useForm({
    decision: 'approve',
  });
  const { data: declineData, setData: setDeclineData, post: postDecline, processing: declineProcessing } = useForm({
    decision: 'decline',
    decline_reason: '',
  });

  const handleApprove = () => {
    if (confirm('Are you sure you want to approve this repair quotation? This will authorize our technicians to proceed with repair.')) {
      postApprove(`/services/estimate/${rawToken}/decide`);
    }
  };

  const handleDeclineSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    postDecline(`/services/estimate/${rawToken}/decide`, {
      onSuccess: () => setShowDeclineModal(false),
    });
  };

  const totalNaira = estimate.total_payable_kobo / 100;
  const partsNaira = estimate.parts_subtotal_kobo / 100;
  const labourNaira = estimate.labour_subtotal_kobo / 100;
  const absorbedNaira = estimate.absorbed_diagnosis_fee_kobo / 100;
  const latestFeeAssessment = job.fee_assessments?.[0] || null;

  return (
    <div style={{ minHeight: '100vh', backgroundColor: 'var(--color-surface-alt)', padding: '32px 16px' }}>
      <Head title={`Quotation Review — ${job.reference}`} />

      <div className="customer-review-container">
        {/* Header Banner */}
        <div className="customer-review-header">
          <div style={{ fontSize: '12px', letterSpacing: '0.05em', textTransform: 'uppercase', color: 'var(--color-cyan)', marginBottom: '4px', fontWeight: 600 }}>
            ASATECHUB Service Workshop • Official Quotation
          </div>
          <h1>Service Estimate v{estimate.version}</h1>
          <p style={{ margin: '6px 0 0', fontSize: '14px', color: '#E2E8F0' }}>
            Reference: <strong>{job.reference}</strong> • Device: <strong>{job.device_brand} {job.device_model}</strong>
          </p>
        </div>

        <div className="customer-review-body">
          {/* Post-Decision Status Boxes */}
          {estimate.status === 'approved' && (
            <div className="decision-status-box approved">
              <h3 style={{ margin: '0 0 6px', fontSize: '18px' }}>✓ Quotation Approved</h3>
              <p style={{ margin: 0, fontSize: '14px' }}>
                You approved this estimate on {new Date(estimate.customer_decision_at || '').toLocaleDateString()}. Our technicians are currently conducting repairs. Payment will be requested when your equipment is Ready (pay-on-ready).
              </p>
            </div>
          )}

          {estimate.status === 'declined' && (
            <div>
              <div className="decision-status-box declined">
                <h3 style={{ margin: '0 0 6px', fontSize: '18px' }}>Quotation Declined</h3>
                <p style={{ margin: 0, fontSize: '14px' }}>
                  You declined this estimate on {new Date(estimate.customer_decision_at || '').toLocaleDateString()}.
                  {estimate.customer_decline_reason && ` Reason: "${estimate.customer_decline_reason}"`}
                </p>
              </div>
              <CustomerEstimateDeclinedNotice feeAssessment={latestFeeAssessment} />
            </div>
          )}

          {isExpired && !isDecided && (
            <div style={{ backgroundColor: '#FEF2F2', border: '1px solid #FECACA', borderRadius: '8px', padding: '16px', margin: '16px 0', color: '#991B1B', textAlign: 'center' }}>
              <h3 style={{ margin: '0 0 4px', fontSize: '16px' }}>Quotation Expired</h3>
              <p style={{ margin: 0, fontSize: '13px' }}>
                This quotation link expired on {estimate.valid_until}. Please contact ASATECHUB to request an updated quotation.
              </p>
            </div>
          )}

          {/* Supplementary Estimate Card */}
          {estimate.version > 1 && <SupplementaryEstimateCard version={estimate.version} />}

          {/* Customer Diagnostic Summary */}
          {job.diagnosis?.customer_summary && (
            <div style={{ backgroundColor: '#EFF6FF', border: '1px solid #BFDBFE', borderRadius: '8px', padding: '16px', margin: '20px 0' }}>
              <h4 style={{ margin: '0 0 6px', fontSize: '14px', color: '#1E40AF' }}>Technician Diagnostic Summary:</h4>
              <p style={{ margin: 0, fontSize: '14px', color: '#1E3A8A', lineHeight: 1.5 }}>
                {job.diagnosis.customer_summary}
              </p>
            </div>
          )}

          {/* Itemized Estimate Table */}
          <h3 style={{ margin: '24px 0 12px', fontSize: '16px', color: 'var(--color-navy)' }}>
            Quotation Breakdown (Parts & Technical Labour)
          </h3>
          <div style={{ overflowX: 'auto' }}>
            <table className="estimate-items-table">
              <thead>
                <tr>
                  <th>Type</th>
                  <th>Description</th>
                  <th style={{ textAlign: 'center' }}>Qty</th>
                  <th style={{ textAlign: 'right' }}>Unit Price (₦)</th>
                  <th style={{ textAlign: 'right' }}>Total (₦)</th>
                </tr>
              </thead>
              <tbody>
                {items.map((item) => (
                  <tr key={item.id} className={item.is_absorbed_diagnosis ? 'absorbed-row' : ''}>
                    <td>
                      <span style={{
                        display: 'inline-block',
                        padding: '2px 8px',
                        borderRadius: '4px',
                        fontSize: '11px',
                        fontWeight: 600,
                        backgroundColor: item.item_type === 'part' ? '#E0E7FF' : '#FEF3C7',
                        color: item.item_type === 'part' ? '#3730A3' : '#92400E',
                      }}>
                        {item.item_type.toUpperCase()}
                      </span>
                      {item.is_absorbed_diagnosis && (
                        <span className="customer-absorbed-pill">
                          Absorbs Diagnostic Fee
                        </span>
                      )}
                    </td>
                    <td>{item.description}</td>
                    <td style={{ textAlign: 'center' }}>{item.quantity}</td>
                    <td style={{ textAlign: 'right' }}>{(item.unit_price_kobo / 100).toLocaleString()}</td>
                    <td style={{ textAlign: 'right', fontWeight: 600 }}>{(item.total_price_kobo / 100).toLocaleString()}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {/* Calculation Subtotals */}
          <div className="estimate-subtotal-box">
            <div className="estimate-subtotal-row">
              <span>Parts Subtotal:</span>
              <span>₦{partsNaira.toLocaleString()}</span>
            </div>
            <div className="estimate-subtotal-row">
              <span>Technical Labour Subtotal:</span>
              <span>₦{labourNaira.toLocaleString()}</span>
            </div>
            {absorbedNaira > 0 && (
              <div className="estimate-subtotal-row" style={{ color: '#166534', fontSize: '13px' }}>
                <span>Included Diagnostic Fee (DEC-02):</span>
                <span>(₦{absorbedNaira.toLocaleString()} included above)</span>
              </div>
            )}
            <div className="estimate-subtotal-row total">
              <span>Total Payable on Completion:</span>
              <span>₦{totalNaira.toLocaleString()}</span>
            </div>
          </div>

          {/* Payment Terms Reminder */}
          <div style={{ margin: '20px 0', padding: '14px', backgroundColor: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '8px', fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.5 }}>
            <strong style={{ color: 'var(--color-ink)' }}>Payment & Release Policy (DEC-01):</strong> Payment is due via manual bank transfer only after your repair is completed and verified as Ready. Approving this quotation does not charge you today. If you decline, the acknowledged diagnostic bench fee applies.
          </div>

          {/* Actions for Pending Unexpired Quotations */}
          {!isDecided && !isExpired && (
            <div className="customer-review-actions">
              <button
                type="button"
                onClick={() => setShowDeclineModal(true)}
                className="btn-decline-estimate"
              >
                Decline Quotation
              </button>
              <button
                type="button"
                onClick={handleApprove}
                disabled={processing}
                className="btn-approve-estimate"
              >
                {processing ? 'Authorizing...' : 'Approve Quotation — Authorize Work'}
              </button>
            </div>
          )}
        </div>
      </div>

      {/* Decline Reason Modal */}
      {showDeclineModal && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 9999, display: 'flex', alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(15, 23, 42, 0.6)', padding: '16px' }}>
          <div style={{ backgroundColor: 'var(--color-surface)', borderRadius: '12px', maxWidth: '480px', width: '100%', padding: '24px' }}>
            <h3 style={{ margin: '0 0 10px', fontSize: '18px', color: 'var(--color-danger)' }}>
              Decline Repair Quotation?
            </h3>
            <p style={{ fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.5, margin: '0 0 16px' }}>
              Declining this estimate will halt all technical work on your equipment.
              {absorbedNaira > 0 && ` A diagnostic inspection fee of ₦${absorbedNaira.toLocaleString()} will be due prior to equipment collection, per acknowledged intake terms.`}
            </p>

            <form onSubmit={handleDeclineSubmit}>
              <div style={{ marginBottom: '16px' }}>
                <label style={{ display: 'block', fontSize: '13px', fontWeight: 600, marginBottom: '6px' }}>
                  Reason for Declining (Optional)
                </label>
                <textarea
                  rows={3}
                  value={declineData.decline_reason}
                  onChange={(e) => setDeclineData('decline_reason', e.target.value)}
                  placeholder="e.g. Repair cost exceeds budget; replacing device instead..."
                  style={{ width: '100%', padding: '8px 12px', border: '1px solid var(--color-border)', borderRadius: '6px', fontSize: '14px', boxSizing: 'border-box' }}
                />
              </div>

              <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '10px' }}>
                <button
                  type="button"
                  onClick={() => setShowDeclineModal(false)}
                  className="btn btn-secondary"
                  style={{ minHeight: '38px', padding: '8px 16px' }}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={declineProcessing}
                  className="btn btn-primary"
                  style={{ backgroundColor: 'var(--color-danger)', borderColor: 'var(--color-danger)', minHeight: '38px', padding: '8px 20px', fontWeight: 600 }}
                >
                  {declineProcessing ? 'Processing...' : 'Confirm Decline'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
