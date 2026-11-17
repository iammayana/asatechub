import React, { useState, useEffect } from 'react';
import { useForm } from '@inertiajs/react';

interface PartItem {
  id: number;
  part_name: string;
  part_number: string | null;
  quantity_needed: number;
  quantity_allocated: number;
  supplier_name: string | null;
  supplier_order_reference: string | null;
}

interface ReceivePartModalProps {
  isOpen: boolean;
  onClose: () => void;
  jobReference: string;
  part: PartItem | null;
}

export default function ReceivePartModal({
  isOpen,
  onClose,
  jobReference,
  part,
}: ReceivePartModalProps) {
  if (!isOpen || !part) return null;

  const { data, setData, post, processing, errors, reset } = useForm({
    supplier_name: part.supplier_name || '',
    supplier_invoice_reference: '',
    quantity_received: part.quantity_needed,
    inspection_condition: 'matches_spec_undamaged',
    quantity_accepted: part.quantity_needed,
    defect_notes: '',
  });

  const handleConditionChange = (condition: string) => {
    setData((prev) => {
      let accepted = prev.quantity_received;
      if (condition === 'wrong_spec' || condition === 'damaged') {
        accepted = 0;
      }
      return {
        ...prev,
        inspection_condition: condition,
        quantity_accepted: accepted,
      };
    });
  };

  const handleReceivedChange = (received: number) => {
    setData((prev) => {
      let accepted = received;
      if (prev.inspection_condition === 'wrong_spec' || prev.inspection_condition === 'damaged') {
        accepted = 0;
      } else if (prev.quantity_accepted > received) {
        accepted = received;
      }
      return {
        ...prev,
        quantity_received: received,
        quantity_accepted: accepted,
      };
    });
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(`/admin/services/jobs/${jobReference}/parts/${part.id}/receive`, {
      onSuccess: () => {
        reset();
        onClose();
      },
    });
  };

  return (
    <div className="workshop-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="receive-part-title">
      <div className="workshop-modal" style={{ maxWidth: '620px' }}>
        <div className="workshop-modal-header">
          <div>
            <h3 id="receive-part-title" className="workshop-modal-title">
              Receive & Inspect Part
            </h3>
            <p className="workshop-modal-subtitle">
              {part.part_name} {part.part_number ? `(${part.part_number})` : ''} — Job {jobReference}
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
            <strong style={{ color: 'var(--color-navy)' }}>POL-3.3-01 Inspection Protocol:</strong> Only inspected, accepted units enter usable inventory and allocate to this service job. Damaged, incorrect-spec, or rejected deliveries post 0 usable stock.
          </div>

          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
            <div className="workshop-form-group">
              <label htmlFor="recv-supplier">Supplier Name</label>
              <input
                id="recv-supplier"
                type="text"
                value={data.supplier_name}
                onChange={(e) => setData('supplier_name', e.target.value)}
                placeholder="e.g. Alaba Electronics"
                required
              />
              {errors.supplier_name && <div className="workshop-form-error">{errors.supplier_name}</div>}
            </div>

            <div className="workshop-form-group">
              <label htmlFor="recv-invoice">Supplier Invoice / Receipt Ref</label>
              <input
                id="recv-invoice"
                type="text"
                value={data.supplier_invoice_reference}
                onChange={(e) => setData('supplier_invoice_reference', e.target.value)}
                placeholder="e.g. INV-2026-9988"
              />
              {errors.supplier_invoice_reference && <div className="workshop-form-error">{errors.supplier_invoice_reference}</div>}
            </div>
          </div>

          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
            <div className="workshop-form-group">
              <label htmlFor="recv-qty">Quantity Delivered / Received</label>
              <input
                id="recv-qty"
                type="number"
                min="1"
                value={data.quantity_received}
                onChange={(e) => handleReceivedChange(parseInt(e.target.value) || 1)}
                required
              />
              {errors.quantity_received && <div className="workshop-form-error">{errors.quantity_received}</div>}
            </div>

            <div className="workshop-form-group">
              <label htmlFor="recv-condition">Physical Quality Condition</label>
              <select
                id="recv-condition"
                value={data.inspection_condition}
                onChange={(e) => handleConditionChange(e.target.value)}
                required
              >
                <option value="matches_spec_undamaged">Matches Spec & Undamaged (Passed)</option>
                <option value="wrong_spec">Wrong Specification (Rejected)</option>
                <option value="damaged">Damaged in Transit / Defective (Rejected)</option>
                <option value="short_quantity">Short Quantity Delivered</option>
              </select>
              {errors.inspection_condition && <div className="workshop-form-error">{errors.inspection_condition}</div>}
            </div>
          </div>

          <div className="workshop-form-group">
            <label htmlFor="recv-accepted">Quantity Accepted to Usable Stock</label>
            <input
              id="recv-accepted"
              type="number"
              min="0"
              max={data.quantity_received}
              value={data.quantity_accepted}
              onChange={(e) => setData('quantity_accepted', parseInt(e.target.value) || 0)}
              disabled={data.inspection_condition === 'wrong_spec' || data.inspection_condition === 'damaged'}
              required
            />
            <span style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
              {data.inspection_condition === 'wrong_spec' || data.inspection_condition === 'damaged'
                ? 'Zero usable stock posted for rejected/defective items.'
                : 'Inspected usable units posted to workshop and allocated to this job.'}
            </span>
            {errors.quantity_accepted && <div className="workshop-form-error">{errors.quantity_accepted}</div>}
          </div>

          <div className="workshop-form-group">
            <label htmlFor="recv-notes">Inspection / Defect Notes</label>
            <textarea
              id="recv-notes"
              rows={2}
              value={data.defect_notes}
              onChange={(e) => setData('defect_notes', e.target.value)}
              placeholder={
                data.inspection_condition !== 'matches_spec_undamaged'
                  ? 'Mandatory: describe defect, incorrect spec, or shortage details'
                  : 'Optional inspection observations'
              }
              required={data.inspection_condition !== 'matches_spec_undamaged'}
            />
            {errors.defect_notes && <div className="workshop-form-error">{errors.defect_notes}</div>}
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
              className={`workshop-btn ${data.inspection_condition !== 'matches_spec_undamaged' && data.quantity_accepted === 0 ? 'workshop-btn-danger' : 'workshop-btn-primary'}`}
            >
              {processing
                ? 'Posting...'
                : data.quantity_accepted === 0
                ? 'Record Rejection (0 Stock)'
                : `Accept ${data.quantity_accepted} Unit(s) to Stock`}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
