import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import StorefrontLayout from '../../Layouts/StorefrontLayout';

interface OrderItem {
  id: number;
  product_name: string;
  product_spec_summary: string;
  unit_price_naira: string;
  quantity: number;
  line_total_naira: string;
}

interface StatusHistoryItem {
  id: number;
  status_type: string;
  to_status: string;
  delay_reason?: string | null;
  new_eta?: string | null;
  customer_message: string;
  created_at: string;
}

interface DeliveryProblemSummary {
  reference: string;
  problem_type: string;
  problem_type_label: string;
  affected_product_name: string | null;
  description: string;
  status: string;
  is_open: boolean;
  triage_decision: string | null;
  customer_resolution_note: string | null;
  created_at: string | null;
  resolved_at: string | null;
  evidence_files: Array<{
    index: number;
    name: string;
    download_url: string;
  }>;
}

interface BankDetails {
  bank_name?: string;
  account_name?: string;
  account_number?: string;
  reference: string;
  amount_naira: string;
  is_legacy?: boolean;
  support_email?: string | null;
  support_phone?: string | null;
}

interface OrderDetailProps {
  order: {
    reference: string;
    customer_name: string;
    customer_email: string;
    customer_phone: string;
    fulfilment_type: 'delivery' | 'collection';
    delivery_address: string | null;
    subtotal_naira: string;
    delivery_fee_naira: string;
    total_amount_naira: string;
    payment_status: string;
    evidence_review_status: string;
    fulfilment_status: string;
    stock_reservation_status: string;
    created_at: string;
    expires_at: string | null;
    paid_at: string | null;
    dispatched_at?: string | null;
    delivered_at?: string | null;
    received_by_name?: string | null;
    customer_confirmed_receipt_at?: string | null;
    collected_at?: string | null;
    is_delayed?: boolean;
    delay_reason?: string | null;
    delay_reason_label?: string | null;
    delay_new_eta?: string | null;
    promised_eta?: string | null;
    delay_customer_message?: string | null;
    delayed_at?: string | null;
    failed_attempts_count?: number;
    fulfilment_cycle?: string;
    courier_name?: string | null;
    courier_tracking_reference?: string | null;
    collection_code?: string | null;
    collection_code_expires_at?: string | null;
    pickup_location?: string | null;
    cancelled_at?: string | null;
    cancellation_requested?: boolean;
    cancellation_request_reason?: string | null;
    is_overdue: boolean;
    items: OrderItem[];
    history: StatusHistoryItem[];
    delivery_problems?: DeliveryProblemSummary[];
  };
  bankDetails: BankDetails | null;
  canSubmitEvidence: boolean;
  canCancel: boolean;
  canRequestCancel: boolean;
  canConfirmDeliveryReceived?: boolean;
  canReportDeliveryProblem?: boolean;
  hasOpenDeliveryProblem?: boolean;
  receiptAvailable: boolean;
  isAuthorizedGuest?: boolean;
}

