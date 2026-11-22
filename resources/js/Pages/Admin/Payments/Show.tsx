import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface OrderDetail {
  id: number;
  reference: string;
  customer_name: string;
  customer_email: string;
  customer_phone: string;
  fulfilment_type: 'delivery' | 'collection';
  subtotal_kobo: number;
  delivery_fee_kobo: number;
  total_amount_kobo: number;
  total_amount_naira: string;
  payment_status: string;
  evidence_review_status: string;
  fulfilment_status: string;
  is_legacy: boolean;
  receiving_bank_name?: string | null;
  receiving_account_name?: string | null;
  receiving_account_number?: string | null;
  created_at: string;
  expires_at?: string | null;
  paid_at?: string | null;
}

interface EvidenceDetail {
  id: number;
  transfer_reference: string;
  amount_declared_kobo: number;
  amount_declared_naira: string;
  receipt_file_path?: string | null;
  receipt_file_mime?: string | null;
  receipt_file_size?: number | null;
  uploaded_at?: string | null;
  download_url?: string | null;
}

interface VerificationRecord {
  id: number;
  action: string;
  receiving_bank_name: string;
  receiving_account_number: string;
  bank_transaction_id?: string | null;
  verified_amount_naira: string;
  rejection_reason?: string | null;
  staff_note?: string | null;
  staff_name: string;
  verified_at?: string | null;
}

interface OrderItem {
  id: number;
  product_name: string;
  quantity: number;
  unit_price_naira: string;
  line_total_naira: string;
}

interface ShowProps {
  order: OrderDetail;
  evidence?: EvidenceDetail | null;
  evidenceHistory: Array<{
    id: number;
    transfer_reference: string;
    amount_declared_naira: string;
    uploaded_at?: string | null;
    is_latest: boolean;
    has_receipt: boolean;
    download_url?: string | null;
  }>;
  verificationHistory: VerificationRecord[];
  items: OrderItem[];
}

