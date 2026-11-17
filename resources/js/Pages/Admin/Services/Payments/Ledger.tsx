import React, { useState } from 'react';
import { Head, useForm, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';

interface PaymentItem {
  id: number;
  service_job_id: number;
  receiving_bank_name: string;
  receiving_account_number: string;
  bank_transaction_id: string;
  claim_identifier: string;
  amount_verified_kobo: number;
  amount_applied_kobo: number;
  excess_amount_kobo: number;
  excess_reference: string | null;
  excess_status: string;
  status: string;
  verified_at: string;
  refund_completed_at: string | null;
  refund_tx_id: string | null;
  job: {
    id: number;
    reference: string;
    customer_name: string;
    customer_phone: string;
    device_brand: string;
    device_model: string;
  };
  staff: {
    id: number;
    name: string;
  };
}

interface ConfiguredBank {
  bank_name: string;
  account_name: string;
  account_number: string;
}

interface Props {
  payments: {
    data: PaymentItem[];
    links: any[];
  };
  configuredBank: ConfiguredBank;
  currentTab: string;
}

export default function Ledger({ payments, configuredBank, currentTab }: Props) {
  const { flash, auth } = usePage<any>().props;
  const isOwner = auth?.user?.role?.name === 'owner';

  const [reversingPayment, setReversingPayment] = useState<PaymentItem | null>(null);
  const [refundingPayment, setRefundingPayment] = useState<PaymentItem | null>(null);

  // Reverse Form
  const {
    data: reverseData,
    setData: setReverseData,
    post: postReverse,
    processing: reverseProcessing,
    errors: reverseErrors,
    reset: resetReverse,
  } = useForm({
    reversal_reason: '',
  });

  // Refund Form
  const {
    data: refundData,
    setData: setRefundData,
    post: postRefund,
    processing: refundProcessing,
    errors: refundErrors,
    reset: resetRefund,
  } = useForm({
    refund_tx_id: '',
    refund_notes: '',
  });

  const handleReverseSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!reversingPayment) return;

    postReverse(`/admin/services/payments/${reversingPayment.id}/reverse`, {
      onSuccess: () => {
        setReversingPayment(null);
        resetReverse();
      },
    });
  };

  const handleRefundSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!refundingPayment) return;

    postRefund(`/admin/services/payments/${refundingPayment.id}/refund`, {
      onSuccess: () => {
        setRefundingPayment(null);
        resetRefund();
      },
    });
  };

  const formatNaira = (kobo: number) => {
    return '₦' + (kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  return (
    <AdminLayout>
      <Head title={`${currentTab === 'excess' ? 'Excess & Refund Obligations' : 'Service Payments Ledger'} | ASATECHUB Admin`} />

      <AdminPageHeader
        title={currentTab === 'excess' ? 'Excess & Refund Obligations' : 'Service Payment Ledger'}
        subtitle="Immutable financial transaction log and customer refundable credit queue"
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
          Verification Queue
        </Link>
        <Link href="/admin/services/payments?tab=ledger" className={`sp-tab-btn ${currentTab === 'ledger' ? 'active' : ''}`}>
          Verified Payment Ledger
        </Link>
        <Link href="/admin/services/payments?tab=excess" className={`sp-tab-btn ${currentTab === 'excess' ? 'active' : ''}`}>
          Excess & Refund Obligations
        </Link>
      </div>

      {/* Ledger Table */}
      <div className="card" style={{ background: '#FFFFFF', border: '1px solid var(--color-border)', borderRadius: '12px', padding: '1.5rem', overflowX: 'auto' }}>
        <table className="sp-table">
          <thead>
            <tr>
              <th>Job Reference</th>
              <th>Customer</th>
              <th>Bank Ref / Tx ID</th>
              <th>Verified Cash</th>
              <th>Applied to Repair</th>
              <th>Excess Credit</th>
              <th>Verified By</th>
              <th>Status</th>
              {isOwner && <th>Actions</th>}
            </tr>
          </thead>
          <tbody>
            {payments.data.length === 0 ? (
              <tr>
                <td colSpan={isOwner ? 9 : 8} style={{ textAlign: 'center', padding: '3rem 1rem', color: 'var(--color-muted)' }}>
                  {currentTab === 'excess'
                    ? 'No outstanding excess payments or refund obligations.'
                    : 'No verified service payments recorded yet.'}
                </td>
              </tr>
            ) : (
              payments.data.map((item) => (
                <tr key={item.id} style={{ opacity: item.status === 'reversed' ? 0.6 : 1 }}>
                  <td>
                    <Link href={`/admin/services/${item.job.reference}`} style={{ fontWeight: 700, color: 'var(--color-blue)', textDecoration: 'none' }}>
                      {item.job.reference}
                    </Link>
                  </td>
                  <td>
                    <div style={{ fontWeight: 600 }}>{item.job.customer_name}</div>
                    <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>{item.job.customer_phone}</div>
                  </td>
                  <td>
                    <div style={{ fontWeight: 700, color: 'var(--color-navy)' }}>{item.bank_transaction_id}</div>
                    <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>{item.receiving_bank_name}</div>
                  </td>
                  <td style={{ fontWeight: 700 }}>{formatNaira(item.amount_verified_kobo)}</td>
                  <td style={{ fontWeight: 600, color: 'var(--color-success)' }}>{formatNaira(item.amount_applied_kobo)}</td>
                  <td>
                    {item.excess_amount_kobo > 0 ? (
                      <div>
                        <div style={{ fontWeight: 700, color: 'var(--color-blue)' }}>{formatNaira(item.excess_amount_kobo)}</div>
                        <span style={{ fontSize: '0.7rem', padding: '0.125rem 0.375rem', borderRadius: '4px', background: item.excess_status === 'refund_completed' ? '#DCFCE7' : '#FEF3C7', color: item.excess_status === 'refund_completed' ? '#166534' : '#92400E', fontWeight: 600 }}>
                          {item.excess_status.replace(/_/g, ' ')}
                        </span>
                      </div>
                    ) : (
                      <span style={{ color: 'var(--color-muted)' }}>₦0.00</span>
                    )}
                  </td>
                  <td>
                    <div>{item.staff?.name || 'Staff'}</div>
                    <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                      {new Date(item.verified_at).toLocaleDateString('en-GB')}
                    </div>
                  </td>
                  <td>
                    <span style={{ fontSize: '0.75rem', padding: '0.25rem 0.5rem', borderRadius: '9999px', fontWeight: 700, textTransform: 'uppercase', background: item.status === 'verified' ? '#DCFCE7' : '#FEE2E2', color: item.status === 'verified' ? '#166534' : '#991B1B' }}>
                      {item.status}
                    </span>
                  </td>
                  {isOwner && (
                    <td>
                      <div style={{ display: 'flex', gap: '0.5rem' }}>
                        {item.status === 'verified' && (
                          <button
                            type="button"
                            onClick={() => setReversingPayment(item)}
                            className="btn"
                            style={{ padding: '0.25rem 0.5rem', background: '#FEE2E2', color: '#991B1B', border: 'none', borderRadius: '4px', fontSize: '0.75rem', fontWeight: 600, cursor: 'pointer' }}
                          >
                            Reverse
                          </button>
                        )}
                        {item.excess_amount_kobo > 0 && item.excess_status !== 'refund_completed' && item.status === 'verified' && (
                          <button
                            type="button"
                            onClick={() => setRefundingPayment(item)}
                            className="btn"
                            style={{ padding: '0.25rem 0.5rem', background: 'var(--color-blue)', color: '#FFFFFF', border: 'none', borderRadius: '4px', fontSize: '0.75rem', fontWeight: 600, cursor: 'pointer' }}
                          >
                            Record Payout
                          </button>
                        )}
                      </div>
                    </td>
                  )}
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      {/* Reverse Modal */}
      {reversingPayment && (
        <div style={{ position: 'fixed', inset: 0, background: 'rgba(15, 23, 42, 0.6)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 100, padding: '1rem' }}>
          <div style={{ background: '#FFFFFF', borderRadius: '12px', width: '100%', maxWidth: '480px', padding: '1.75rem' }}>
            <h2 style={{ margin: '0 0 0.5rem', fontSize: '1.25rem', fontWeight: 700, color: 'var(--color-danger)' }}>
              Reverse Verified Payment ({reversingPayment.job.reference})
            </h2>
            <div style={{ background: '#FEF2F2', border: '1px solid #FCA5A5', padding: '0.75rem', borderRadius: '6px', fontSize: '0.8125rem', color: '#991B1B', marginBottom: '1.25rem' }}>
              <strong>Permanent Financial Safeguard:</strong> Reversing this payment will permanently retain the bank transaction claim record, void any issued official receipt, revert the settlement status to unpaid/partially paid, and <strong>block device collection</strong>.
            </div>

            <form onSubmit={handleReverseSubmit}>
              <div className="sp-form-group">
                <label className="sp-form-label">Mandatory Reversal Audit Reason</label>
                <textarea
                  className="sp-form-textarea"
                  rows={3}
                  value={reverseData.reversal_reason}
                  onChange={(e) => setReverseData('reversal_reason', e.target.value)}
                  placeholder="State the audit rationale for reversing this verified payment..."
                  required
                />
                {reverseErrors.reversal_reason && (
                  <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>
                    {reverseErrors.reversal_reason}
                  </div>
                )}
              </div>

              <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '0.75rem', marginTop: '1.5rem' }}>
                <button
                  type="button"
                  onClick={() => setReversingPayment(null)}
                  className="btn"
                  style={{ padding: '0.625rem 1.25rem', background: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '6px', cursor: 'pointer' }}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={reverseProcessing}
                  className="btn"
                  style={{ padding: '0.625rem 1.5rem', background: 'var(--color-danger)', color: '#FFFFFF', border: 'none', borderRadius: '6px', fontWeight: 700, cursor: reverseProcessing ? 'not-allowed' : 'pointer' }}
                >
                  {reverseProcessing ? 'Reversing...' : 'Execute Reversal'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Record External Refund Modal */}
      {refundingPayment && (
        <div style={{ position: 'fixed', inset: 0, background: 'rgba(15, 23, 42, 0.6)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 100, padding: '1rem' }}>
          <div style={{ background: '#FFFFFF', borderRadius: '12px', width: '100%', maxWidth: '480px', padding: '1.75rem' }}>
            <h2 style={{ margin: '0 0 0.5rem', fontSize: '1.25rem', fontWeight: 700 }}>
              Record External Refund Payout
            </h2>
            <p style={{ margin: '0 0 1rem', fontSize: '0.875rem', color: 'var(--color-muted)' }}>
              Ref: <strong>{refundingPayment.excess_reference}</strong> • Amount: <strong>{formatNaira(refundingPayment.excess_amount_kobo)}</strong> to {refundingPayment.job.customer_name}
            </p>
            <div style={{ background: '#EFF6FF', border: '1px solid #BFDBFE', padding: '0.75rem', borderRadius: '6px', fontSize: '0.8125rem', color: '#1E40AF', marginBottom: '1.25rem' }}>
              Ensure you have executed the real bank transfer to the customer outside the application before entering the official payout reference below.
            </div>

            <form onSubmit={handleRefundSubmit}>
              <div className="sp-form-group">
                <label className="sp-form-label">External Bank Payout Transaction Reference</label>
                <input
                  type="text"
                  className="sp-form-input"
                  value={refundData.refund_tx_id}
                  onChange={(e) => setRefundData('refund_tx_id', e.target.value)}
                  placeholder="e.g. NIP-REFUND-998877 or Session ID"
                  required
                />
                {refundErrors.refund_tx_id && (
                  <div style={{ color: 'var(--color-danger)', fontSize: '0.75rem', marginTop: '0.25rem' }}>
                    {refundErrors.refund_tx_id}
                  </div>
                )}
              </div>

              <div className="sp-form-group">
                <label className="sp-form-label">Staff Refund Notes (Optional)</label>
                <textarea
                  className="sp-form-textarea"
                  rows={2}
                  value={refundData.refund_notes}
                  onChange={(e) => setRefundData('refund_notes', e.target.value)}
                  placeholder="Customer receiving account details or payout notes..."
                />
              </div>

              <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '0.75rem', marginTop: '1.5rem' }}>
                <button
                  type="button"
                  onClick={() => setRefundingPayment(null)}
                  className="btn"
                  style={{ padding: '0.625rem 1.25rem', background: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '6px', cursor: 'pointer' }}
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={refundProcessing}
                  className="btn"
                  style={{ padding: '0.625rem 1.5rem', background: 'var(--color-blue)', color: '#FFFFFF', border: 'none', borderRadius: '6px', fontWeight: 700, cursor: refundProcessing ? 'not-allowed' : 'pointer' }}
                >
                  {refundProcessing ? 'Saving...' : 'Confirm External Payout'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminLayout>
  );
}
