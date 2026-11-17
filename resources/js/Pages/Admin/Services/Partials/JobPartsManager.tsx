import React, { useState } from 'react';
import { useForm, router } from '@inertiajs/react';
import ReceivePartModal from './ReceivePartModal';
import TransferFromRetailModal from './TransferFromRetailModal';

interface WorkshopPartOption {
  id: number;
  name: string;
  sku: string;
  available: number;
  on_hand: number;
  unit_cost_kobo?: number;
}

interface RetailProductOption {
  id: number;
  name: string;
  sku: string;
  available?: number;
}

export interface ServiceJobPartData {
  id: number;
  service_job_id: number;
  workshop_part_id: number | null;
  part_name: string;
  part_number: string | null;
  source_type: 'workshop_stock' | 'ordered_external' | 'retail_transfer';
  status: 'needed' | 'ordered' | 'allocated' | 'received' | 'fitted' | 'removed';
  quantity_needed: number;
  quantity_allocated: number;
  quantity_fitted: number;
  unit_cost_kobo: number | null;
  unit_price_kobo: number;
  supplier_name: string | null;
  supplier_order_reference: string | null;
  estimated_delivery_date: string | null;
  notes: string | null;
  workshop_part?: WorkshopPartOption | null;
}

interface JobPartsManagerProps {
  job: {
    id: number;
    reference: string;
    status: string;
  };
  parts: ServiceJobPartData[];
  availableWorkshopParts?: WorkshopPartOption[];
  retailProducts?: RetailProductOption[];
  isOwner?: boolean;
}

