import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';

interface OrderItemData {
  id: number;
  product_id: number;
  product_name: string;
  product_spec_summary: string;
  quantity: number;
  picked_quantity: number;
  is_fully_picked: boolean;
  sku: string;
}

interface StatusHistoryItem {
  id: number;
  status_type?: string;
  from_status: string;
  to_status: string;
  delay_reason?: string | null;
  new_eta?: string | null;
  customer_message: string | null;
  internal_note: string | null;
  actor_role: string;
  created_at: string;
}

interface DeliveryProblemItem {
  id: number;
  reference: string;
  problem_type: string;
  problem_type_label: string;
  affected_order_item_id: number | null;
  affected_product_name: string | null;
  submitted_by_actor_type: string;
  description: string;
  status: string;
  is_open: boolean;
  triage_decision: string | null;
  triage_notes: string | null;
  customer_resolution_note: string | null;
  triaged_by_name: string | null;
  triaged_at: string | null;
  resolved_by_name: string | null;
  resolved_at: string | null;
  created_at: string | null;
  evidence_files: Array<{
    index: number;
    name: string;
    mime: string;
    download_url: string;
  }>;
}

interface CollectionCodeStatusData {
  id: number;
  status: string;
  failed_attempts: number;
  is_locked: boolean;
  locked_until: string | null;
  is_expired: boolean;
  expires_at: string;
}

interface HandoverData {
  id: number;
  collector_name: string;
  collector_phone: string;
  collector_relationship: string | null;
  id_type_presented: string | null;
  id_reference_masked: string | null;
  is_owner_override: boolean;
  owner_override_reason: string | null;
  handed_over_at: string;
  staff_name: string | null;
  notes: string | null;
}

interface FulfilmentShowProps {
  order: {
    id: number;
    reference: string;
    customer_name: string;
    customer_email: string;
    customer_phone: string;
    fulfilment_type: 'delivery' | 'collection';
    delivery_address: string | null;
    delivery_city: string | null;
    delivery_state: string | null;
    fulfilment_status: string;
    stock_reservation_status: string;
    fulfilment_cycle: 'initial' | 'redelivery';
    redelivery_count: number;
    is_delayed: boolean;
    delay_reason: string | null;
    delay_reason_label: string | null;
    delay_new_eta: string | null;
    delay_new_eta_date: string | null;
    promised_eta: string | null;
    promised_eta_date: string | null;
    delay_customer_message: string | null;
    delayed_at: string | null;
    delay_resolved_at: string | null;
    courier_name: string | null;
    courier_tracking_reference: string | null;
    dispatched_at: string | null;
    ready_for_collection_at: string | null;
    failed_attempts_count: number;
    delivered_at: string | null;
    received_by_name: string | null;
    customer_confirmed_receipt_at: string | null;
    collected_at: string | null;
    paid_at: string | null;
    created_at: string;
    total_amount_naira: string;
    items: OrderItemData[];
    history: StatusHistoryItem[];
    can_start_picking: boolean;
    can_pack: boolean;
    can_mark_ready: boolean;
    can_dispatch: boolean;
    can_handover: boolean;
    can_mark_delayed: boolean;
    can_mark_delivered: boolean;
    can_record_failed_attempt: boolean;
    has_open_delivery_problem: boolean;
    can_report_counter_problem: boolean;
  };
  deliveryProblems: DeliveryProblemItem[];
  collectionCodeStatus: CollectionCodeStatusData | null;
  handover: HandoverData | null;
  auth: {
    user: {
      id: number;
      name: string;
      email: string;
    };
    is_owner: boolean;
    is_sales: boolean;
  };
}

