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
  from_status: string;
  to_status: string;
  customer_message: string | null;
  internal_note: string | null;
  actor_role: string;
  created_at: string;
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
    courier_name: string | null;
    courier_tracking_reference: string | null;
    dispatched_at: string | null;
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
  };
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

export default function FulfilmentShow({ order, collectionCodeStatus, handover, auth }: FulfilmentShowProps) {
  // Local state for picking updates
  const [pickQuantities, setPickQuantities] = useState<Record<number, number>>(
    Object.fromEntries(order.items.map((i) => [i.id, i.picked_quantity]))
  );
  const [pickLoading, setPickLoading] = useState<Record<number, boolean>>({});

  // Dispatch state
  const [courierName, setCourierName] = useState('');
  const [courierTracking, setCourierTracking] = useState('');
  const [dispatching, setDispatching] = useState(false);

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
      },
      {
        onFinish: () => setDispatching(false),
      }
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
            <Link href="/admin/fulfilment" className="btn-outline" style={{ padding: '2px 8px', fontSize: '11px' }}>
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
            style={{ fontSize: '12px' }}
          >
            🖨️ Pick Slip
          </a>
          <a
            href={`/admin/fulfilment/${order.reference}/delivery-note`}
            target="_blank"
            rel="noreferrer"
            className="btn-secondary"
            style={{ fontSize: '12px' }}
          >
            📄 Delivery Docket
          </a>
        </div>
      </div>

      {/* Grid: 2 Columns */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: '24px' }}>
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

                <div style={{ marginBottom: '16px' }}>
                  <label style={{ display: 'block', fontSize: '12px', fontWeight: 700, marginBottom: '4px' }}>
                    Tracking Reference (Optional)
                  </label>
                  <input
                    type="text"
                    className="form-input"
                    placeholder="e.g. GIG-KD-849201"
                    value={courierTracking}
                    onChange={(e) => setCourierTracking(e.target.value)}
                  />
                </div>

                <button type="submit" className="btn-primary" disabled={dispatching}>
                  {dispatching ? 'Deducting Stock & Dispatching...' : 'Confirm Courier Handover & Deduct Stock'}
                </button>
              </form>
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
                  className="btn-outline"
                  style={{ fontSize: '11px', padding: '4px 8px' }}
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