export default function JobPartsManager({
  job,
  parts = [],
  availableWorkshopParts = [],
  retailProducts = [],
  isOwner = false,
}: JobPartsManagerProps) {
  const [showAllocateModal, setShowAllocateModal] = useState(false);
  const [showOrderModal, setShowOrderModal] = useState(false);
  const [showRetailModal, setShowRetailModal] = useState(false);
  const [activeReceivingPart, setActiveReceivingPart] = useState<ServiceJobPartData | null>(null);

  // Allocate Stock Form
  const allocateForm = useForm({
    part_name: '',
    part_number: '',
    workshop_part_id: availableWorkshopParts.length > 0 ? String(availableWorkshopParts[0].id) : '',
    quantity: 1,
    unit_price_kobo: 0,
    notes: '',
  });

  // Order External Form
  const orderForm = useForm({
    part_name: '',
    part_number: '',
    quantity: 1,
    unit_price_kobo: 0,
    supplier_name: '',
    supplier_order_reference: '',
    unit_cost_kobo: '',
    estimated_delivery_date: '',
    notes: '',
  });

  const handleAllocateSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    allocateForm.post(`/admin/services/jobs/${job.reference}/parts/allocate`, {
      onSuccess: () => {
        allocateForm.reset();
        setShowAllocateModal(false);
      },
    });
  };

  const handleOrderSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    orderForm.post(`/admin/services/jobs/${job.reference}/parts/order`, {
      onSuccess: () => {
        orderForm.reset();
        setShowOrderModal(false);
      },
    });
  };

  const handleRemovePart = (partId: number) => {
    if (confirm('Are you sure you want to remove/deallocate this part from this job?')) {
      router.delete(`/admin/services/jobs/${job.reference}/parts/${partId}`);
    }
  };

  const getStatusBadge = (status: string) => {
    switch (status) {
      case 'needed':
        return <span className="workshop-badge workshop-badge-warning">Needed</span>;
      case 'ordered':
        return <span className="workshop-badge workshop-badge-info">Ordered</span>;
      case 'allocated':
        return <span className="workshop-badge workshop-badge-info">Allocated</span>;
      case 'received':
        return <span className="workshop-badge workshop-badge-success">Received (Ready)</span>;
      case 'fitted':
        return <span className="workshop-badge workshop-badge-success">Fitted</span>;
      case 'removed':
        return <span className="workshop-badge workshop-badge-danger">Removed</span>;
      default:
        return <span className="workshop-badge workshop-badge-neutral">{status}</span>;
    }
  };

  const formatNaira = (kobo: number | null | undefined) => {
    if (kobo === null || kobo === undefined) return '—';
    return `₦${(kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}`;
  };

  return (
    <div className="workshop-container" style={{ padding: '1rem 0' }}>
      <div className="workshop-header">
        <div>
          <h3 className="workshop-title" style={{ fontSize: '1.25rem' }}>
            Workshop Parts & Hardware Allocation
          </h3>
          <p className="workshop-subtitle">
            Manage required replacement parts, warehouse allocations, and supplier procurement.
          </p>
        </div>
        <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap' }}>
          <button
            type="button"
            onClick={() => setShowAllocateModal(true)}
            className="workshop-btn workshop-btn-primary workshop-btn-sm"
          >
            + Allocate Stocked Part
          </button>
          <button
            type="button"
            onClick={() => setShowOrderModal(true)}
            className="workshop-btn workshop-btn-secondary workshop-btn-sm"
          >
            + Order from Supplier
          </button>
          <button
            type="button"
            onClick={() => setShowRetailModal(true)}
            className="workshop-btn workshop-btn-cyan workshop-btn-sm"
          >
            + Requisition Retail Unit
          </button>
        </div>
      </div>

      {/* Parts Table */}
      <div className="workshop-table-wrapper">
        <table className="workshop-table">
          <thead>
            <tr>
              <th>Part Details</th>
              <th>Source</th>
              <th>Status</th>
              <th>Qty (Need / Alloc / Fit)</th>
              {isOwner && <th>Unit Cost (Owner)</th>}
              <th>Customer Price</th>
              <th>Supplier / Tracking</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            {parts.length === 0 ? (
              <tr>
                <td colSpan={isOwner ? 8 : 7} style={{ textAlign: 'center', padding: '2rem', color: 'var(--color-muted)' }}>
                  No parts required or allocated for this service job yet.
                </td>
              </tr>
            ) : (
              parts.map((p) => (
                <tr key={p.id}>
                  <td>
                    <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{p.part_name}</div>
                    {p.part_number && (
                      <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                        PN: {p.part_number}
                      </div>
                    )}
                  </td>
                  <td>
                    <span style={{ fontSize: '0.8125rem', textTransform: 'capitalize' }}>
                      {p.source_type.replace('_', ' ')}
                    </span>
                  </td>
                  <td>{getStatusBadge(p.status)}</td>
                  <td>
                    <div style={{ fontSize: '0.875rem' }}>
                      <strong>{p.quantity_needed}</strong> needed
                      <span style={{ color: 'var(--color-muted)' }}> / {p.quantity_allocated} alloc / {p.quantity_fitted} fit</span>
                    </div>
                  </td>
                  {isOwner && (
                    <td>
                      <span style={{ fontWeight: 600, color: 'var(--color-navy)' }}>
                        {formatNaira(p.unit_cost_kobo)}
                      </span>
                    </td>
                  )}
                  <td>
                    <span style={{ fontWeight: 600 }}>{formatNaira(p.unit_price_kobo)}</span>
                  </td>
                  <td>
                    {p.supplier_name ? (
                      <div style={{ fontSize: '0.75rem' }}>
                        <div><strong>{p.supplier_name}</strong></div>
                        {p.supplier_order_reference && <div>Ref: {p.supplier_order_reference}</div>}
                        {p.estimated_delivery_date && <div>ETA: {p.estimated_delivery_date}</div>}
                      </div>
                    ) : (
                      <span style={{ color: 'var(--color-muted)', fontSize: '0.75rem' }}>Internal Stock</span>
                    )}
                  </td>
                  <td>
                    <div style={{ display: 'flex', gap: '0.375rem', flexWrap: 'wrap' }}>
                      {p.status === 'ordered' && (
                        <button
                          type="button"
                          onClick={() => setActiveReceivingPart(p)}
                          className="workshop-btn workshop-btn-primary workshop-btn-sm"
                          style={{ minHeight: '32px' }}
                        >
                          Receive & Inspect
                        </button>
                      )}
                      {p.status !== 'fitted' && p.status !== 'removed' && (
                        <button
                          type="button"
                          onClick={() => handleRemovePart(p.id)}
                          className="workshop-btn workshop-btn-secondary workshop-btn-sm"
                          style={{ minHeight: '32px', color: '#DC2626' }}
                        >
                          Remove
                        </button>
                      )}
                    </div>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      {/* Allocate Stock Modal */}
      {showAllocateModal && (
        <div className="workshop-modal-backdrop" role="dialog" aria-modal="true">
          <div className="workshop-modal">
            <div className="workshop-modal-header">
              <h3 className="workshop-modal-title">Allocate Workshop Stock</h3>
              <button
                type="button"
                onClick={() => setShowAllocateModal(false)}
                className="workshop-btn workshop-btn-secondary workshop-btn-sm"
              >
                ✕
              </button>
            </div>
            <form onSubmit={handleAllocateSubmit} className="workshop-modal-form">
              <div className="workshop-form-group">
                <label htmlFor="alloc-part-select">Select Workshop Part</label>
                <select
                  id="alloc-part-select"
                  value={allocateForm.data.workshop_part_id}
                  onChange={(e) => {
                    const selected = availableWorkshopParts.find((wp) => String(wp.id) === e.target.value);
                    allocateForm.setData({
                      ...allocateForm.data,
                      workshop_part_id: e.target.value,
                      part_name: selected?.name || '',
                      part_number: selected?.sku || '',
                    });
                  }}
                  required
                >
                  <option value="">— Select Stocked Part —</option>
                  {availableWorkshopParts.map((wp) => (
                    <option key={wp.id} value={wp.id}>
                      {wp.name} ({wp.sku}) — Available: {wp.available} on shelf
                    </option>
                  ))}
                </select>
                {allocateForm.errors.workshop_part_id && (
                  <div className="workshop-form-error">{allocateForm.errors.workshop_part_id}</div>
                )}
              </div>

              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
                <div className="workshop-form-group">
                  <label htmlFor="alloc-qty">Quantity to Allocate</label>
                  <input
                    id="alloc-qty"
                    type="number"
                    min="1"
                    value={allocateForm.data.quantity}
                    onChange={(e) => allocateForm.setData('quantity', parseInt(e.target.value) || 1)}
                    required
                  />
                  {allocateForm.errors.quantity && (
                    <div className="workshop-form-error">{allocateForm.errors.quantity}</div>
                  )}
                </div>

                <div className="workshop-form-group">
                  <label htmlFor="alloc-price">Customer Price (Kobo)</label>
                  <input
                    id="alloc-price"
                    type="number"
                    min="0"
                    step="100"
                    value={allocateForm.data.unit_price_kobo}
                    onChange={(e) => allocateForm.setData('unit_price_kobo', parseInt(e.target.value) || 0)}
                    placeholder="e.g. 1500000 for ₦15,000"
                    required
                  />
                  {allocateForm.errors.unit_price_kobo && (
                    <div className="workshop-form-error">{allocateForm.errors.unit_price_kobo}</div>
                  )}
                </div>
              </div>

              <div className="workshop-form-group">
                <label htmlFor="alloc-notes">Allocation Notes</label>
                <textarea
                  id="alloc-notes"
                  rows={2}
                  value={allocateForm.data.notes}
                  onChange={(e) => allocateForm.setData('notes', e.target.value)}
                  placeholder="Optional internal technician or parts notes"
                />
              </div>

              <div className="workshop-modal-actions">
                <button
                  type="button"
                  onClick={() => setShowAllocateModal(false)}
                  className="workshop-btn workshop-btn-secondary"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={allocateForm.processing}
                  className="workshop-btn workshop-btn-primary"
                >
                  {allocateForm.processing ? 'Allocating...' : 'Confirm Stock Allocation'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Order External Part Modal */}
      {showOrderModal && (
        <div className="workshop-modal-backdrop" role="dialog" aria-modal="true">
          <div className="workshop-modal" style={{ maxWidth: '620px' }}>
            <div className="workshop-modal-header">
              <h3 className="workshop-modal-title">Record External Parts Order</h3>
              <button
                type="button"
                onClick={() => setShowOrderModal(false)}
                className="workshop-btn workshop-btn-secondary workshop-btn-sm"
              >
                ✕
              </button>
            </div>
            <form onSubmit={handleOrderSubmit} className="workshop-modal-form">
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
                <div className="workshop-form-group">
                  <label htmlFor="ord-name">Part Name / Description</label>
                  <input
                    id="ord-name"
                    type="text"
                    value={orderForm.data.part_name}
                    onChange={(e) => orderForm.setData('part_name', e.target.value)}
                    placeholder="e.g. 15.6' FHD IPS 30-Pin Screen"
                    required
                  />
                  {orderForm.errors.part_name && (
                    <div className="workshop-form-error">{orderForm.errors.part_name}</div>
                  )}
                </div>

                <div className="workshop-form-group">
                  <label htmlFor="ord-num">Part / Model Number</label>
                  <input
                    id="ord-num"
                    type="text"
                    value={orderForm.data.part_number}
                    onChange={(e) => orderForm.setData('part_number', e.target.value)}
                    placeholder="e.g. B156HAN02.1"
                  />
                </div>
              </div>

              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
                <div className="workshop-form-group">
                  <label htmlFor="ord-qty">Quantity Needed</label>
                  <input
                    id="ord-qty"
                    type="number"
                    min="1"
                    value={orderForm.data.quantity}
                    onChange={(e) => orderForm.setData('quantity', parseInt(e.target.value) || 1)}
                    required
                  />
                  {orderForm.errors.quantity && (
                    <div className="workshop-form-error">{orderForm.errors.quantity}</div>
                  )}
                </div>

                <div className="workshop-form-group">
                  <label htmlFor="ord-price">Customer Price (Kobo)</label>
                  <input
                    id="ord-price"
                    type="number"
                    min="0"
                    value={orderForm.data.unit_price_kobo}
                    onChange={(e) => orderForm.setData('unit_price_kobo', parseInt(e.target.value) || 0)}
                    required
                  />
                </div>
              </div>

              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
                <div className="workshop-form-group">
                  <label htmlFor="ord-supplier">Supplier Name</label>
                  <input
                    id="ord-supplier"
                    type="text"
                    value={orderForm.data.supplier_name}
                    onChange={(e) => orderForm.setData('supplier_name', e.target.value)}
                    placeholder="e.g. Computer Village Vendor"
                    required
                  />
                  {orderForm.errors.supplier_name && (
                    <div className="workshop-form-error">{orderForm.errors.supplier_name}</div>
                  )}
                </div>

                <div className="workshop-form-group">
                  <label htmlFor="ord-ref">Supplier PO / Tracking Ref</label>
                  <input
                    id="ord-ref"
                    type="text"
                    value={orderForm.data.supplier_order_reference}
                    onChange={(e) => orderForm.setData('supplier_order_reference', e.target.value)}
                    placeholder="e.g. PO-2026-1188"
                  />
                </div>
              </div>

              <div style={{ display: 'grid', gridTemplateColumns: isOwner ? '1fr 1fr' : '1fr', gap: '0.75rem' }}>
                {isOwner && (
                  <div className="workshop-form-group">
                    <label htmlFor="ord-cost">Supplier Unit Cost (Kobo, Owner Only)</label>
                    <input
                      id="ord-cost"
                      type="number"
                      min="0"
                      value={orderForm.data.unit_cost_kobo}
                      onChange={(e) => orderForm.setData('unit_cost_kobo', e.target.value)}
                      placeholder="e.g. 2800000 for ₦28,000"
                    />
                  </div>
                )}
                <div className="workshop-form-group">
                  <label htmlFor="ord-eta">Estimated Delivery Date</label>
                  <input
                    id="ord-eta"
                    type="date"
                    value={orderForm.data.estimated_delivery_date}
                    onChange={(e) => orderForm.setData('estimated_delivery_date', e.target.value)}
                  />
                </div>
              </div>

              <div className="workshop-modal-actions">
                <button
                  type="button"
                  onClick={() => setShowOrderModal(false)}
                  className="workshop-btn workshop-btn-secondary"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={orderForm.processing}
                  className="workshop-btn workshop-btn-primary"
                >
                  {orderForm.processing ? 'Saving...' : 'Record Supplier Order'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Receive Part Modal */}
      <ReceivePartModal
        isOpen={Boolean(activeReceivingPart)}
        onClose={() => setActiveReceivingPart(null)}
        jobReference={job.reference}
        part={activeReceivingPart}
      />

      {/* Requisition from Retail Modal */}
      <TransferFromRetailModal
        isOpen={showRetailModal}
        onClose={() => setShowRetailModal(false)}
        job={job}
        retailProducts={retailProducts}
        workshopParts={availableWorkshopParts}
      />
    </div>
  );
}