export default function FulfilmentShow({ order, deliveryProblems = [], collectionCodeStatus, handover, auth }: FulfilmentShowProps) {
  // Local state for picking updates
  const [pickQuantities, setPickQuantities] = useState<Record<number, number>>(
    Object.fromEntries(order.items.map((i) => [i.id, i.picked_quantity]))
  );
  const [pickLoading, setPickLoading] = useState<Record<number, boolean>>({});

  // Dispatch state
  const [courierName, setCourierName] = useState(order.courier_name || '');
  const [courierTracking, setCourierTracking] = useState('');
  const [promisedEta, setPromisedEta] = useState(order.promised_eta_date || '');
  const [dispatching, setDispatching] = useState(false);

  // Stage 4.2 Delay & Delivery Update state
  const [delayReason, setDelayReason] = useState('courier_transport');
  const [delayNewEta, setDelayNewEta] = useState('');
  const [delayCustomerMsg, setDelayCustomerMsg] = useState('');
  const [delayInternalNote, setDelayInternalNote] = useState('');
  const [submittingDelay, setSubmittingDelay] = useState(false);

  const [updateType, setUpdateType] = useState<'transit_update' | 'failed_attempt' | 'resume_delay'>('transit_update');
  const [updateMessage, setUpdateMessage] = useState('');
  const [updateInternalNote, setUpdateInternalNote] = useState('');
  const [updateEta, setUpdateEta] = useState('');
  const [failureReason, setFailureReason] = useState('');
  const [submittingUpdate, setSubmittingUpdate] = useState(false);

  // Mark Delivered state
  const [deliveredAt, setDeliveredAt] = useState(() => {
    const d = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
  });
  const [receivedByName, setReceivedByName] = useState(order.customer_name || '');
  const [deliveredCustomerMsg, setDeliveredCustomerMsg] = useState('');
  const [submittingDelivered, setSubmittingDelivered] = useState(false);

  // Counter Problem Reporting & Triage state
  const [counterProblemType, setCounterProblemType] = useState('collection_issue');
  const [counterProblemDesc, setCounterProblemDesc] = useState('');
  const [submittingCounterProblem, setSubmittingCounterProblem] = useState(false);
  const [triageDrafts, setTriageDrafts] = useState<Record<string, { decision: string; customerNote: string; internalNote: string }>>({});
  const [submittingTriage, setSubmittingTriage] = useState<Record<string, boolean>>({});

  // Collection check and handover state
  const [checkCodeInput, setCheckCodeInput] = useState('');
  const [checkResult, setCheckResult] = useState<{ valid: boolean; message: string; expires_at?: string } | null>(null);
  const [checkError, setCheckError] = useState<string | null>(null);
  const [checkingCode, setCheckingCode] = useState(false);

  // Handover form state
  const [handoverCode, setHandoverCode] = useState('');
  const [collectorName, setCollectorName] = useState(order.customer_name);
  const [collectorPhone, setCollectorPhone] = useState(order.customer_phone);
  const [collectorRelation, setCollectorRelation] = useState('Self (Customer)');
  const [isOverride, setIsOverride] = useState(false);
  const [idType, setIdType] = useState('NIN Slip/Card');
  const [idRefMasked, setIdRefMasked] = useState('');
  const [overrideReason, setOverrideReason] = useState('');
  const [handoverNotes, setHandoverNotes] = useState('');
  const [submittingHandover, setSubmittingHandover] = useState(false);
  const [handoverErrors, setHandoverErrors] = useState<Record<string, string>>({});

  const handlePickSubmit = (itemId: number, maxQty: number) => {
    const qty = pickQuantities[itemId] ?? 0;
    if (qty < 0 || qty > maxQty) {
      alert(`Invalid quantity. Must be between 0 and ${maxQty}.`);
      return;
    }

    setPickLoading((prev) => ({ ...prev, [itemId]: true }));

    router.post(
      `/admin/fulfilment/${order.reference}/record-pick`,
      { item_id: itemId, picked_quantity: qty },
      {
        preserveScroll: true,
        onFinish: () => setPickLoading((prev) => ({ ...prev, [itemId]: false })),
      }
    );
  };

  const handleStartPicking = () => {
    router.post(`/admin/fulfilment/${order.reference}/start-picking`);
  };

  const handlePackOrder = () => {
    router.post(`/admin/fulfilment/${order.reference}/pack`);
  };

  const handleMarkReady = () => {
    router.post(`/admin/fulfilment/${order.reference}/mark-ready`);
  };

  const handleDispatch = (e: React.FormEvent) => {
    e.preventDefault();
    if (!courierName.trim()) {
      alert('Courier service name is required.');
      return;
    }

    setDispatching(true);
    router.post(
      `/admin/fulfilment/${order.reference}/dispatch`,
      {
        courier_name: courierName,
        courier_tracking_reference: courierTracking || undefined,
        promised_eta: promisedEta || undefined,
      },
      {
        onFinish: () => setDispatching(false),
      }
    );
  };

  const handleMarkDelayed = (e: React.FormEvent) => {
    e.preventDefault();
    setSubmittingDelay(true);
    router.post(
      `/admin/fulfilment/${order.reference}/delay`,
      {
        delay_reason: delayReason,
        delay_new_eta: delayNewEta,
        delay_customer_message: delayCustomerMsg,
        internal_note: delayInternalNote || undefined,
      },
      {
        preserveScroll: true,
        onFinish: () => setSubmittingDelay(false),
        onSuccess: () => {
          setDelayCustomerMsg('');
          setDelayInternalNote('');
        },
      }
    );
  };

  const handleDeliveryUpdate = (e: React.FormEvent) => {
    e.preventDefault();
    setSubmittingUpdate(true);
    router.post(
      `/admin/fulfilment/${order.reference}/delivery-updates`,
      {
        update_type: updateType,
        customer_message: updateMessage,
        internal_note: updateInternalNote || undefined,
        promised_eta: updateEta || undefined,
        failure_reason: updateType === 'failed_attempt' ? failureReason : undefined,
      },
      {
        preserveScroll: true,
        onFinish: () => setSubmittingUpdate(false),
        onSuccess: () => {
          setUpdateMessage('');
          setUpdateInternalNote('');
          setFailureReason('');
        },
      }
    );
  };

  const handleQuickResumeDelay = () => {
    router.post(
      `/admin/fulfilment/${order.reference}/delivery-updates`,
      {
        update_type: 'resume_delay',
        customer_message: 'Fulfilment delay has been cleared and order processing has resumed.',
        internal_note: 'Delay cleared via quick resume.',
      },
      { preserveScroll: true }
    );
  };

  const handleMarkDelivered = (e: React.FormEvent) => {
    e.preventDefault();
    setSubmittingDelivered(true);
    router.post(
      `/admin/fulfilment/${order.reference}/deliver`,
      {
        delivered_at: deliveredAt,
        received_by_name: receivedByName || undefined,
        customer_message: deliveredCustomerMsg || undefined,
      },
      {
        preserveScroll: true,
        onFinish: () => setSubmittingDelivered(false),
      }
    );
  };

  const handleCounterProblemSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setSubmittingCounterProblem(true);
    router.post(
      `/admin/fulfilment/${order.reference}/counter-problem`,
      {
        problem_type: counterProblemType,
        description: counterProblemDesc,
      },
      {
        preserveScroll: true,
        onFinish: () => setSubmittingCounterProblem(false),
        onSuccess: () => setCounterProblemDesc(''),
      }
    );
  };

  const handleTriageSubmit = (e: React.FormEvent, problemRef: string) => {
    e.preventDefault();
    const draft = triageDrafts[problemRef] || { decision: 'investigate', customerNote: '', internalNote: '' };
    setSubmittingTriage((prev) => ({ ...prev, [problemRef]: true }));
    router.post(
      `/admin/fulfilment/problems/${problemRef}/triage`,
      {
        triage_decision: draft.decision,
        customer_resolution_note: draft.customerNote,
        triage_notes: draft.internalNote,
      },
      {
        preserveScroll: true,
        onFinish: () => setSubmittingTriage((prev) => ({ ...prev, [problemRef]: false })),
      }
    );
  };

  const handleResolveProblem = (problemRef: string) => {
    const note = prompt(`Enter factual customer-facing resolution message for ${problemRef}:`, 'Delivery problem resolved and verified.');
    if (!note || note.trim().length < 10) return;

    router.post(
      `/admin/fulfilment/problems/${problemRef}/resolve`,
      { customer_resolution_note: note.trim(), triage_notes: 'Resolved from order workspace.' },
      { preserveScroll: true }
    );
  };

  const handleCheckCode = (e: React.FormEvent) => {
    e.preventDefault();
    setCheckResult(null);
    setCheckError(null);

    if (!/^\d{6}$/.test(checkCodeInput)) {
      setCheckError('The collection code must consist of exactly 6 digits.');
      return;
    }

    setCheckingCode(true);
    fetch(`/admin/fulfilment/${order.reference}/check-code`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
        'Accept': 'application/json',
      },
      body: JSON.stringify({ collection_code: checkCodeInput }),
    })
      .then(async (res) => {
        const data = await res.json();
        if (!res.ok) {
          throw new Error(data.message || data.errors?.collection_code?.[0] || 'Verification failed.');
        }
        setCheckResult(data);
        // Pre-fill handover code
        setHandoverCode(checkCodeInput);
      })
      .catch((err) => {
        setCheckError(err.message);
      })
      .finally(() => {
        setCheckingCode(false);
      });
  };

  const handleHandoverSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setHandoverErrors({});
    setSubmittingHandover(true);

    router.post(
      `/admin/fulfilment/${order.reference}/handover`,
      {
        collector_name: collectorName,
        collector_phone: collectorPhone,
        collector_relationship: collectorRelation,
        collection_code: isOverride ? undefined : handoverCode,
        is_owner_override: isOverride,
        id_type_presented: isOverride ? idType : undefined,
        id_reference_masked: isOverride ? idRefMasked : undefined,
        owner_override_reason: isOverride ? overrideReason : undefined,
        notes: handoverNotes || undefined,
      },
      {
        onError: (errs) => {
          setHandoverErrors(errs as Record<string, string>);
          setSubmittingHandover(false);
        },
        onSuccess: () => {
          setSubmittingHandover(false);
        },
      }
    );
  };

  const handleReissueCode = () => {
    if (confirm('Reissuing will revoke any existing code and issue a fresh 14-day code. Continue?')) {
      router.post(`/admin/fulfilment/${order.reference}/reissue-code`);
    }
  };

  return (
    <AdminLayout title={`Order ${order.reference} — Fulfilment Workspace`}>
      <Head title={`Order ${order.reference} — Fulfilment Workspace`} />

      <div className="admin-page-header" style={{ marginBottom: '16px' }}>
        <div>
          <div style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '4px' }}>
            <Link href="/admin/fulfilment" className="btn-outline" style={{ padding: '8px 12px', fontSize: '12px', minHeight: '44px', display: 'inline-flex', alignItems: 'center' }}>
              ← Back to Queue
            </Link>
            <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>Order Reference</span>
          </div>
          <h1 className="admin-page-title" style={{ display: 'flex', alignItems: 'center', gap: '12px' }}>
            {order.reference}
            <span
              className="badge"
              style={{
                fontSize: '12px',
                background: order.fulfilment_type === 'collection' ? '#FEF3C7' : '#E0F2FE',
                color: order.fulfilment_type === 'collection' ? '#92400E' : '#0369A1',
              }}
            >
              {order.fulfilment_type === 'collection' ? '🏢 Collection' : '🚚 Delivery'}
            </span>
          </h1>
        </div>

        <div className="admin-header-actions" style={{ display: 'flex', gap: '8px' }}>
          <a
            href={`/admin/fulfilment/${order.reference}/pick-slip`}
            target="_blank"
            rel="noreferrer"
            className="btn-secondary"
            style={{ fontSize: '12px', minHeight: '44px', display: 'inline-flex', alignItems: 'center' }}
          >
            🖨️ Pick Slip
          </a>
          <a
            href={`/admin/fulfilment/${order.reference}/delivery-note`}
            target="_blank"
            rel="noreferrer"
            className="btn-secondary"
            style={{ fontSize: '12px', minHeight: '44px', display: 'inline-flex', alignItems: 'center' }}
          >
            📄 Delivery Docket
          </a>
        </div>
      </div>

      {/* Delayed Parallel Status Alert */}
      {order.is_delayed && (
        <div
          className="notice-box"
          style={{
            background: '#FFFBEB',
            border: '2px solid #F59E0B',
            borderRadius: 'var(--radius-md)',
            padding: '16px 20px',
            marginBottom: '20px',
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            flexWrap: 'wrap',
            gap: '12px',
          }}
        >
          <div>
            <strong style={{ color: '#92400E', display: 'block', marginBottom: '4px' }}>
              ⏰ Active Delay Flagged — {order.delay_reason_label} (Underlying Stage: {order.fulfilment_status.replace(/_/g, ' ').toUpperCase()})
            </strong>
            <div style={{ fontSize: '13px', color: '#78350F' }}>
              New ETA: <strong>{order.delay_new_eta}</strong> • Customer Notice: {order.delay_customer_message}
            </div>
          </div>
          <button
            type="button"
            className="btn btn-secondary"
            style={{ minHeight: '44px' }}
            onClick={handleQuickResumeDelay}
          >
            Resume / Clear Delay Flag
          </button>
        </div>
      )}

      {/* Open Delivery Problem Blocking Notice */}
      {order.has_open_delivery_problem && (
        <div
          className="danger-box"
          style={{
            background: '#FEF2F2',
            border: '2px solid #EF4444',
            borderRadius: 'var(--radius-md)',
            padding: '16px 20px',
            marginBottom: '20px',
          }}
        >
          <strong style={{ color: '#991B1B', display: 'block', marginBottom: '4px' }}>
            ⚠ Open Delivery / Collection Problem Reported
          </strong>
          <span style={{ fontSize: '13px', color: '#7F1D1D' }}>
            Triage and resolve the open problem report below before completing collection handover or closing fulfilment.
          </span>
        </div>
      )}

      {/* Grid: 2 Columns */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(300px, 1fr))', gap: '24px' }}>
        {/* Left Column: Workflow Operations */}
        <div>
          {/* Workflow Action Bar */}
          <div className="admin-card" style={{ padding: '20px', marginBottom: '24px' }}>
            <h3 style={{ margin: '0 0 12px 0', fontSize: '1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
              Fulfilment Stage: {order.fulfilment_status.replace(/_/g, ' ').toUpperCase()}
            </h3>

            {order.can_start_picking && (
              <div>
                <p style={{ fontSize: '14px', color: 'var(--color-muted)', marginBottom: '16px' }}>
                  This verified paid order is currently in <b>Processing</b>. Start picking items from warehouse shelves.
                </p>
                <button type="button" className="btn-primary" onClick={handleStartPicking}>
                  ▶ Start Warehouse Picking
                </button>
              </div>
            )}

            {order.fulfilment_status === 'picking' && (
              <div>
                <p style={{ fontSize: '14px', color: 'var(--color-muted)', marginBottom: '16px' }}>
                  Pick all line items below. Once every item is picked in full, mark the order as <b>Packed</b>.
                </p>
                <button
                  type="button"
                  className="btn-primary"
                  disabled={!order.can_pack}
                  onClick={handlePackOrder}
                  style={{ opacity: order.can_pack ? 1 : 0.5 }}
                >
                  ✓ Mark Order Packed
                </button>
              </div>
            )}

            {order.can_mark_ready && (
              <div>
                <p style={{ fontSize: '14px', color: 'var(--color-muted)', marginBottom: '16px' }}>
                  Order is packed. Advance to <b>Ready</b> state to generate pickup code or prepare dispatch.
                </p>
                <button type="button" className="btn-primary" onClick={handleMarkReady}>
                  ✓ Mark Order Ready ({order.fulfilment_type === 'collection' ? 'Generate Code' : 'Stage Dispatch'})
                </button>
              </div>
            )}

            {order.fulfilment_status === 'ready' && order.fulfilment_type === 'delivery' && (
              <div style={{ color: 'var(--color-success)', fontWeight: 700, fontSize: '14px' }}>
                ✓ Order is packed and staged for courier handover below.
              </div>
            )}

            {order.fulfilment_status === 'ready_for_collection' && (
              <div style={{ color: 'var(--color-success)', fontWeight: 700, fontSize: '14px' }}>
                ✓ Staged at Collection Counter. Awaiting customer code presentation.
              </div>
            )}

            {order.fulfilment_status === 'shipped' && (
              <div style={{ color: 'var(--color-blue)', fontWeight: 700, fontSize: '14px' }}>
                🚚 Package dispatched via {order.courier_name} on {order.dispatched_at}. Physical stock deducted.
              </div>
            )}

            {order.fulfilment_status === 'collected' && (
              <div style={{ color: 'var(--color-success)', fontWeight: 700, fontSize: '14px' }}>
                ✓ Product collected on {order.collected_at}. Physical stock deducted. Handover completed.
              </div>
            )}
          </div>

          {/* Delivery Dispatch Form (Delivery orders only) */}
          {order.fulfilment_type === 'delivery' && (order.fulfilment_status === 'packed' || order.fulfilment_status === 'ready') && (
            <div className="admin-card" style={{ padding: '24px', marginBottom: '24px', border: '2px solid var(--color-blue)' }}>
              <h3 style={{ margin: '0 0 8px 0', fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                🚚 Courier Dispatch & Inventory Deduction
              </h3>
              <p style={{ fontSize: '13px', color: 'var(--color-muted)', marginBottom: '16px' }}>
                Recording dispatch atomically deducts physical stock from warehouse inventory and advances status to <b>Shipped</b>.
              </p>

              <form onSubmit={handleDispatch}>
                <div style={{ marginBottom: '12px' }}>
                  <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Courier Service Name *
                  </label>
                  <input
                    type="text"
                    className="form-input"
                    placeholder="e.g. GIG Logistics, DHL, Speedaf, In-House Delivery"
                    value={courierName}
                    onChange={(e) => setCourierName(e.target.value)}
                    required
                  />
                </div>

                <div style={{ marginBottom: '12px' }}>
                  <label htmlFor="courier-tracking-input" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Tracking Reference (Optional)
                  </label>
                  <input
                    id="courier-tracking-input"
                    type="text"
                    className="form-input"
                    style={{ minHeight: '44px' }}
                    placeholder="e.g. GIG-KD-849201"
                    value={courierTracking}
                    onChange={(e) => setCourierTracking(e.target.value)}
                  />
                </div>

                <div style={{ marginBottom: '16px' }}>
                  <label htmlFor="promised-eta-input" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Estimated Delivery Date (Optional ETA)
                  </label>
                  <input
                    id="promised-eta-input"
                    type="date"
                    className="form-input"
                    style={{ minHeight: '44px' }}
                    value={promisedEta}
                    onChange={(e) => setPromisedEta(e.target.value)}
                  />
                </div>

                <button type="submit" className="btn-primary" style={{ minHeight: '44px' }} disabled={dispatching}>
                  {dispatching
                    ? 'Dispatching...'
                    : order.fulfilment_cycle === 'redelivery'
                      ? 'Confirm Redelivery Dispatch (No Duplicate Stock Deduction)'
                      : 'Confirm Courier Handover & Deduct Stock'}
                </button>
              </form>
            </div>
          )}

          {/* Mark Order Delivered Card (Stage 4.2) */}
          {order.can_mark_delivered && (
            <div className="admin-card" style={{ padding: '24px', marginBottom: '24px', border: '2px solid var(--color-success)' }}>
              <h3 style={{ margin: '0 0 8px 0', fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                ✓ Confirm Delivery Completed
              </h3>
              <p style={{ fontSize: '13px', color: 'var(--color-muted)', marginBottom: '16px' }}>
                Mark this order Delivered only after physical delivery is confirmed. Delivery date/time is required.
              </p>

              <form onSubmit={handleMarkDelivered}>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '12px', marginBottom: '12px' }}>
                  <div>
                    <label htmlFor="delivered-at-input" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                      Delivered Date &amp; Time *
                    </label>
                    <input
                      id="delivered-at-input"
                      type="datetime-local"
                      className="form-input"
                      style={{ minHeight: '44px' }}
                      value={deliveredAt}
                      onChange={(e) => setDeliveredAt(e.target.value)}
                      required
                    />
                  </div>
                  <div>
                    <label htmlFor="received-by-input" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                      Received By (Name as signed)
                    </label>
                    <input
                      id="received-by-input"
                      type="text"
                      className="form-input"
                      style={{ minHeight: '44px' }}
                      value={receivedByName}
                      onChange={(e) => setReceivedByName(e.target.value)}
                    />
                  </div>
                </div>

                <div style={{ marginBottom: '14px' }}>
                  <label htmlFor="delivered-msg-input" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Customer Delivery Confirmation Note (Optional)
                  </label>
                  <input
                    id="delivered-msg-input"
                    type="text"
                    className="form-input"
                    style={{ minHeight: '44px' }}
                    placeholder="Optional factual note for tracking timeline..."
                    value={deliveredCustomerMsg}
                    onChange={(e) => setDeliveredCustomerMsg(e.target.value)}
                  />
                </div>

                <button type="submit" className="btn btn-primary" style={{ minHeight: '44px' }} disabled={submittingDelivered}>
                  {submittingDelivered ? 'Saving Delivery...' : 'Mark Order Delivered'}
                </button>
              </form>
            </div>
          )}

          {order.fulfilment_status === 'delivered' && (
            <div className="admin-card" style={{ padding: '20px', marginBottom: '24px', border: '2px solid var(--color-success)' }}>
              <h3 style={{ margin: '0 0 8px 0', fontSize: '1.05rem', fontWeight: 800, color: 'var(--color-success)' }}>
                ✓ Order Delivered
              </h3>
              <div style={{ fontSize: '13px', lineHeight: 1.6 }}>
                <div><strong>Delivered At:</strong> {order.delivered_at}</div>
                {order.received_by_name && <div><strong>Received By:</strong> {order.received_by_name}</div>}
                <div>
                  <strong>Customer Confirmation:</strong>{' '}
                  {order.customer_confirmed_receipt_at ? `Confirmed on ${order.customer_confirmed_receipt_at}` : 'Awaiting optional customer confirmation'}
                </div>
              </div>
            </div>
          )}

          {/* Secure Collection Counter Operations (Collection orders only) */}
          {order.fulfilment_type === 'collection' && order.fulfilment_status === 'ready_for_collection' && (
            <div className="admin-card" style={{ padding: '24px', marginBottom: '24px', border: '2px solid #D97706' }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '12px' }}>
                <h3 style={{ margin: 0, fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                  🏢 Collection Counter & Code Verification
                </h3>
                <button
                  type="button"
                  className="btn btn-outline"
                  style={{ fontSize: '12px', padding: '0 12px', minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}
                  onClick={handleReissueCode}
                >
                  🔄 Reissue Code
                </button>
              </div>

              {/* Code Status Info */}
              {collectionCodeStatus && (
                <div style={{ background: 'var(--color-surface-alt)', padding: '12px', borderRadius: 'var(--radius-sm)', marginBottom: '16px', fontSize: '13px' }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '4px' }}>
                    <span>Code Status: <b>{collectionCodeStatus.status.toUpperCase()}</b></span>
                    <span>Failed Attempts: <b>{collectionCodeStatus.failed_attempts} / 5</b></span>
                  </div>
                  <div>Valid Until: <b>{collectionCodeStatus.expires_at}</b></div>
                  {collectionCodeStatus.is_locked && (
                    <div style={{ color: 'var(--color-danger)', fontWeight: 800, marginTop: '4px' }}>
                      ⚠️ Verification Locked until {collectionCodeStatus.locked_until}
                    </div>
                  )}
                  {collectionCodeStatus.is_expired && (
                    <div style={{ color: 'var(--color-danger)', fontWeight: 800, marginTop: '4px' }}>
                      ⚠️ Code Expired. Paid order remains valid; click Reissue Code above.
                    </div>
                  )}
                </div>
              )}

              {/* Non-Consuming Pre-Check Form */}
              <div style={{ marginBottom: '20px', paddingBottom: '16px', borderBottom: '1px solid var(--color-border)' }}>
                <h4 style={{ margin: '0 0 8px 0', fontSize: '13px', fontWeight: 800, color: 'var(--color-navy)' }}>
                  Step 1: Check 6-Digit Code (Non-Consuming)
                </h4>
                <form onSubmit={handleCheckCode} style={{ display: 'flex', gap: '8px' }}>
                  <input
                    type="text"
                    maxLength={6}
                    className="form-input"
                    placeholder="Enter 6-digit code"
                    value={checkCodeInput}
                    onChange={(e) => setCheckCodeInput(e.target.value.replace(/\D/g, ''))}
                    style={{ letterSpacing: '0.2em', fontFamily: 'monospace', fontWeight: 800, width: '160px' }}
                  />
                  <button type="submit" className="btn-secondary" disabled={checkingCode}>
                    {checkingCode ? 'Checking...' : 'Verify Code'}
                  </button>
                </form>

                {checkResult && (
                  <div style={{ marginTop: '8px', padding: '8px 12px', background: '#DCFCE7', color: '#166534', borderRadius: 'var(--radius-sm)', fontSize: '12px', fontWeight: 700 }}>
                    ✓ {checkResult.message}
                  </div>
                )}
                {checkError && (
                  <div style={{ marginTop: '8px', padding: '8px 12px', background: '#FEE2E2', color: '#991B1B', borderRadius: 'var(--radius-sm)', fontSize: '12px', fontWeight: 700 }}>
                    ✕ {checkError}
                  </div>
                )}
              </div>

              {/* Handover Execution Form */}
              <div>
                <h4 style={{ margin: '0 0 8px 0', fontSize: '13px', fontWeight: 800, color: 'var(--color-navy)' }}>
                  Step 2: Complete Physical Handover & Deduct Stock
                </h4>

                <form onSubmit={handleHandoverSubmit}>
                  {/* Owner Emergency Override Toggle */}
                  {auth.is_owner && (
                    <div style={{ background: '#FEF3C7', padding: '10px 14px', borderRadius: 'var(--radius-sm)', marginBottom: '14px', border: '1px solid #FDE68A' }}>
                      <label style={{ display: 'flex', alignItems: 'center', gap: '8px', fontSize: '13px', fontWeight: 800, color: '#92400E', cursor: 'pointer' }}>
                        <input
                          type="checkbox"
                          checked={isOverride}
                          onChange={(e) => setIsOverride(e.target.checked)}
                        />
                        Emergency Owner Override (Customer lacks code)
                      </label>
                      <small style={{ display: 'block', color: '#B45309', marginTop: '2px', fontSize: '11px' }}>
                        Permitted solely for Owner role with verified government photo ID.
                      </small>
                    </div>
                  )}

                  {!isOverride && (
                    <div style={{ marginBottom: '12px' }}>
                      <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                        6-Digit Pickup Code *
                      </label>
                      <input
                        type="text"
                        maxLength={6}
                        className="form-input"
                        placeholder="e.g. 482910"
                        value={handoverCode}
                        onChange={(e) => setHandoverCode(e.target.value.replace(/\D/g, ''))}
                        style={{ letterSpacing: '0.2em', fontFamily: 'monospace', fontWeight: 800 }}
                        required
                      />
                      {handoverErrors.collection_code && (
                        <span style={{ color: 'var(--color-danger)', fontSize: '11px' }}>{handoverErrors.collection_code}</span>
                      )}
                    </div>
                  )}

                  <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px', marginBottom: '12px' }}>
                    <div>
                      <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                        Collector Name *
                      </label>
                      <input
                        type="text"
                        className="form-input"
                        value={collectorName}
                        onChange={(e) => setCollectorName(e.target.value)}
                        required
                      />
                    </div>
                    <div>
                      <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                        Collector Phone *
                      </label>
                      <input
                        type="text"
                        className="form-input"
                        value={collectorPhone}
                        onChange={(e) => setCollectorPhone(e.target.value)}
                        required
                      />
                    </div>
                  </div>

                  <div style={{ marginBottom: '12px' }}>
                    <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                      Relationship to Customer
                    </label>
                    <input
                      type="text"
                      className="form-input"
                      placeholder="e.g. Self, Spouse, Colleague, Courier"
                      value={collectorRelation}
                      onChange={(e) => setCollectorRelation(e.target.value)}
                    />
                  </div>

                  {isOverride && (
                    <div style={{ background: '#FFFBEB', padding: '14px', borderRadius: 'var(--radius-sm)', marginBottom: '14px', border: '1px solid #FCD34D' }}>
                      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px', marginBottom: '12px' }}>
                        <div>
                          <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                            Photo ID Type Presented *
                          </label>
                          <select
                            className="form-input"
                            value={idType}
                            onChange={(e) => setIdType(e.target.value)}
                            required
                          >
                            <option value="NIN Slip/Card">NIN Slip / Card</option>
                            <option value="Voters Card">Voter's Card (PVC)</option>
                            <option value="Drivers License">Driver's License</option>
                            <option value="International Passport">International Passport</option>
                          </select>
                        </div>
                        <div>
                          <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                            Masked ID Reference *
                          </label>
                          <input
                            type="text"
                            className="form-input"
                            placeholder="e.g. •••• •••• 4821"
                            value={idRefMasked}
                            onChange={(e) => setIdRefMasked(e.target.value)}
                            required
                          />
                        </div>
                      </div>

                      <div style={{ marginBottom: '8px' }}>
                        <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                          Owner Override Justification (Min 10 characters) *
                        </label>
                        <textarea
                          className="form-input"
                          rows={2}
                          placeholder="State why the customer cannot provide code (e.g. Phone battery died, confirmed via physical NIN and original invoice)"
                          value={overrideReason}
                          onChange={(e) => setOverrideReason(e.target.value)}
                          required
                        />
                        {handoverErrors.owner_override_reason && (
                          <span style={{ color: 'var(--color-danger)', fontSize: '11px' }}>{handoverErrors.owner_override_reason}</span>
                        )}
                      </div>
                    </div>
                  )}

                  <button
                    type="submit"
                    className="btn-primary"
                    disabled={submittingHandover}
                    style={{ background: '#D97706', borderColor: '#B45309' }}
                  >
                    {submittingHandover ? 'Processing Handover...' : 'Confirm Handover & Deduct Stock'}
                  </button>
                </form>
              </div>
            </div>
          )}

          {/* Completed Handover Summary Card */}
          {handover && (
            <div className="admin-card" style={{ padding: '20px', marginBottom: '24px', border: '2px solid var(--color-success)' }}>
              <h3 style={{ margin: '0 0 12px 0', fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-success)' }}>
                ✓ Completed Handover Record
              </h3>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px', fontSize: '13px' }}>
                <div>Collector: <b>{handover.collector_name}</b></div>
                <div>Phone: <b>{handover.collector_phone}</b></div>
                <div>Handed Over At: <b>{handover.handed_over_at}</b></div>
                <div>Staff Officer: <b>{handover.staff_name}</b></div>
                {handover.is_owner_override && (
                  <div style={{ gridColumn: 'span 2', color: '#B45309', background: '#FEF3C7', padding: '8px 12px', borderRadius: 'var(--radius-sm)' }}>
                    <strong>⚠️ Owner Emergency Override:</strong> {handover.owner_override_reason} (ID: {handover.id_type_presented} - {handover.id_reference_masked})
                  </div>
                )}
              </div>
            </div>
          )}

          {/* Stage 4.2 Delayed Order & Delivery Updates Controls */}
          {order.can_mark_delayed && (
            <div className="admin-card" style={{ padding: '24px', marginBottom: '24px' }}>
              <h3 style={{ margin: '0 0 12px 0', fontSize: '1.05rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                ⏰ Delay &amp; Delivery Updates
              </h3>

              <form onSubmit={handleMarkDelayed} style={{ marginBottom: '20px', paddingBottom: '20px', borderBottom: '1px solid var(--color-border)' }}>
                <h4 style={{ margin: '0 0 8px 0', fontSize: '13px', fontWeight: 800, color: '#92400E' }}>
                  Mark Order Delayed (Preserves {order.fulfilment_status.replace(/_/g, ' ')} Stage)
                </h4>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '12px', marginBottom: '12px' }}>
                  <div>
                    <label htmlFor="delay-reason-select" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                      Delay Reason *
                    </label>
                    <select
                      id="delay-reason-select"
                      className="form-input"
                      style={{ minHeight: '44px' }}
                      value={delayReason}
                      onChange={(e) => setDelayReason(e.target.value)}
                    >
                      <option value="stock_picking">Stock / picking delay</option>
                      <option value="courier_transport">Courier / transport delay</option>
                      <option value="customer_unavailable">Customer unavailable</option>
                      <option value="weather_road">Weather / road issue</option>
                      <option value="other">Other (explain in note)</option>
                    </select>
                  </div>
                  <div>
                    <label htmlFor="delay-eta-input" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                      New Revised ETA *
                    </label>
                    <input
                      id="delay-eta-input"
                      type="date"
                      className="form-input"
                      style={{ minHeight: '44px' }}
                      value={delayNewEta}
                      onChange={(e) => setDelayNewEta(e.target.value)}
                      required
                    />
                  </div>
                </div>
                <div style={{ marginBottom: '10px' }}>
                  <label htmlFor="delay-customer-msg" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Customer-Facing Delay Message *
                  </label>
                  <textarea
                    id="delay-customer-msg"
                    className="form-input"
                    rows={2}
                    required
                    minLength={10}
                    placeholder="Plain, honest update shown to customer..."
                    value={delayCustomerMsg}
                    onChange={(e) => setDelayCustomerMsg(e.target.value)}
                  />
                </div>
                <div style={{ marginBottom: '12px' }}>
                  <label htmlFor="delay-internal-note" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Internal Staff Note {delayReason === 'other' ? '*' : '(Optional — never shown to customer)'}
                  </label>
                  <input
                    id="delay-internal-note"
                    type="text"
                    className="form-input"
                    style={{ minHeight: '44px' }}
                    required={delayReason === 'other'}
                    value={delayInternalNote}
                    onChange={(e) => setDelayInternalNote(e.target.value)}
                  />
                </div>
                <button type="submit" className="btn btn-secondary" style={{ minHeight: '44px' }} disabled={submittingDelay}>
                  {submittingDelay ? 'Recording Delay...' : 'Mark Delayed + Notify Customer'}
                </button>
              </form>

              <form onSubmit={handleDeliveryUpdate}>
                <h4 style={{ margin: '0 0 8px 0', fontSize: '13px', fontWeight: 800, color: 'var(--color-navy)' }}>
                  Append Delivery Update / Failed Attempt
                </h4>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: '12px', marginBottom: '12px' }}>
                  <div>
                    <label htmlFor="update-type-select" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                      Update Type *
                    </label>
                    <select
                      id="update-type-select"
                      className="form-input"
                      style={{ minHeight: '44px' }}
                      value={updateType}
                      onChange={(e) => setUpdateType(e.target.value as 'transit_update' | 'failed_attempt' | 'resume_delay')}
                    >
                      <option value="transit_update">Transit / Fulfilment Update</option>
                      {order.can_record_failed_attempt && (
                        <option value="failed_attempt">Failed Delivery Attempt</option>
                      )}
                      {order.is_delayed && (
                        <option value="resume_delay">Resume Delivery / Clear Delay</option>
                      )}
                    </select>
                  </div>
                  <div>
                    <label htmlFor="update-eta-input" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                      {updateType === 'failed_attempt' ? 'Next Attempt ETA *' : 'Updated ETA (Optional)'}
                    </label>
                    <input
                      id="update-eta-input"
                      type="date"
                      className="form-input"
                      style={{ minHeight: '44px' }}
                      required={updateType === 'failed_attempt'}
                      value={updateEta}
                      onChange={(e) => setUpdateEta(e.target.value)}
                    />
                  </div>
                </div>

                {updateType === 'failed_attempt' && (
                  <div style={{ marginBottom: '10px' }}>
                    <label htmlFor="failure-reason-input" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                      Failed Attempt Reason *
                    </label>
                    <input
                      id="failure-reason-input"
                      type="text"
                      className="form-input"
                      style={{ minHeight: '44px' }}
                      placeholder="e.g. Customer unreachable on arrival"
                      required
                      value={failureReason}
                      onChange={(e) => setFailureReason(e.target.value)}
                    />
                  </div>
                )}

                <div style={{ marginBottom: '10px' }}>
                  <label htmlFor="update-customer-msg" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Customer Update Message *
                  </label>
                  <textarea
                    id="update-customer-msg"
                    className="form-input"
                    rows={2}
                    required
                    minLength={5}
                    value={updateMessage}
                    onChange={(e) => setUpdateMessage(e.target.value)}
                  />
                </div>
                <div style={{ marginBottom: '12px' }}>
                  <label htmlFor="update-internal-note" style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Internal Staff Note (Optional)
                  </label>
                  <input
                    id="update-internal-note"
                    type="text"
                    className="form-input"
                    style={{ minHeight: '44px' }}
                    value={updateInternalNote}
                    onChange={(e) => setUpdateInternalNote(e.target.value)}
                  />
                </div>
                <button type="submit" className="btn btn-outline" style={{ minHeight: '44px' }} disabled={submittingUpdate}>
                  {submittingUpdate ? 'Saving Update...' : 'Save Append-Only Update'}
                </button>
              </form>
            </div>
          )}

          {/* Delivery / Collection Problems & Triage Panel */}
          <div className="admin-card" style={{ padding: '24px', marginBottom: '24px' }}>
            <h3 style={{ margin: '0 0 12px 0', fontSize: '1.05rem', fontWeight: 800, color: 'var(--color-navy)' }}>
              Delivery &amp; Collection Problems ({deliveryProblems.length})
            </h3>

            {order.can_report_counter_problem && order.fulfilment_type === 'collection' && (
              <form
                onSubmit={handleCounterProblemSubmit}
                style={{ marginBottom: '18px', padding: '14px', background: '#FFFBEB', border: '1px solid #FDE68A', borderRadius: 'var(--radius-md)' }}
              >
                <strong style={{ display: 'block', marginBottom: '6px', fontSize: '13px', color: '#92400E' }}>
                  Customer Reported a Problem at Collection Counter?
                </strong>
                <p style={{ margin: '0 0 10px 0', fontSize: '12px', color: '#78350F' }}>
                  Do NOT mark this order Collected if an item is wrong or damaged. Log it here to route to triage first.
                </p>
                <div style={{ display: 'grid', gridTemplateColumns: '1fr', gap: '8px', marginBottom: '10px' }}>
                  <select
                    aria-label="Counter problem type"
                    className="form-input"
                    style={{ minHeight: '44px' }}
                    value={counterProblemType}
                    onChange={(e) => setCounterProblemType(e.target.value)}
                  >
                    <option value="collection_issue">Problem reported at collection counter</option>
                    <option value="wrong_item">Wrong item staged</option>
                    <option value="damaged_item">Damaged item / packaging</option>
                  </select>
                  <textarea
                    aria-label="Counter problem description"
                    className="form-input"
                    rows={2}
                    required
                    minLength={10}
                    placeholder="Describe discrepancy found during pickup inspection..."
                    value={counterProblemDesc}
                    onChange={(e) => setCounterProblemDesc(e.target.value)}
                  />
                </div>
                <button type="submit" className="btn btn-secondary" style={{ minHeight: '44px' }} disabled={submittingCounterProblem}>
                  {submittingCounterProblem ? 'Logging Problem...' : 'Log Collection Problem & Hold Handover'}
                </button>
              </form>
            )}

            {deliveryProblems.length === 0 ? (
              <p style={{ margin: 0, fontSize: '13px', color: 'var(--color-muted)' }}>
                No delivery or collection problems recorded on this order.
              </p>
            ) : (
              <div style={{ display: 'flex', flexDirection: 'column', gap: '16px' }}>
                {deliveryProblems.map((prob) => {
                  const draft = triageDrafts[prob.reference] || {
                    decision: prob.triage_decision || 'investigate',
                    customerNote: prob.customer_resolution_note || '',
                    internalNote: prob.triage_notes || '',
                  };

                  return (
                    <div
                      key={prob.reference}
                      style={{
                        border: '1px solid var(--color-border)',
                        borderRadius: 'var(--radius-md)',
                        padding: '14px',
                        background: prob.is_open ? '#FFFFFF' : 'var(--color-surface-alt)',
                      }}
                    >
                      <div style={{ display: 'flex', justifyContent: 'space-between', flexWrap: 'wrap', gap: '8px', marginBottom: '6px' }}>
                        <strong>{prob.reference} — {prob.problem_type_label}</strong>
                        <span className="badge" style={{ background: prob.is_open ? '#FEE2E2' : '#DCFCE7', color: prob.is_open ? '#991B1B' : '#166534' }}>
                          {prob.status.replace(/_/g, ' ').toUpperCase()}
                        </span>
                      </div>
                      <p style={{ margin: '0 0 8px 0', fontSize: '13px' }}>{prob.description}</p>
                      <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginBottom: '8px' }}>
                        Reported: {prob.created_at} • Actor: {prob.submitted_by_actor_type}
                        {prob.affected_product_name && ` • Item: ${prob.affected_product_name}`}
                      </div>

                      {prob.evidence_files.length > 0 && (
                        <div style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', marginBottom: '10px' }}>
                          {prob.evidence_files.map((ef) => (
                            <a
                              key={ef.index}
                              href={ef.download_url}
                              target="_blank"
                              rel="noreferrer"
                              className="btn btn-outline"
                              style={{ minHeight: '44px', fontSize: '12px', display: 'inline-flex', alignItems: 'center' }}
                            >
                              📎 {ef.name}
                            </a>
                          ))}
                        </div>
                      )}

                      {prob.customer_resolution_note && (
                        <div style={{ fontSize: '12px', padding: '8px 10px', background: '#EFF6FF', borderRadius: '6px', marginBottom: '6px' }}>
                          <strong>Customer Update:</strong> {prob.customer_resolution_note}
                        </div>
                      )}
                      {prob.triage_notes && (
                        <div style={{ fontSize: '12px', padding: '8px 10px', background: '#F8FAFC', borderRadius: '6px', marginBottom: '8px', color: 'var(--color-muted)' }}>
                          <strong>Internal Triage Notes:</strong> {prob.triage_notes}
                        </div>
                      )}

                      {prob.is_open && (
                        <form onSubmit={(e) => handleTriageSubmit(e, prob.reference)} style={{ marginTop: '10px', paddingTop: '10px', borderTop: '1px solid var(--color-border)' }}>
                          <div style={{ marginBottom: '8px' }}>
                            <label htmlFor={`ws-dec-${prob.reference}`} style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                              Triage Decision *
                            </label>
                            <select
                              id={`ws-dec-${prob.reference}`}
                              className="form-input"
                              style={{ minHeight: '44px' }}
                              value={draft.decision}
                              onChange={(e) => setTriageDrafts({ ...triageDrafts, [prob.reference]: { ...draft, decision: e.target.value } })}
                            >
                              <option value="investigate">Investigate — contact courier / customer first</option>
                              <option value="redeliver">Redeliver — same items, new fulfilment task (no duplicate stock deduction)</option>
                              <option value="replace">Replace — swap item (held pending return/Owner stock policy)</option>
                              <option value="refund">Refund — escalate to Refund workflow (never auto-refunds)</option>
                            </select>
                          </div>
                          <div style={{ marginBottom: '8px' }}>
                            <label htmlFor={`ws-cust-${prob.reference}`} style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                              Customer-Facing Update *
                            </label>
                            <textarea
                              id={`ws-cust-${prob.reference}`}
                              className="form-input"
                              rows={2}
                              required
                              minLength={10}
                              value={draft.customerNote}
                              onChange={(e) => setTriageDrafts({ ...triageDrafts, [prob.reference]: { ...draft, customerNote: e.target.value } })}
                            />
                          </div>
                          <div style={{ marginBottom: '10px' }}>
                            <label htmlFor={`ws-int-${prob.reference}`} style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                              Internal Triage Note *
                            </label>
                            <textarea
                              id={`ws-int-${prob.reference}`}
                              className="form-input"
                              rows={2}
                              required
                              minLength={5}
                              value={draft.internalNote}
                              onChange={(e) => setTriageDrafts({ ...triageDrafts, [prob.reference]: { ...draft, internalNote: e.target.value } })}
                            />
                          </div>
                          <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                            <button type="submit" className="btn btn-primary" style={{ minHeight: '44px' }} disabled={submittingTriage[prob.reference]}>
                              {submittingTriage[prob.reference] ? 'Saving...' : 'Save Triage Decision'}
                            </button>
                            <button type="button" className="btn btn-secondary" style={{ minHeight: '44px' }} onClick={() => handleResolveProblem(prob.reference)}>
                              Mark Resolved
                            </button>
                          </div>
                        </form>
                      )}
                    </div>
                  );
                })}
              </div>
            )}
          </div>

          {/* Line Items & Pick Checklist */}
          <div className="admin-card" style={{ padding: '24px', marginBottom: '24px' }}>
            <h3 style={{ margin: '0 0 16px 0', fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
              Warehouse Item Pick Checklist
            </h3>

            <table className="admin-data-table">
              <thead>
                <tr>
                  <th>Product Details</th>
                  <th style={{ width: '80px', textAlign: 'center' }}>Required</th>
                  <th style={{ width: '140px', textAlign: 'center' }}>Picked Units</th>
                  <th style={{ width: '100px', textAlign: 'right' }}>Status</th>
                </tr>
              </thead>
              <tbody>
                {order.items.map((item) => (
                  <tr key={item.id}>
                    <td>
                      <div style={{ fontWeight: 800, color: 'var(--color-navy)' }}>{item.product_name}</div>
                      <div style={{ fontSize: '11px', color: 'var(--color-muted)' }}>
                        SKU: {item.sku} • {item.product_spec_summary}
                      </div>
                    </td>
                    <td style={{ textAlign: 'center', fontWeight: 800 }}>
                      {item.quantity}
                    </td>
                    <td style={{ textAlign: 'center' }}>
                      {order.fulfilment_status === 'picking' ? (
                        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', gap: '6px' }}>
                          <input
                            type="number"
                            min={0}
                            max={item.quantity}
                            value={pickQuantities[item.id] ?? item.picked_quantity}
                            onChange={(e) => setPickQuantities({ ...pickQuantities, [item.id]: parseInt(e.target.value) || 0 })}
                            style={{ width: '50px', padding: '4px', textAlign: 'center', borderRadius: '4px', border: '1px solid var(--color-border)' }}
                          />
                          <button
                            type="button"
                            className="btn-outline"
                            style={{ padding: '4px 8px', fontSize: '11px' }}
                            disabled={pickLoading[item.id]}
                            onClick={() => handlePickSubmit(item.id, item.quantity)}
                          >
                            Save
                          </button>
                        </div>
                      ) : (
                        <span style={{ fontWeight: 700 }}>{item.picked_quantity}</span>
                      )}
                    </td>
                    <td style={{ textAlign: 'right' }}>
                      {item.is_fully_picked ? (
                        <span className="badge badge-paid" style={{ fontSize: '11px' }}>✓ Picked</span>
                      ) : (
                        <span className="badge badge-waiting" style={{ fontSize: '11px' }}>Partial</span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        {/* Right Column: Customer & Audit Timeline */}
        <div>
          {/* Customer & Address Details */}
          <div className="admin-card" style={{ padding: '20px', marginBottom: '24px' }}>
            <h3 style={{ margin: '0 0 12px 0', fontSize: '1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
              Customer Details
            </h3>
            <div style={{ fontSize: '13px', lineHeight: 1.6 }}>
              <div><strong>Name:</strong> {order.customer_name}</div>
              <div><strong>Email:</strong> {order.customer_email}</div>
              <div><strong>Phone:</strong> {order.customer_phone}</div>
              {order.fulfilment_type === 'delivery' && (
                <div style={{ marginTop: '8px', paddingTop: '8px', borderTop: '1px solid var(--color-border)' }}>
                  <strong>Delivery Address:</strong>
                  <div>{order.delivery_address}</div>
                  <div>{order.delivery_city}, {order.delivery_state}</div>
                </div>
              )}
            </div>
          </div>

          {/* Audit History Timeline */}
          <div className="admin-card" style={{ padding: '20px' }}>
            <h3 style={{ margin: '0 0 12px 0', fontSize: '1rem', fontWeight: 800, color: 'var(--color-navy)' }}>
              Status Timeline & Audit Logs
            </h3>

            <div style={{ display: 'flex', flexDirection: 'column', gap: '16px' }}>
              {order.history.map((h) => (
                <div key={h.id} style={{ borderLeft: '3px solid var(--color-blue)', paddingLeft: '12px' }}>
                  <div style={{ fontSize: '12px', fontWeight: 800, color: 'var(--color-navy)' }}>
                    {h.to_status.replace(/_/g, ' ').toUpperCase()}
                  </div>
                  {h.customer_message && (
                    <div style={{ fontSize: '13px', color: 'var(--color-ink)', marginTop: '2px' }}>
                      {h.customer_message}
                    </div>
                  )}
                  {h.internal_note && (
                    <div style={{ fontSize: '11px', color: 'var(--color-muted)', fontStyle: 'italic', marginTop: '2px' }}>
                      Note: {h.internal_note}
                    </div>
                  )}
                  <div style={{ fontSize: '11px', color: 'var(--color-muted)', marginTop: '4px' }}>
                    {h.created_at} • Role: {h.actor_role}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </div>
    </AdminLayout>
  );
}