export default function OrderDetail({
  order,
  bankDetails,
  canSubmitEvidence,
  canCancel,
  canRequestCancel,
  canConfirmDeliveryReceived = false,
  canReportDeliveryProblem = false,
  hasOpenDeliveryProblem = false,
  receiptAvailable,
}: OrderDetailProps) {
  const [transferRef, setTransferRef] = useState('');
  const [declaredAmount, setDeclaredAmount] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [copiedField, setCopiedField] = useState<string | null>(null);
  const [submittingEvidence, setSubmittingEvidence] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  // Delivery problem reporting state (Stage 4.2)
  const [showProblemForm, setShowProblemForm] = useState(false);
  const [problemType, setProblemType] = useState('wrong_item');
  const [affectedItemId, setAffectedItemId] = useState('');
  const [problemDesc, setProblemDesc] = useState('');
  const [problemFiles, setProblemFiles] = useState<FileList | null>(null);
  const [submittingProblem, setSubmittingProblem] = useState(false);
  const [problemErrors, setProblemErrors] = useState<Record<string, string>>({});
  const [confirmingDelivery, setConfirmingDelivery] = useState(false);

  const copyToClipboard = (text: string, field: string) => {
    navigator.clipboard.writeText(text);
    setCopiedField(field);
    setTimeout(() => setCopiedField(null), 2000);
  };

  const handleEvidenceSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setErrors({});
    setSubmittingEvidence(true);

    const formData = new FormData();
    formData.append('transfer_reference', transferRef);
    formData.append('amount_declared_kobo', (parseFloat(declaredAmount || '0') * 100).toString());
    if (file) {
      formData.append('receipt_file', file);
    }

    router.post(`/orders/${order.reference}/evidence`, formData, {
      onError: (err) => {
        setErrors(err as Record<string, string>);
        setSubmittingEvidence(false);
      },
      onSuccess: () => {
        setSubmittingEvidence(false);
        setTransferRef('');
        setDeclaredAmount('');
        setFile(null);
      },
    });
  };

  const handleCancel = () => {
    if (confirm('Are you sure you want to cancel this order? Reserved items will be released back to inventory.')) {
      router.post(`/orders/${order.reference}/cancel`);
    }
  };

  const handleConfirmDeliveryReceived = () => {
    setConfirmingDelivery(true);
    router.post(
      `/orders/${order.reference}/confirm-delivery`,
      {},
      {
        preserveScroll: true,
        onFinish: () => setConfirmingDelivery(false),
      }
    );
  };

  const handleProblemSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setProblemErrors({});
    setSubmittingProblem(true);

    const formData = new FormData();
    formData.append('problem_type', problemType);
    if (affectedItemId) {
      formData.append('affected_order_item_id', affectedItemId);
    }
    formData.append('description', problemDesc);
    if (problemFiles) {
      Array.from(problemFiles).slice(0, 3).forEach((f, idx) => {
        formData.append(`evidence_files[${idx}]`, f);
      });
    }

    router.post(`/orders/${order.reference}/delivery-problems`, formData, {
      preserveScroll: true,
      onError: (err) => {
        setProblemErrors(err as Record<string, string>);
        setSubmittingProblem(false);
      },
      onSuccess: () => {
        setSubmittingProblem(false);
        setShowProblemForm(false);
        setProblemDesc('');
        setProblemFiles(null);
      },
    });
  };

  return (
    <StorefrontLayout>
      <Head title={`Order ${order.reference} — ASATECHUB`} />

      <div className="storefront-container">
        {/* Delayed Parallel Banner (Stage 4.2) */}
        {order.is_delayed && (
          <div
            role="status"
            style={{
              marginBottom: '24px',
              background: '#FFFBEB',
              border: '2px solid #F59E0B',
              borderRadius: 'var(--radius-md)',
              padding: '18px 20px',
              color: '#78350F',
            }}
          >
            <strong style={{ display: 'block', fontSize: '1rem', color: '#92400E', marginBottom: '6px' }}>
              ⚠ Delivery Update — Delayed
            </strong>
            <div style={{ fontSize: '14px', lineHeight: 1.5 }}>
              <div><strong>Reason:</strong> {order.delay_reason_label || 'Operational delay'}</div>
              <div>
                {order.promised_eta && <span>Previous ETA: {order.promised_eta} • </span>}
                <strong>New Estimated Date:</strong> {order.delay_new_eta || 'To be confirmed'}
              </div>
              {order.delay_customer_message && (
                <p style={{ margin: '8px 0 0 0' }}>{order.delay_customer_message}</p>
              )}
            </div>
          </div>
        )}

        {/* Cancellation Requested Banner */}
        {order.cancellation_requested && (
          <div className="notice-box info" style={{ marginBottom: '24px', background: '#EFF6FF', border: '1px solid #BFDBFE', borderRadius: 'var(--radius-sm)', padding: '16px', color: '#1E40AF' }}>
            <strong style={{ display: 'block', marginBottom: '4px' }}>Cancellation Request Under Review</strong>
            <span>You have requested cancellation for this order. ASATECHUB staff will inspect bank transfer records before concluding.</span>
          </div>
        )}

        {/* Expired Order Guidance Banner */}
        {order.payment_status === 'expired' && (
          <div className="danger-box" role="alert" style={{ marginBottom: '24px' }}>
            <strong style={{ display: 'block', marginBottom: '6px' }}>Order Expired — Reserved Stock Released</strong>
            <p style={{ margin: '0 0 12px 0', fontSize: '14px' }}>
              This order expired after the 24-hour payment window elapsed, and its reserved inventory has been released.{' '}
              <strong>Do NOT pay using expired reference {order.reference}.</strong> Place a new order to receive a fresh payment reference and confirm live availability.
            </p>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: '10px' }}>
              <Link
                href="/shop"
                className="btn-primary"
                style={{ minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center', padding: '0 16px' }}
              >
                Place a Fresh Order
              </Link>
              <Link
                href="/orders/track"
                className="btn-outline"
                style={{ minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center', padding: '0 16px' }}
              >
                Track Another Order
              </Link>
            </div>
          </div>
        )}

        {/* Header Breadcrumb & Actions */}
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '24px', flexWrap: 'wrap', gap: '12px' }}>
          <div>
            <span style={{ fontSize: '13px', color: 'var(--color-muted)' }}>Order Reference</span>
            <h1 style={{ fontSize: '1.75rem', fontWeight: 900, color: 'var(--color-navy)', margin: 0 }}>
              {order.reference}
            </h1>
          </div>

          <div style={{ display: 'flex', gap: '8px', alignItems: 'center' }}>
            {receiptAvailable && (
              <a
                href={`/orders/${order.reference}/receipt`}
                className="btn-primary"
                target="_blank"
                rel="noreferrer"
              >
                📄 View / Print Official Receipt
              </a>
            )}

            {canCancel && (
              <button type="button" className="btn-danger" onClick={handleCancel}>
                Cancel Order
              </button>
            )}

            {canRequestCancel && (
              <button type="button" className="btn-secondary" onClick={handleCancel}>
                Request Cancellation
              </button>
            )}
          </div>
        </div>

        {/* Status Highlights Grid */}
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: '16px', marginBottom: '32px' }}>
          <div style={{ background: 'var(--color-surface)', padding: '16px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
            <span style={{ fontSize: '12px', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>
              Payment Status
            </span>
            <div style={{ marginTop: '6px' }}>
              {order.payment_status === 'awaiting_payment' && (
                <span className="badge badge-waiting">⏳ Awaiting Payment</span>
              )}
              {order.payment_status === 'verification_pending' && (
                <span className="badge badge-pending">🔍 Verification Pending</span>
              )}
              {order.payment_status === 'paid' && (
                <span className="badge badge-paid">✓ Verified Paid</span>
              )}
              {order.payment_status === 'expired' && (
                <span className="badge badge-expired">✕ Expired</span>
              )}
              {order.payment_status === 'refunded' && (
                <span className="badge badge-rejected">Refunded</span>
              )}
            </div>
          </div>

          <div style={{ background: 'var(--color-surface)', padding: '16px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
            <span style={{ fontSize: '12px', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>
              Fulfilment Stage
            </span>
            <div style={{ marginTop: '6px', display: 'flex', flexWrap: 'wrap', gap: '6px' }}>
              <span className="badge badge-waiting">
                {order.fulfilment_status.replace(/_/g, ' ').toUpperCase()}
              </span>
              {order.is_delayed && (
                <span className="badge" style={{ background: '#FEF3C7', color: '#92400E' }}>
                  DELAYED
                </span>
              )}
            </div>
          </div>

          <div style={{ background: 'var(--color-surface)', padding: '16px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
            <span style={{ fontSize: '12px', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>
              Total Payable
            </span>
            <div style={{ marginTop: '4px', fontSize: '18px', fontWeight: 900, color: 'var(--color-navy)' }}>
              ₦{order.total_amount_naira}
            </div>
          </div>

          <div style={{ background: 'var(--color-surface)', padding: '16px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
            <span style={{ fontSize: '12px', color: 'var(--color-muted)', fontWeight: 700, textTransform: 'uppercase' }}>
              Order Created
            </span>
            <div style={{ marginTop: '4px', fontSize: '14px', color: 'var(--color-ink)', fontWeight: 600 }}>
              {order.created_at}
            </div>
          </div>
        </div>

        {/* Secure Customer Collection Pickup Card (Stage 4.1) */}
        {order.fulfilment_type === 'collection' && order.collection_code && (
          <div style={{
            background: 'linear-gradient(135deg, #050B50 0%, #0737A6 100%)',
            color: '#FFFFFF',
            borderRadius: 'var(--radius-lg)',
            padding: '28px',
            marginBottom: '32px',
            boxShadow: '0 10px 25px -5px rgba(5, 11, 80, 0.25)',
            border: '2px solid var(--color-cyan)',
          }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', flexWrap: 'wrap', gap: '16px' }}>
              <div>
                <span style={{ background: 'rgba(0, 200, 248, 0.2)', color: 'var(--color-cyan)', padding: '4px 12px', borderRadius: '20px', fontSize: '12px', fontWeight: 800, textTransform: 'uppercase', letterSpacing: '0.05em' }}>
                  ✓ Ready for Pickup
                </span>
                <h2 style={{ fontSize: '1.5rem', fontWeight: 900, color: '#FFFFFF', margin: '12px 0 6px 0' }}>
                  Your Pickup Code
                </h2>
                <p style={{ margin: 0, color: '#E2E8F0', fontSize: '14px', maxWidth: '520px' }}>
                  Present this secret 6-digit code and a valid government photo ID at the ASATECHUB Kaduna Centre collection counter.
                </p>
              </div>

              <div style={{ textAlign: 'center', background: 'rgba(255, 255, 255, 0.1)', padding: '16px 24px', borderRadius: 'var(--radius-md)', border: '1px solid rgba(255, 255, 255, 0.2)' }}>
                <span style={{ fontSize: '11px', textTransform: 'uppercase', letterSpacing: '0.1em', color: 'var(--color-cyan)', fontWeight: 800, display: 'block', marginBottom: '4px' }}>
                  Single-Use Code
                </span>
                <div style={{ fontSize: '2.5rem', fontWeight: 900, letterSpacing: '0.2em', fontFamily: 'monospace', color: '#FFFFFF' }}>
                  {order.collection_code}
                </div>
                <button
                  type="button"
                  style={{
                    marginTop: '8px',
                    background: 'var(--color-cyan)',
                    color: 'var(--color-navy)',
                    border: 'none',
                    fontWeight: 800,
                    fontSize: '12px',
                    padding: '6px 14px',
                    borderRadius: 'var(--radius-sm)',
                    cursor: 'pointer',
                  }}
                  onClick={() => copyToClipboard(order.collection_code!, 'pickup_code')}
                >
                  {copiedField === 'pickup_code' ? '✓ Copied to Clipboard' : '📋 Copy Code'}
                </button>
              </div>
            </div>

            <div style={{ marginTop: '20px', paddingTop: '16px', borderTop: '1px solid rgba(255, 255, 255, 0.15)', display: 'flex', gap: '24px', flexWrap: 'wrap', fontSize: '13px', color: '#CBD5E1' }}>
              <div>
                <strong style={{ color: '#FFFFFF' }}>📍 Collection Location:</strong> {order.pickup_location || 'ASATECHUB Kaduna Centre, Kaduna State, Nigeria'}
              </div>
              {order.collection_code_expires_at && (
                <div>
                  <strong style={{ color: '#FFFFFF' }}>⏰ Valid Until:</strong> {order.collection_code_expires_at}
                </div>
              )}
            </div>
          </div>
        )}

        {/* Courier Dispatch Card (Stage 4.1) */}
        {order.fulfilment_type === 'delivery' && (order.fulfilment_status === 'shipped' || order.fulfilment_status === 'delivered') && (
          <div style={{
            background: 'var(--color-surface)',
            border: '2px solid var(--color-blue)',
            borderRadius: 'var(--radius-lg)',
            padding: '24px',
            marginBottom: '32px',
          }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '10px', marginBottom: '12px' }}>
              <span style={{ fontSize: '1.5rem' }}>🚚</span>
              <h2 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: 0 }}>
                {order.fulfilment_status === 'delivered' ? 'Package Delivered' : 'Package Dispatched via Courier'}
              </h2>
            </div>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '16px', background: 'var(--color-surface-alt)', padding: '16px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
              <div>
                <span style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>Courier Service</span>
                <div style={{ fontWeight: 800, color: 'var(--color-navy)', fontSize: '15px' }}>{order.courier_name || 'Standard Courier'}</div>
              </div>
              <div>
                <span style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>Tracking Reference</span>
                <div style={{ fontWeight: 800, color: 'var(--color-ink)', fontSize: '15px' }}>{order.courier_tracking_reference || 'N/A'}</div>
              </div>
              <div>
                <span style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>Dispatch Timestamp</span>
                <div style={{ fontWeight: 700, color: 'var(--color-ink)', fontSize: '14px' }}>{order.dispatched_at || 'Recorded'}</div>
              </div>
              {order.promised_eta && (
                <div>
                  <span style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>Estimated Delivery</span>
                  <div style={{ fontWeight: 700, color: 'var(--color-ink)', fontSize: '14px' }}>{order.promised_eta}</div>
                </div>
              )}
            </div>

            {order.fulfilment_status === 'delivered' && (
              <div style={{ marginTop: '16px', padding: '14px', borderRadius: 'var(--radius-md)', background: '#F0FDF4', border: '1px solid #BBF7D0' }}>
                <div style={{ fontWeight: 800, color: '#166534', marginBottom: '4px' }}>
                  ✓ Delivered on {order.delivered_at || 'Recorded'}
                  {order.received_by_name && ` • Received by: ${order.received_by_name}`}
                </div>
                {order.customer_confirmed_receipt_at ? (
                  <div style={{ fontSize: '13px', color: '#15803D' }}>
                    Receipt confirmed on {order.customer_confirmed_receipt_at}.
                  </div>
                ) : (
                  canConfirmDeliveryReceived && (
                    <div style={{ marginTop: '10px', display: 'flex', flexWrap: 'wrap', gap: '10px', alignItems: 'center' }}>
                      <button
                        type="button"
                        className="btn-primary"
                        style={{ minHeight: '44px' }}
                        disabled={confirmingDelivery}
                        onClick={handleConfirmDeliveryReceived}
                      >
                        {confirmingDelivery ? 'Confirming...' : 'Confirm Delivery Received'}
                      </button>
                      {canReportDeliveryProblem && (
                        <button
                          type="button"
                          className="btn-secondary"
                          style={{ minHeight: '44px' }}
                          onClick={() => setShowProblemForm(true)}
                        >
                          Report a Delivery Problem
                        </button>
                      )}
                    </div>
                  )
                )}
              </div>
            )}
          </div>
        )}

        {/* Report a Delivery Problem & Problem History Card (Stage 4.2) */}
        {(canReportDeliveryProblem || (order.delivery_problems && order.delivery_problems.length > 0)) && (
          <div style={{ background: 'var(--color-surface)', padding: '24px', borderRadius: 'var(--radius-lg)', border: '1px solid var(--color-border)', marginBottom: '32px' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '12px', marginBottom: '16px' }}>
              <div>
                <h2 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: 0 }}>
                  Delivery Problems &amp; Resolution
                </h2>
                <p style={{ margin: '4px 0 0 0', fontSize: '13px', color: 'var(--color-muted)' }}>
                  Report a wrong item, damaged parcel, or missing delivery for staff triage.
                </p>
              </div>
              {canReportDeliveryProblem && !showProblemForm && (
                <button
                  type="button"
                  className="btn-secondary"
                  style={{ minHeight: '44px' }}
                  onClick={() => setShowProblemForm(true)}
                >
                  Report a Delivery Problem
                </button>
              )}
              {hasOpenDeliveryProblem && (
                <span className="badge badge-pending">Open Problem Report Under Review</span>
              )}
            </div>

            {showProblemForm && canReportDeliveryProblem && (
              <form
                onSubmit={handleProblemSubmit}
                style={{ padding: '18px', background: 'var(--color-surface-alt)', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)', marginBottom: '20px' }}
              >
                {Object.keys(problemErrors).length > 0 && (
                  <div className="danger-box" style={{ marginBottom: '12px' }}>
                    <ul style={{ margin: 0, paddingLeft: '18px', fontSize: '13px' }}>
                      {Object.entries(problemErrors).map(([k, err]) => (
                        <li key={k}>{err}</li>
                      ))}
                    </ul>
                  </div>
                )}

                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: '14px', marginBottom: '12px' }}>
                  <div>
                    <label htmlFor="problem-type-select" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                      What happened? *
                    </label>
                    <select
                      id="problem-type-select"
                      value={problemType}
                      onChange={(e) => setProblemType(e.target.value)}
                      style={{ width: '100%', minHeight: '44px', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                    >
                      <option value="wrong_item">Wrong item delivered</option>
                      <option value="damaged_item">Damaged item or packaging on arrival</option>
                      <option value="order_not_received">Order not received</option>
                      <option value="missing_item">Missing item from order</option>
                      <option value="collection_issue">Problem noticed at collection</option>
                      <option value="other">Other issue</option>
                    </select>
                  </div>

                  <div>
                    <label htmlFor="problem-item-select" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                      Affected Item (Optional)
                    </label>
                    <select
                      id="problem-item-select"
                      value={affectedItemId}
                      onChange={(e) => setAffectedItemId(e.target.value)}
                      style={{ width: '100%', minHeight: '44px', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                    >
                      <option value="">Whole order / Not specific</option>
                      {order.items.map((item) => (
                        <option key={item.id} value={item.id}>{item.product_name} (Qty: {item.quantity})</option>
                      ))}
                    </select>
                  </div>
                </div>

                <div style={{ marginBottom: '12px' }}>
                  <label htmlFor="problem-desc" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                    Describe the problem *
                  </label>
                  <textarea
                    id="problem-desc"
                    rows={3}
                    required
                    minLength={10}
                    placeholder="Explain what arrived, condition on arrival, or why the order was not received..."
                    value={problemDesc}
                    onChange={(e) => setProblemDesc(e.target.value)}
                    style={{ width: '100%', padding: '10px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                  />
                </div>

                <div style={{ marginBottom: '14px' }}>
                  <label htmlFor="problem-files" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                    Upload Photos / Evidence (Optional, up to 3 JPG/PNG/PDF files)
                  </label>
                  <input
                    id="problem-files"
                    type="file"
                    multiple
                    accept="image/jpeg,image/png,application/pdf"
                    onChange={(e) => setProblemFiles(e.target.files)}
                    style={{ width: '100%', minHeight: '44px', padding: '8px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', background: '#FFFFFF' }}
                  />
                </div>

                <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                  <button type="submit" className="btn-primary" style={{ minHeight: '44px' }} disabled={submittingProblem}>
                    {submittingProblem ? 'Submitting Report...' : 'Submit Delivery Problem'}
                  </button>
                  <button type="button" className="btn-outline" style={{ minHeight: '44px' }} onClick={() => setShowProblemForm(false)}>
                    Cancel
                  </button>
                </div>
              </form>
            )}

            {order.delivery_problems && order.delivery_problems.length > 0 && (
              <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
                {order.delivery_problems.map((prob) => (
                  <div key={prob.reference} style={{ border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '14px' }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', flexWrap: 'wrap', gap: '8px', marginBottom: '6px' }}>
                      <strong style={{ color: 'var(--color-navy)' }}>{prob.reference} • {prob.problem_type_label}</strong>
                      <span className="badge" style={{ background: prob.is_open ? '#FEF3C7' : '#DCFCE7', color: prob.is_open ? '#92400E' : '#166534' }}>
                        {prob.status.replace(/_/g, ' ').toUpperCase()}
                      </span>
                    </div>
                    <p style={{ margin: '0 0 6px 0', fontSize: '14px' }}>{prob.description}</p>
                    {prob.customer_resolution_note && (
                      <div style={{ fontSize: '13px', padding: '8px 10px', background: '#EFF6FF', borderRadius: '6px', marginBottom: '6px' }}>
                        <strong>Staff Update:</strong> {prob.customer_resolution_note}
                      </div>
                    )}
                    <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                      Submitted: {prob.created_at}
                      {prob.triage_decision && ` • Triage Action: ${prob.triage_decision.toUpperCase()}`}
                      {prob.resolved_at && ` • Resolved: ${prob.resolved_at}`}
                    </div>
                    {prob.evidence_files.length > 0 && (
                      <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap', marginTop: '8px' }}>
                        {prob.evidence_files.map((ef) => (
                          <a key={ef.index} href={ef.download_url} target="_blank" rel="noreferrer" className="btn-outline" style={{ minHeight: '44px', display: 'inline-flex', alignItems: 'center', fontSize: '12px' }}>
                            📎 {ef.name}
                          </a>
                        ))}
                      </div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </div>
        )}

        {/* Bank Transfer Instructions Box */}
        {bankDetails && (
          <div style={{ border: '2px solid var(--color-blue)', borderRadius: 'var(--radius-lg)', background: 'var(--color-surface)', padding: '24px', marginBottom: '32px' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '12px' }}>
              <span style={{ fontSize: '1.25rem' }}>🏦</span>
              <h2 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: 0 }}>
                {bankDetails.is_legacy ? 'Historical Payment Instructions' : 'Manual Bank Transfer Instructions'}
              </h2>
            </div>

            {bankDetails.is_legacy ? (
              <div style={{ background: 'var(--color-surface-alt)', padding: '16px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
                <p style={{ fontSize: '14px', color: 'var(--color-ink)', fontWeight: 600, margin: '0 0 8px 0' }}>
                  Payable Amount: ₦{bankDetails.amount_naira} (Order: {bankDetails.reference})
                </p>
                <p style={{ fontSize: '13px', color: 'var(--color-muted)', margin: '0 0 12px 0', lineHeight: 1.5 }}>
                  This order was created prior to receiving-bank snapshotting. To verify the official ASATECHUB receiving account and ensure your transfer is credited accurately, please contact the ASATECHUB Support Desk quoting your order reference (<b>{bankDetails.reference}</b>).
                </p>
                {(bankDetails.support_email || bankDetails.support_phone) && (
                  <div style={{ fontSize: '13px', color: 'var(--color-navy)', fontWeight: 600 }}>
                    {bankDetails.support_email && <span style={{ marginRight: '16px' }}>Email: {bankDetails.support_email}</span>}
                    {bankDetails.support_phone && <span>Phone: {bankDetails.support_phone}</span>}
                  </div>
                )}
              </div>
            ) : (
              <>
                <p style={{ fontSize: '14px', color: 'var(--color-muted)', margin: '0 0 20px 0' }}>
                  Transfer the exact payable amount of <b>₦{bankDetails.amount_naira}</b> to the verified ASATECHUB account below.
                  Please include your order reference (<b>{bankDetails.reference}</b>) as the transfer narration.
                </p>

                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '16px', background: 'var(--color-surface-alt)', padding: '16px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
                  <div>
                    <span style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>Bank Name</span>
                    <div style={{ fontWeight: 800, color: 'var(--color-navy)', fontSize: '15px' }}>{bankDetails.bank_name}</div>
                  </div>

                  <div>
                    <span style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>Account Name</span>
                    <div style={{ fontWeight: 800, color: 'var(--color-navy)', fontSize: '15px' }}>{bankDetails.account_name}</div>
                  </div>

                  <div>
                    <span style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>Account Number</span>
                    <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                      <code style={{ fontSize: '16px', fontWeight: 900 }}>{bankDetails.account_number}</code>
                      <button
                        type="button"
                        className="btn-secondary"
                        style={{ padding: '2px 8px', minHeight: '28px', fontSize: '11px' }}
                        onClick={() => copyToClipboard(bankDetails.account_number || '', 'account')}
                      >
                        {copiedField === 'account' ? '✓ Copied' : 'Copy'}
                      </button>
                    </div>
                  </div>

                  <div>
                    <span style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>Transfer Narration</span>
                    <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                      <code style={{ fontSize: '15px', fontWeight: 900 }}>{bankDetails.reference}</code>
                      <button
                        type="button"
                        className="btn-secondary"
                        style={{ padding: '2px 8px', minHeight: '28px', fontSize: '11px' }}
                        onClick={() => copyToClipboard(bankDetails.reference, 'ref')}
                      >
                        {copiedField === 'ref' ? '✓ Copied' : 'Copy'}
                      </button>
                    </div>
                  </div>
                </div>
              </>
            )}

            <div style={{ marginTop: '16px', fontSize: '12px', color: 'var(--color-muted)' }}>
              ⏰ <b>24-Hour Payment Deadline:</b> Reserved items will be released automatically if payment is not verified by <b>{order.expires_at}</b>.
            </div>
          </div>
        )}

        {/* Evidence Submission Form */}
        {canSubmitEvidence && (
          <div style={{ background: 'var(--color-surface)', padding: '24px', borderRadius: 'var(--radius-lg)', border: '1px solid var(--color-border)', marginBottom: '32px' }}>
            <h2 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 8px 0' }}>
              Submit Payment Evidence
            </h2>
            <p style={{ color: 'var(--color-muted)', fontSize: '14px', margin: '0 0 20px 0' }}>
              Once you have transferred funds, submit your transfer transaction reference and receipt screenshot for verification.
            </p>

            {Object.keys(errors).length > 0 && (
              <div className="danger-box" role="alert" style={{ marginBottom: '16px' }}>
                <ul style={{ margin: '0 0 8px 0', paddingLeft: '20px', fontSize: '13px' }}>
                  {Object.entries(errors).map(([k, err]) => (
                    <li key={k}>{err}</li>
                  ))}
                </ul>
                <p style={{ margin: 0, fontSize: '12px' }}>
                  Check your connection, ensure your transfer proof is a valid JPG, PNG, or PDF file within the size limit, and try again — or contact ASATECHUB quoting reference {order.reference}.
                </p>
              </div>
            )}

            <form onSubmit={handleEvidenceSubmit} style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(260px, 1fr))', gap: '20px' }}>
              <div>
                <label htmlFor="transfer-ref" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                  Bank Transfer Reference / Session ID *
                </label>
                <input
                  id="transfer-ref"
                  type="text"
                  placeholder="e.g. 10000492819284 / NIP transfer ID"
                  value={transferRef}
                  onChange={e => setTransferRef(e.target.value)}
                  style={{ width: '100%', minHeight: '44px', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                  required
                />
              </div>

              <div>
                <label htmlFor="declared-amount" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                  Amount Transferred (₦) *
                </label>
                <input
                  id="declared-amount"
                  type="number"
                  step="0.01"
                  placeholder={order.total_amount_naira.replace(/,/g, '')}
                  value={declaredAmount}
                  onChange={e => setDeclaredAmount(e.target.value)}
                  style={{ width: '100%', minHeight: '44px', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                  required
                />
              </div>

              <div style={{ gridColumn: '1 / -1' }}>
                <label htmlFor="receipt-file" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                  Upload Receipt Screenshot or PDF (Max 5MB)
                </label>
                <input
                  id="receipt-file"
                  type="file"
                  accept="image/jpeg,image/png,application/pdf"
                  onChange={e => setFile(e.target.files?.[0] ?? null)}
                  style={{ width: '100%', padding: '8px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', background: 'var(--color-surface-alt)' }}
                />
              </div>

              <div style={{ gridColumn: '1 / -1' }}>
                <button
                  type="submit"
                  className="btn-accent"
                  style={{ minHeight: '44px', padding: '10px 24px', fontWeight: 800 }}
                  disabled={submittingEvidence}
                >
                  {submittingEvidence ? 'Submitting Evidence...' : 'I Have Made This Transfer →'}
                </button>
                <small style={{ display: 'block', marginTop: '8px', color: 'var(--color-muted)' }}>
                  A screenshot alone does not mark an order Paid. ASATECHUB staff verify incoming bank credits before releasing equipment.
                </small>
              </div>
            </form>
          </div>
        )}

        {/* Order Items Summary */}
        <div style={{ background: 'var(--color-surface)', padding: '24px', borderRadius: 'var(--radius-lg)', border: '1px solid var(--color-border)', marginBottom: '32px' }}>
          <h2 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 16px 0' }}>
            Ordered Items
          </h2>

          <div style={{ overflowX: 'auto' }}>
            <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: '14px' }}>
              <thead>
                <tr style={{ borderBottom: '2px solid var(--color-border)' }}>
                  <th style={{ textAlign: 'left', padding: '10px 8px' }}>Product</th>
                  <th style={{ textAlign: 'center', padding: '10px 8px' }}>Quantity</th>
                  <th style={{ textAlign: 'right', padding: '10px 8px' }}>Unit Price</th>
                  <th style={{ textAlign: 'right', padding: '10px 8px' }}>Line Total</th>
                </tr>
              </thead>
              <tbody>
                {order.items.map(item => (
                  <tr key={item.id} style={{ borderBottom: '1px solid var(--color-border)' }}>
                    <td style={{ padding: '12px 8px' }}>
                      <div style={{ fontWeight: 700, color: 'var(--color-ink)' }}>{item.product_name}</div>
                      <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>{item.product_spec_summary}</div>
                    </td>
                    <td style={{ textAlign: 'center', padding: '12px 8px', fontWeight: 600 }}>
                      {item.quantity}
                    </td>
                    <td style={{ textAlign: 'right', padding: '12px 8px' }}>
                      ₦{item.unit_price_naira}
                    </td>
                    <td style={{ textAlign: 'right', padding: '12px 8px', fontWeight: 700 }}>
                      ₦{item.line_total_naira}
                    </td>
                  </tr>
                ))}
                <tr>
                  <td colSpan={3} style={{ textAlign: 'right', padding: '8px', color: 'var(--color-muted)' }}>Subtotal:</td>
                  <td style={{ textAlign: 'right', padding: '8px', fontWeight: 700 }}>₦{order.subtotal_naira}</td>
                </tr>
                <tr>
                  <td colSpan={3} style={{ textAlign: 'right', padding: '8px', color: 'var(--color-muted)' }}>Fulfilment ({order.fulfilment_type}):</td>
                  <td style={{ textAlign: 'right', padding: '8px', fontWeight: 700 }}>₦{order.delivery_fee_naira}</td>
                </tr>
                <tr style={{ borderTop: '2px solid var(--color-navy)' }}>
                  <td colSpan={3} style={{ textAlign: 'right', padding: '12px 8px', fontWeight: 900, fontSize: '16px', color: 'var(--color-navy)' }}>TOTAL:</td>
                  <td style={{ textAlign: 'right', padding: '12px 8px', fontWeight: 900, fontSize: '16px', color: 'var(--color-navy)' }}>₦{order.total_amount_naira}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        {/* Status Event Timeline */}
        <div style={{ background: 'var(--color-surface)', padding: '24px', borderRadius: 'var(--radius-lg)', border: '1px solid var(--color-border)' }}>
          <h2 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 16px 0' }}>
            Order Event History
          </h2>

          <div className="timeline">
            {order.history.map(item => (
              <div key={item.id} className="timeline-step">
                <div style={{ fontWeight: 700, fontSize: '14px', color: 'var(--color-ink)' }}>
                  {item.customer_message}
                </div>
                <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginTop: '2px' }}>
                  {item.created_at} • Stage: <code>{item.to_status}</code>
                  {item.delay_reason && ` • Delay Reason: ${item.delay_reason.replace(/_/g, ' ')}`}
                  {item.new_eta && ` • Revised ETA: ${item.new_eta}`}
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </StorefrontLayout>
  );
}
