import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';

interface WorkshopPartSummary {
  id: number;
  name: string;
  sku: string;
  available: number;
}

export interface TechnicianJobPartItem {
  id: number;
  part_name: string;
  part_number: string | null;
  source_type: 'workshop_stock' | 'ordered_external' | 'retail_transfer';
  status: 'needed' | 'ordered' | 'allocated' | 'received' | 'fitted' | 'removed';
  quantity_needed: number;
  quantity_allocated: number;
  quantity_fitted: number;
  supplier_name?: string | null;
  estimated_delivery_date?: string | null;
  notes?: string | null;
}

interface TechnicianPartsTabProps {
  job: {
    id: number;
    reference: string;
    status: string;
  };
  parts: TechnicianJobPartItem[];
  availableWorkshopParts?: WorkshopPartSummary[];
}

export default function TechnicianPartsTab({
  job,
  parts = [],
  availableWorkshopParts = [],
}: TechnicianPartsTabProps) {
  const [showRequestModal, setShowRequestModal] = useState(false);
  const [activeFittingPart, setActiveFittingPart] = useState<TechnicianJobPartItem | null>(null);

  // Request Part Form
  const requestForm = useForm({
    part_name: '',
    part_number: '',
    workshop_part_id: '',
    source_type: 'workshop_stock',
    quantity_needed: 1,
    notes: '',
  });

  // Fit Part Form
  const fitForm = useForm({
    quantity_fitted: 1,
    notes: '',
  });

  const handleRequestSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    requestForm.post(`/admin/technician/jobs/${job.reference}/parts/request`, {
      onSuccess: () => {
        requestForm.reset();
        setShowRequestModal(false);
      },
    });
  };

  const handleFitSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeFittingPart) return;
    fitForm.post(`/admin/technician/jobs/${job.reference}/parts/${activeFittingPart.id}/fit`, {
      onSuccess: () => {
        fitForm.reset();
        setActiveFittingPart(null);
      },
    });
  };

  const getStatusBadge = (status: string) => {
    switch (status) {
      case 'needed':
        return <span className="workshop-badge workshop-badge-warning">Needed</span>;
      case 'ordered':
        return <span className="workshop-badge workshop-badge-info">Ordered (Awaiting Delivery)</span>;
      case 'allocated':
        return <span className="workshop-badge workshop-badge-info">Allocated from Shelf</span>;
      case 'received':
        return <span className="workshop-badge workshop-badge-success">Ready on Bench</span>;
      case 'fitted':
        return <span className="workshop-badge workshop-badge-success">Fitted to Hardware</span>;
      case 'removed':
        return <span className="workshop-badge workshop-badge-danger">Removed</span>;
      default:
        return <span className="workshop-badge workshop-badge-neutral">{status}</span>;
    }
  };

  return (
    <div style={{ marginTop: '1.5rem', background: 'var(--color-surface)', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', padding: '1.25rem' }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '0.75rem', marginBottom: '1rem', paddingBottom: '0.75rem', borderBottom: '1px solid var(--color-border)' }}>
        <div>
          <h4 style={{ margin: 0, color: 'var(--color-navy)', fontSize: '1.125rem', fontWeight: 700 }}>
            Hardware Components & Replacement Parts
          </h4>
          <p style={{ margin: '0.25rem 0 0', fontSize: '0.8125rem', color: 'var(--color-muted)' }}>
            Request workshop stock, verify allocations, and record physically fitted components.
          </p>
        </div>
        <button
          type="button"
          onClick={() => setShowRequestModal(true)}
          className="workshop-btn workshop-btn-primary workshop-btn-sm"
        >
          + Request Component
        </button>
      </div>

      {/* Parts List */}
      <div className="workshop-table-wrapper">
        <table className="workshop-table">
          <thead>
            <tr>
              <th>Part Name & Number</th>
              <th>Source</th>
              <th>Status</th>
              <th>Quantities (Need / Ready / Fitted)</th>
              <th>Notes / ETA</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            {parts.length === 0 ? (
              <tr>
                <td colSpan={6} style={{ textAlign: 'center', padding: '1.5rem', color: 'var(--color-muted)' }}>
                  No replacement components requested or allocated for this job yet.
                </td>
              </tr>
            ) : (
              parts.map((p) => {
                const canFit = (p.status === 'allocated' || p.status === 'received') && p.quantity_allocated > p.quantity_fitted;
                return (
                  <tr key={p.id}>
                    <td>
                      <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{p.part_name}</div>
                      {p.part_number && (
                        <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                          Model / PN: {p.part_number}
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
                        <span style={{ color: 'var(--color-muted)' }}> / {p.quantity_allocated} ready / {p.quantity_fitted} fitted</span>
                      </div>
                    </td>
                    <td>
                      <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                        {p.estimated_delivery_date && <div>ETA: {p.estimated_delivery_date}</div>}
                        {p.notes && <div>{p.notes}</div>}
                        {!p.estimated_delivery_date && !p.notes && '—'}
                      </div>
                    </td>
                    <td>
                      {canFit ? (
                        <button
                          type="button"
                          onClick={() => {
                            setActiveFittingPart(p);
                            fitForm.setData('quantity_fitted', p.quantity_allocated - p.quantity_fitted);
                          }}
                          className="workshop-btn workshop-btn-cyan workshop-btn-sm"
                          style={{ minHeight: '34px' }}
                        >
                          Mark Fitted
                        </button>
                      ) : p.status === 'fitted' ? (
                        <span style={{ fontSize: '0.8125rem', color: '#15803D', fontWeight: 600 }}>✓ Completed</span>
                      ) : (
                        <span style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>Awaiting stock</span>
                      )}
                    </td>
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>

      {/* Request Component Modal */}
      {showRequestModal && (
        <div className="workshop-modal-backdrop" role="dialog" aria-modal="true">
          <div className="workshop-modal">
            <div className="workshop-modal-header">
              <h3 className="workshop-modal-title">Request Hardware Component</h3>
              <button
                type="button"
                onClick={() => setShowRequestModal(false)}
                className="workshop-btn workshop-btn-secondary workshop-btn-sm"
              >
                ✕
              </button>
            </div>
            <form onSubmit={handleRequestSubmit} className="workshop-modal-form">
              <div className="workshop-form-group">
                <label htmlFor="req-source">Component Source</label>
                <select
                  id="req-source"
                  value={requestForm.data.source_type}
                  onChange={(e) => requestForm.setData('source_type', e.target.value)}
                  required
                >
                  <option value="workshop_stock">Existing Workshop Stock (Bench Shelf)</option>
                  <option value="ordered_external">Order from External Supplier / Vendor</option>
                </select>
              </div>

              {requestForm.data.source_type === 'workshop_stock' && (
                <div className="workshop-form-group">
                  <label htmlFor="req-part-select">Available Workshop Part</label>
                  <select
                    id="req-part-select"
                    value={requestForm.data.workshop_part_id}
                    onChange={(e) => {
                      const selected = availableWorkshopParts.find((wp) => String(wp.id) === e.target.value);
                      requestForm.setData({
                        ...requestForm.data,
                        workshop_part_id: e.target.value,
                        part_name: selected?.name || requestForm.data.part_name,
                        part_number: selected?.sku || requestForm.data.part_number,
                      });
                    }}
                  >
                    <option value="">— Select Stocked Part (or enter custom below) —</option>
                    {availableWorkshopParts.map((wp) => (
                      <option key={wp.id} value={wp.id}>
                        {wp.name} ({wp.sku}) — {wp.available} available
                      </option>
                    ))}
                  </select>
                </div>
              )}

              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
                <div className="workshop-form-group">
                  <label htmlFor="req-name">Component Name / Spec</label>
                  <input
                    id="req-name"
                    type="text"
                    value={requestForm.data.part_name}
                    onChange={(e) => requestForm.setData('part_name', e.target.value)}
                    placeholder="e.g. 8GB DDR4 3200MHz RAM"
                    required
                  />
                  {requestForm.errors.part_name && (
                    <div className="workshop-form-error">{requestForm.errors.part_name}</div>
                  )}
                </div>

                <div className="workshop-form-group">
                  <label htmlFor="req-num">Model / Part Number</label>
                  <input
                    id="req-num"
                    type="text"
                    value={requestForm.data.part_number}
                    onChange={(e) => requestForm.setData('part_number', e.target.value)}
                    placeholder="e.g. KVR32S22S8/8"
                  />
                </div>
              </div>

              <div className="workshop-form-group">
                <label htmlFor="req-qty">Quantity Needed</label>
                <input
                  id="req-qty"
                  type="number"
                  min="1"
                  value={requestForm.data.quantity_needed}
                  onChange={(e) => requestForm.setData('quantity_needed', parseInt(e.target.value) || 1)}
                  required
                />
                {requestForm.errors.quantity_needed && (
                  <div className="workshop-form-error">{requestForm.errors.quantity_needed}</div>
                )}
              </div>

              <div className="workshop-form-group">
                <label htmlFor="req-notes">Reason / Fault Diagnostic Notes</label>
                <textarea
                  id="req-notes"
                  rows={2}
                  value={requestForm.data.notes}
                  onChange={(e) => requestForm.setData('notes', e.target.value)}
                  placeholder="Explain why this component is required for the repair"
                />
              </div>

              <div className="workshop-modal-actions">
                <button
                  type="button"
                  onClick={() => setShowRequestModal(false)}
                  className="workshop-btn workshop-btn-secondary"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={requestForm.processing}
                  className="workshop-btn workshop-btn-primary"
                >
                  {requestForm.processing ? 'Submitting...' : 'Submit Parts Request'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Mark Fitted Modal */}
      {activeFittingPart && (
        <div className="workshop-modal-backdrop" role="dialog" aria-modal="true">
          <div className="workshop-modal" style={{ maxWidth: '520px' }}>
            <div className="workshop-modal-header">
              <h3 className="workshop-modal-title">Mark Component as Fitted</h3>
              <button
                type="button"
                onClick={() => setActiveFittingPart(null)}
                className="workshop-btn workshop-btn-secondary workshop-btn-sm"
              >
                ✕
              </button>
            </div>
            <form onSubmit={handleFitSubmit} className="workshop-modal-form">
              <div style={{ background: 'var(--color-surface-alt)', padding: '0.75rem 1rem', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', fontSize: '0.8125rem' }}>
                <strong style={{ color: 'var(--color-navy)' }}>Hardware Fitting Confirmation:</strong> Marking this component as fitted simultaneously decrements On Hand and Allocated stock, locking the part permanently to customer device <strong>{job.reference}</strong>.
              </div>

              <div className="workshop-form-group">
                <label htmlFor="fit-qty">Quantity Fitted</label>
                <input
                  id="fit-qty"
                  type="number"
                  min="1"
                  max={activeFittingPart.quantity_allocated - activeFittingPart.quantity_fitted}
                  value={fitForm.data.quantity_fitted}
                  onChange={(e) => fitForm.setData('quantity_fitted', parseInt(e.target.value) || 1)}
                  required
                />
                {fitForm.errors.quantity_fitted && (
                  <div className="workshop-form-error">{fitForm.errors.quantity_fitted}</div>
                )}
              </div>

              <div className="workshop-form-group">
                <label htmlFor="fit-notes">Bench Fitting Notes</label>
                <textarea
                  id="fit-notes"
                  rows={2}
                  value={fitForm.data.notes}
                  onChange={(e) => fitForm.setData('notes', e.target.value)}
                  placeholder="Record serial number fitted or thermal test observations"
                />
              </div>

              <div className="workshop-modal-actions">
                <button
                  type="button"
                  onClick={() => setActiveFittingPart(null)}
                  className="workshop-btn workshop-btn-secondary"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={fitForm.processing}
                  className="workshop-btn workshop-btn-cyan"
                >
                  {fitForm.processing ? 'Recording...' : 'Confirm Fitting to Hardware'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