export default function Show({ order, evidence, evidenceHistory, verificationHistory, items }: ShowProps) {
  const [showRejectForm, setShowRejectForm] = useState(false);
  const [modalImage, setModalImage] = useState<string | null>(null);

  // Form for Verifying Payment
  const verifyForm = useForm({
    staff_attestation: false,
    receiving_bank_name: order.receiving_bank_name || '',
    receiving_account_number: order.receiving_account_number || '',
    bank_transaction_id: '',
    verified_amount_kobo: order.total_amount_kobo,
    staff_note: '',
  });

  // Form for Rejecting Evidence
  const rejectForm = useForm({
    rejection_reason: 'transfer_not_found',
    staff_note: '',
  });

  const handleVerifySubmit = (e: React.FormEvent) => {
    e.preventDefault();
    verifyForm.post(`/admin/payments/${order.reference}/verify`, {
      preserveScroll: true,
    });
  };

  const handleRejectSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    rejectForm.post(`/admin/payments/${order.reference}/reject`, {
      preserveScroll: true,
      onSuccess: () => setShowRejectForm(false),
    });
  };

  const isPaid = order.payment_status === 'paid';
  const isPending = order.payment_status === 'verification_pending';
  const isRejected = order.evidence_review_status === 'rejected';

  return (
    <AdminLayout activeHref="/admin/payment-verification">
      <Head title={`Review Payment ${order.reference} — ASATECHUB Admin`} />

      <div className="admin-page-container">
        {/* Breadcrumb Header */}
        <div className="admin-page-header">
          <div>
            <div className="admin-breadcrumb">
              <Link href="/admin/dashboard">Admin</Link>
              <span>/</span>
              <Link href="/admin/payment-verification">Payment Verification</Link>
              <span>/</span>
              <span>{order.reference}</span>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: '12px', marginTop: '4px' }}>
              <h1 className="admin-page-title" style={{ margin: 0 }}>
                Payment Review: {order.reference}
              </h1>
              {isPaid && <span className="status-badge status-paid">Verified Paid</span>}
              {isPending && <span className="status-badge status-warning">Verification Pending</span>}
              {isRejected && <span className="status-badge status-danger">Evidence Rejected</span>}
              {order.is_legacy && (
                <span className="snapshot-badge snapshot-legacy">Legacy Order</span>
              )}
            </div>
          </div>
          <Link href="/admin/payment-verification" className="btn-secondary" style={{ minHeight: '38px', padding: '0 16px' }}>
            ← Back to Queue
          </Link>
        </div>

        {/* Legacy Order Advisory Notice */}
        {order.is_legacy && (
          <div className="legacy-review-alert">
            <span style={{ fontSize: '1.25rem' }}>⚠️</span>
            <div>
              <div style={{ fontWeight: 800, color: 'var(--color-navy)' }}>
                Legacy Pre-Snapshot Order (Manual Reconciliation Required)
              </div>
              <div style={{ fontSize: '0.85rem', color: 'var(--color-ink)', marginTop: '2px' }}>
                This order was placed prior to per-order bank snapshotting. Verify the receiving account from official bank statement records and provide a mandatory reconciliation note below before approving.
              </div>
            </div>
          </div>
        )}

        {/* Dual-Column Review Layout */}
        <div className="payment-review-layout">
          {/* Left Column: Order Summary & Customer Evidence */}
          <div className="payment-review-left">
            {/* Order Financial Summary Card */}
            <div className="admin-card">
              <h2 className="admin-card-title">Order Financial Summary</h2>
              <div className="payment-summary-grid">
                <div>
                  <span className="summary-label">Payable Total</span>
                  <div className="summary-value-total">₦{order.total_amount_naira}</div>
                </div>
                <div>
                  <span className="summary-label">Fulfilment Type</span>
                  <div className="summary-value" style={{ textTransform: 'capitalize' }}>{order.fulfilment_type}</div>
                </div>
                <div>
                  <span className="summary-label">Customer Name</span>
                  <div className="summary-value">{order.customer_name}</div>
                </div>
                <div>
                  <span className="summary-label">Contact Details</span>
                  <div className="summary-value" style={{ fontSize: '0.8rem' }}>{order.customer_email} • {order.customer_phone}</div>
                </div>
                <div>
                  <span className="summary-label">Order Created</span>
                  <div className="summary-value">{order.created_at}</div>
                </div>
                <div>
                  <span className="summary-label">24-Hour Expiry</span>
                  <div className="summary-value">{order.expires_at || 'N/A'}</div>
                </div>
              </div>

              {/* Snapshotted Bank Instructions */}
              <div className="snapshotted-bank-box">
                <div style={{ fontSize: '0.75rem', fontWeight: 800, textTransform: 'uppercase', color: 'var(--color-blue)', marginBottom: '6px' }}>
                  {order.is_legacy ? 'Historical Snapshot Status' : 'Authoritative Receiving Bank Snapshot (Billed to Customer)'}
                </div>
                {order.is_legacy ? (
                  <div style={{ fontSize: '0.85rem', color: 'var(--color-muted)' }}>
                    No snapshot recorded at checkout. Use manual reconciliation.
                  </div>
                ) : (
                  <div style={{ display: 'grid', gridTemplateColumns: 'repeat(3, 1fr)', gap: '12px' }}>
                    <div>
                      <span className="summary-label">Receiving Bank</span>
                      <div style={{ fontWeight: 800, color: 'var(--color-navy)' }}>{order.receiving_bank_name}</div>
                    </div>
                    <div>
                      <span className="summary-label">Account Name</span>
                      <div style={{ fontWeight: 800, color: 'var(--color-navy)' }}>{order.receiving_account_name}</div>
                    </div>
                    <div>
                      <span className="summary-label">Account Number</span>
                      <div style={{ fontWeight: 800, color: 'var(--color-navy)' }}>
                        <code>{order.receiving_account_number}</code>
                      </div>
                    </div>
                  </div>
                )}
              </div>
            </div>

            {/* Customer Submitted Evidence Card */}
            <div className="admin-card">
              <h2 className="admin-card-title">Customer Submitted Transfer Proof</h2>
              {evidence ? (
                <div>
                  <div className="payment-summary-grid" style={{ marginBottom: '16px' }}>
                    <div>
                      <span className="summary-label">Customer Narration / Bank Ref</span>
                      <div className="summary-value">
                        <code style={{ fontSize: '0.95rem', fontWeight: 800, color: 'var(--color-blue)' }}>
                          {evidence.transfer_reference}
                        </code>
                      </div>
                    </div>
                    <div>
                      <span className="summary-label">Customer Declared Amount</span>
                      <div className="summary-value" style={{ fontWeight: 800 }}>
                        ₦{evidence.amount_declared_naira}
                      </div>
                    </div>
                    <div>
                      <span className="summary-label">Upload Timestamp</span>
                      <div className="summary-value">{evidence.uploaded_at || 'Recorded'}</div>
                    </div>
                    <div>
                      <span className="summary-label">Attached Document</span>
                      <div className="summary-value">
                        {evidence.download_url ? (
                          <a
                            href={evidence.download_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="btn-outline"
                            style={{ padding: '2px 10px', fontSize: '0.75rem', display: 'inline-flex', alignItems: 'center', gap: '4px' }}
                          >
                            ⬇ Download File ({Math.round((evidence.receipt_file_size || 0) / 1024)} KB)
                          </a>
                        ) : (
                          <span style={{ color: 'var(--color-muted)' }}>No file attached</span>
                        )}
                      </div>
                    </div>
                  </div>

                  {/* Image Preview if JPG/PNG */}
                  {evidence.receipt_file_path && evidence.receipt_file_mime?.startsWith('image/') && evidence.download_url && (
                    <div className="receipt-preview-container">
                      <img
                        src={evidence.download_url}
                        alt="Customer Bank Transfer Receipt"
                        className="receipt-thumbnail"
                        onClick={() => setModalImage(evidence.download_url || null)}
                      />
                      <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)', marginTop: '4px' }}>
                        Click image to zoom in high resolution
                      </div>
                    </div>
                  )}
                </div>
              ) : (
                <div style={{ color: 'var(--color-muted)', fontSize: '0.9rem', padding: '16px 0' }}>
                  No payment evidence has been uploaded for this order yet.
                </div>
              )}
            </div>

            {/* Order Items Table */}
            <div className="admin-card">
              <h2 className="admin-card-title">Order Line Items ({items.length})</h2>
              <div className="admin-table-wrapper">
                <table className="admin-table">
                  <thead>
                    <tr>
                      <th>Product</th>
                      <th>Qty</th>
                      <th>Unit Price</th>
                      <th style={{ textAlign: 'right' }}>Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    {items.map((item) => (
                      <tr key={item.id}>
                        <td style={{ fontWeight: 600 }}>{item.product_name}</td>
                        <td>{item.quantity}</td>
                        <td>₦{item.unit_price_naira}</td>
                        <td style={{ textAlign: 'right', fontWeight: 800 }}>₦{item.line_total_naira}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          {/* Right Column: Staff Verification / Rejection Controls */}
          <div className="payment-review-right">
            {/* Status Card if Already Paid */}
            {isPaid && (
              <div className="verified-success-card">
                <div style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '8px' }}>
                  <span style={{ fontSize: '1.5rem' }}>✅</span>
                  <h3 style={{ margin: 0, color: 'var(--color-navy)', fontSize: '1.1rem', fontWeight: 800 }}>
                    Payment Verified & Locked
                  </h3>
                </div>
                <p style={{ fontSize: '0.85rem', color: 'var(--color-ink)', margin: '0 0 16px 0', lineHeight: 1.5 }}>
                  This order was independently verified and settled into ASATECHUB corporate funds on <b>{order.paid_at}</b>.
                </p>
                {verificationHistory.filter(v => v.action === 'approved').slice(0, 1).map((v) => (
                  <div key={v.id} style={{ background: '#FFFFFF', padding: '12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', fontSize: '0.8rem' }}>
                    <div><b>Receiving Bank:</b> {v.receiving_bank_name}</div>
                    <div><b>Receiving Account:</b> <code>{v.receiving_account_number}</code></div>
                    <div><b>Official Bank Tx ID:</b> <code>{v.bank_transaction_id}</code></div>
                    <div><b>Verified By:</b> {v.staff_name}</div>
                    {v.staff_note && <div style={{ marginTop: '4px', fontStyle: 'italic' }}>Note: {v.staff_note}</div>}
                  </div>
                ))}
              </div>
            )}

            {/* Verification Form if Pending */}
            {isPending && (
              <div className="admin-card">
                <h2 className="admin-card-title">Independent Bank Verification</h2>
                <p style={{ fontSize: '0.8rem', color: 'var(--color-muted)', margin: '0 0 16px 0', lineHeight: 1.4 }}>
                  Compare with official bank portal statement. Never approve based on customer screenshot alone.
                </p>

                <form onSubmit={handleVerifySubmit}>
                  {/* Receiving Bank Name */}
                  <div className="form-group" style={{ marginBottom: '14px' }}>
                    <label className="form-label">
                      Receiving Bank Name
                      {!order.is_legacy && <span style={{ fontSize: '0.7rem', color: 'var(--color-muted)' }}> (Locked to Order Snapshot)</span>}
                    </label>
                    <input
                      type="text"
                      className="form-input"
                      value={verifyForm.data.receiving_bank_name}
                      readOnly={!order.is_legacy}
                      onChange={(e) => verifyForm.setData('receiving_bank_name', e.target.value)}
                      required
                    />
                    {verifyForm.errors.receiving_bank_name && (
                      <div className="form-error">{verifyForm.errors.receiving_bank_name}</div>
                    )}
                  </div>

                  {/* Receiving Account Number */}
                  <div className="form-group" style={{ marginBottom: '14px' }}>
                    <label className="form-label">
                      Receiving Account Number
                      {!order.is_legacy && <span style={{ fontSize: '0.7rem', color: 'var(--color-muted)' }}> (Locked to Order Snapshot)</span>}
                    </label>
                    <input
                      type="text"
                      className="form-input"
                      value={verifyForm.data.receiving_account_number}
                      readOnly={!order.is_legacy}
                      onChange={(e) => verifyForm.setData('receiving_account_number', e.target.value)}
                      required
                    />
                    {verifyForm.errors.receiving_account_number && (
                      <div className="form-error">{verifyForm.errors.receiving_account_number}</div>
                    )}
                  </div>

                  {/* Official Bank Transaction ID */}
                  <div className="form-group" style={{ marginBottom: '14px' }}>
                    <label className="form-label">
                      Official Bank Transaction ID / Session ID <span style={{ color: 'var(--color-danger)' }}>*</span>
                    </label>
                    <input
                      type="text"
                      className="form-input"
                      placeholder="e.g. FBN1234567890ABCD"
                      value={verifyForm.data.bank_transaction_id}
                      onChange={(e) => verifyForm.setData('bank_transaction_id', e.target.value)}
                      required
                    />
                    <span style={{ fontSize: '0.7rem', color: 'var(--color-muted)' }}>
                      Must be copied from ASATECHUB corporate bank statement or alert.
                    </span>
                    {verifyForm.errors.bank_transaction_id && (
                      <div className="form-error">{verifyForm.errors.bank_transaction_id}</div>
                    )}
                  </div>

                  {/* Verified Amount */}
                  <div className="form-group" style={{ marginBottom: '14px' }}>
                    <label className="form-label">
                      Verified Payable Amount (₦) <span style={{ color: 'var(--color-danger)' }}>*</span>
                    </label>
                    <input
                      type="text"
                      className="form-input"
                      value={`₦${order.total_amount_naira}`}
                      disabled
                      style={{ background: 'var(--color-surface-alt)', fontWeight: 800 }}
                    />
                    {verifyForm.errors.verified_amount_kobo && (
                      <div className="form-error">{verifyForm.errors.verified_amount_kobo}</div>
                    )}
                  </div>

                  {/* Staff Reconciliation Note */}
                  <div className="form-group" style={{ marginBottom: '16px' }}>
                    <label className="form-label">
                      Staff Note {order.is_legacy ? <span style={{ color: 'var(--color-danger)' }}>* (Mandatory for Legacy Order)</span> : '(Optional)'}
                    </label>
                    <textarea
                      className="form-input"
                      rows={2}
                      placeholder={order.is_legacy ? 'Specify how receiving bank and transfer were verified...' : 'Optional internal verification notes...'}
                      value={verifyForm.data.staff_note}
                      onChange={(e) => verifyForm.setData('staff_note', e.target.value)}
                      required={order.is_legacy}
                    />
                    {verifyForm.errors.staff_note && (
                      <div className="form-error">{verifyForm.errors.staff_note}</div>
                    )}
                  </div>

                  {/* Mandatory Attestation Checkbox */}
                  <div className="attestation-box">
                    <label className="attestation-label">
                      <input
                        type="checkbox"
                        checked={verifyForm.data.staff_attestation}
                        onChange={(e) => verifyForm.setData('staff_attestation', e.target.checked)}
                        className="attestation-checkbox"
                        required
                      />
                      <span>
                        <b>Mandatory Staff Attestation:</b> I explicitly confirm that I have independently inspected ASATECHUB's official receiving bank statement or online portal, verified the credit of <b>₦{order.total_amount_naira}</b>, and validated the transaction reference before approving.
                      </span>
                    </label>
                    {verifyForm.errors.staff_attestation && (
                      <div className="form-error" style={{ marginTop: '8px' }}>{verifyForm.errors.staff_attestation}</div>
                    )}
                  </div>

                  {/* Verify Action Button */}
                  <button
                    type="submit"
                    className="btn-primary"
                    disabled={verifyForm.processing || !verifyForm.data.staff_attestation}
                    style={{ width: '100%', minHeight: '44px', fontSize: '0.95rem', fontWeight: 800, marginTop: '16px' }}
                  >
                    {verifyForm.processing ? 'Verifying Credit...' : '✓ Approve & Mark Order Paid'}
                  </button>
                </form>

                {/* Toggle Rejection Drawer */}
                <div style={{ marginTop: '20px', paddingTop: '16px', borderTop: '1px solid var(--color-border)', textAlign: 'center' }}>
                  <button
                    type="button"
                    className="btn-outline"
                    style={{ color: 'var(--color-danger)', borderColor: 'var(--color-danger)', minHeight: '36px', fontSize: '0.85rem' }}
                    onClick={() => setShowRejectForm(!showRejectForm)}
                  >
                    {showRejectForm ? '▲ Hide Rejection Options' : '✕ Reject Evidence / Request Resubmission'}
                  </button>
                </div>

                {/* Rejection Form */}
                {showRejectForm && (
                  <form onSubmit={handleRejectSubmit} className="rejection-form-container">
                    <h3 style={{ fontSize: '0.95rem', fontWeight: 800, color: 'var(--color-danger)', margin: '0 0 12px 0' }}>
                      Reject Payment Evidence
                    </h3>

                    <div className="form-group" style={{ marginBottom: '12px' }}>
                      <label className="form-label">Rejection Reason</label>
                      <select
                        className="form-input"
                        value={rejectForm.data.rejection_reason}
                        onChange={(e) => rejectForm.setData('rejection_reason', e.target.value)}
                      >
                        <option value="transfer_not_found">Transfer not found on bank statement</option>
                        <option value="amount_mismatch">Transferred amount does not match payable total</option>
                        <option value="receipt_unclear">Receipt image is unreadable / illegible</option>
                        <option value="wrong_reference">Narration missing or incorrect reference</option>
                      </select>
                      {rejectForm.errors.rejection_reason && (
                        <div className="form-error">{rejectForm.errors.rejection_reason}</div>
                      )}
                    </div>

                    <div className="form-group" style={{ marginBottom: '16px' }}>
                      <label className="form-label">Customer Explanation Note</label>
                      <textarea
                        className="form-input"
                        rows={2}
                        placeholder="Provide details for customer to correct and resubmit..."
                        value={rejectForm.data.staff_note}
                        onChange={(e) => rejectForm.setData('staff_note', e.target.value)}
                      />
                    </div>

                    <button
                      type="submit"
                      className="btn-danger"
                      disabled={rejectForm.processing}
                      style={{ width: '100%', minHeight: '40px', fontWeight: 800 }}
                    >
                      {rejectForm.processing ? 'Rejecting...' : 'Confirm Rejection'}
                    </button>
                  </form>
                )}
              </div>
            )}
          </div>
        </div>

        {/* Modal Image Zoom */}
        {modalImage && (
          <div className="receipt-modal-backdrop" onClick={() => setModalImage(null)}>
            <div className="receipt-modal-content" onClick={(e) => e.stopPropagation()}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '12px' }}>
                <h3 style={{ margin: 0, color: 'var(--color-navy)', fontSize: '1rem' }}>Attached Payment Receipt</h3>
                <button type="button" className="btn-secondary" onClick={() => setModalImage(null)}>Close ✕</button>
              </div>
              <img src={modalImage} alt="Payment Receipt Zoom" style={{ maxWidth: '100%', maxHeight: '80vh', objectFit: 'contain' }} />
            </div>
          </div>
        )}
      </div>
    </AdminLayout>
  );
}
