import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';

interface RetailProductOption {
  id: number;
  name: string;
  sku: string;
  available?: number;
  on_hand?: number;
}

interface WorkshopPartOption {
  id: number;
  name: string;
  sku: string;
  available?: number;
}

interface TransferFromRetailModalProps {
  isOpen: boolean;
  onClose: () => void;
  job: { id: number; reference: string };
  retailProducts?: RetailProductOption[];
  workshopParts?: WorkshopPartOption[];
}

export default function TransferFromRetailModal({
  isOpen,
  onClose,
  job,
  retailProducts = [],
  workshopParts = [],
}: TransferFromRetailModalProps) {
  if (!isOpen) return null;

  const { data, setData, post, processing, errors, reset } = useForm({
    product_id: retailProducts.length > 0 ? String(retailProducts[0].id) : '',
    workshop_part_id: workshopParts.length > 0 ? String(workshopParts[0].id) : '',
    quantity: 1,
    service_job_id: job.id,
    reason: `Parts allocation transfer for service job ${job.reference}`,
  });

  const selectedRetail = retailProducts.find((p) => String(p.id) === String(data.product_id));

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/admin/workshop/transfers', {
      onSuccess: () => {
        reset();
        onClose();
      },
    });
  };

  return (
    <div className="workshop-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="transfer-retail-title">
      <div className="workshop-modal" style={{ maxWidth: '600px' }}>
        <div className="workshop-modal-header">
          <div>
            <h3 id="transfer-retail-title" className="workshop-modal-title">
              Transfer Part from Retail Inventory
            </h3>
            <p className="workshop-modal-subtitle">
              Initiate retail-to-workshop stock requisition for Job {job.reference}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="workshop-btn workshop-btn-secondary workshop-btn-sm"
            aria-label="Close modal"
          >
            ✕
          </button>
        </div>

        <form onSubmit={handleSubmit} className="workshop-modal-form">
          <div style={{ background: 'var(--color-surface-alt)', padding: '0.75rem 1rem', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', fontSize: '0.8125rem' }}>
            <strong style={{ color: 'var(--color-navy)' }}>Owner Authorization Boundary:</strong> Creating a transfer logs a requisition in <code>pending_owner_approval</code> status. Retail inventory remains untouched until the Owner approves the transfer.
          </div>

          <div className="workshop-form-group">
            <label htmlFor="trf-product">Source Retail Product</label>
            <select
              id="trf-product"
              value={data.product_id}
              onChange={(e) => setData('product_id', e.target.value)}
              required
            >
              <option value="">— Select Retail Product —</option>
              {retailProducts.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name} ({p.sku}) — Available: {p.available ?? 'N/A'}
                </option>
              ))}
            </select>
            {errors.product_id && <div className="workshop-form-error">{errors.product_id}</div>}
          </div>

          <div className="workshop-form-group">
            <label htmlFor="trf-workshop-part">Target Workshop Part (Destination SKU)</label>
            <select
              id="trf-workshop-part"
              value={data.workshop_part_id}
              onChange={(e) => setData('workshop_part_id', e.target.value)}
              required
            >
              <option value="">— Select Target Workshop Part —</option>
              {workshopParts.map((wp) => (
                <option key={wp.id} value={wp.id}>
                  {wp.name} ({wp.sku}) — Available: {wp.available ?? 'N/A'}
                </option>
              ))}
            </select>
            {errors.workshop_part_id && <div className="workshop-form-error">{errors.workshop_part_id}</div>}
          </div>

          <div className="workshop-form-group">
            <label htmlFor="trf-qty">Transfer Quantity</label>
            <input
              id="trf-qty"
              type="number"
              min="1"
              max={selectedRetail?.available ? Math.max(1, selectedRetail.available) : undefined}
              value={data.quantity}
              onChange={(e) => setData('quantity', parseInt(e.target.value) || 1)}
              required
            />
            {selectedRetail && selectedRetail.available !== undefined && (
              <span style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                Maximum transferable retail units: {selectedRetail.available}
              </span>
            )}
            {errors.quantity && <div className="workshop-form-error">{errors.quantity}</div>}
          </div>

          <div className="workshop-form-group">
            <label htmlFor="trf-reason">Requisition Reason / Reference</label>
            <textarea
              id="trf-reason"
              rows={2}
              value={data.reason}
              onChange={(e) => setData('reason', e.target.value)}
              placeholder="Explain why this retail unit is being requisitioned for workshop use"
              required
            />
            {errors.reason && <div className="workshop-form-error">{errors.reason}</div>}
          </div>

          <div className="workshop-modal-actions">
            <button
              type="button"
              onClick={onClose}
              className="workshop-btn workshop-btn-secondary"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={processing}
              className="workshop-btn workshop-btn-primary"
            >
              {processing ? 'Submitting...' : 'Submit Requisition for Owner Approval'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
