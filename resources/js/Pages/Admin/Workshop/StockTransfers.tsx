import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface TransferItem {
  id: number;
  reference: string;
  product_id: number;
  workshop_part_id: number | null;
  service_job_id: number | null;
  quantity: number;
  product_cost_kobo: number | null;
  status: 'pending_owner_approval' | 'approved' | 'rejected' | 'reversed';
  initiated_by: { id: number; name: string };
  approved_by?: { id: number; name: string } | null;
  approved_at: string | null;
  rejection_reason: string | null;
  notes: string | null;
  created_at: string;
  product?: { id: number; name: string; sku: string };
  workshop_part?: { id: number; name: string; part_number: string };
}

interface AvailableProduct {
  id: number;
  name: string;
  sku: string;
  available: number;
}

interface WorkshopPartOption {
  id: number;
  name: string;
  part_number: string;
}

interface Props {
  transfers: {
    data: TransferItem[];
    current_page: number;
    last_page: number;
  };
  products: AvailableProduct[];
  workshopParts: WorkshopPartOption[];
  isOwner: boolean;
}

export default function StockTransfers({ transfers, products, workshopParts, isOwner }: Props) {
  const [showCreateModal, setShowCreateModal] = useState(false);
  const [rejectingTransfer, setRejectingTransfer] = useState<TransferItem | null>(null);
  const [reversingTransfer, setReversingTransfer] = useState<TransferItem | null>(null);

  const createForm = useForm({
    product_id: products[0]?.id || '',
    workshop_part_id: workshopParts[0]?.id || '',
    quantity: 1,
    notes: '',
  });

  const rejectForm = useForm({
    rejection_reason: '',
  });

  const reverseForm = useForm({
    reversal_reason: '',
  });

  const handleCreateSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    createForm.post('/admin/workshop/transfers', {
      onSuccess: () => {
        setShowCreateModal(false);
        createForm.reset();
      },
    });
  };

  const handleApprove = (transfer: TransferItem) => {
    if (confirm(`Are you sure you want to approve transfer ${transfer.reference}? This will deduct ${transfer.quantity} units from retail and credit the workshop.`)) {
      router.post(`/admin/workshop/transfers/${transfer.id}/approve`);
    }
  };

  const handleRejectSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!rejectingTransfer) return;

    rejectForm.post(`/admin/workshop/transfers/${rejectingTransfer.id}/reject`, {
      onSuccess: () => {
        setRejectingTransfer(null);
        rejectForm.reset();
      },
    });
  };

  const handleReverseSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!reversingTransfer) return;

    reverseForm.post(`/admin/workshop/transfers/${reversingTransfer.id}/reverse`, {
      onSuccess: () => {
        setReversingTransfer(null);
        reverseForm.reset();
      },
    });
  };

  const selectedProduct = products.find((p) => p.id === Number(createForm.data.product_id));

  return (
    <AdminLayout>
      <Head title="Retail to Workshop Stock Transfers — ASATECHUB" />

      <div className="workshop-container">
        <div className="workshop-header">
          <div>
            <h1 className="workshop-title">Retail-to-Workshop Stock Transfers</h1>
            <p className="workshop-subtitle">
              Dual-ledger inventory transfer bridge with mandatory Owner approval
            </p>
          </div>
          <div>
            <button
              type="button"
              className="workshop-btn workshop-btn-primary"
              onClick={() => setShowCreateModal(true)}
            >
              + Initiate Stock Transfer
            </button>
          </div>
        </div>

        <div className="workshop-table-wrapper">
          <table className="workshop-table">
            <thead>
              <tr>
                <th>Reference</th>
                <th>Retail Product</th>
                <th>Destination Part</th>
                <th>Quantity</th>
                <th>Initiated By</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {transfers.data.length === 0 ? (
                <tr>
                  <td colSpan={7} style={{ textAlign: 'center', padding: '2rem' }}>
                    <div style={{ color: 'var(--color-muted)' }}>
                      No retail-to-workshop stock transfers recorded.
                    </div>
                  </td>
                </tr>
              ) : (
                transfers.data.map((t) => (
                  <tr key={t.id}>
                    <td>
                      <code style={{ fontWeight: 700, color: 'var(--color-navy)' }}>
                        {t.reference}
                      </code>
                      <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                        {new Date(t.created_at).toLocaleDateString()}
                      </div>
                    </td>
                    <td>
                      <div style={{ fontWeight: 600 }}>{t.product?.name || `Product #${t.product_id}`}</div>
                      <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                        SKU: {t.product?.sku}
                      </div>
                    </td>
                    <td>
                      <div>{t.workshop_part?.name || 'General Workshop Stock'}</div>
                      {t.workshop_part?.part_number && (
                        <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                          {t.workshop_part.part_number}
                        </div>
                      )}
                    </td>
                    <td>
                      <b>{t.quantity}</b> units
                    </td>
                    <td>
                      <div>{t.initiated_by.name}</div>
                    </td>
                    <td>
                      {t.status === 'pending_owner_approval' && (
                        <span className="part-badge part-badge-needed">Pending Owner</span>
                      )}
                      {t.status === 'approved' && (
                        <span className="part-badge part-badge-fitted">Approved</span>
                      )}
                      {t.status === 'rejected' && (
                        <span className="part-badge part-badge-removed">Rejected</span>
                      )}
                      {t.status === 'reversed' && (
                        <span className="part-badge part-badge-ordered">Reversed</span>
                      )}
                    </td>
                    <td>
                      <div style={{ display: 'flex', gap: '6px' }}>
                        {t.status === 'pending_owner_approval' && isOwner && (
                          <>
                            <button
                              type="button"
                              className="workshop-btn workshop-btn-primary workshop-btn-sm"
                              onClick={() => handleApprove(t)}
                            >
                              Approve
                            </button>
                            <button
                              type="button"
                              className="workshop-btn workshop-btn-danger workshop-btn-sm"
                              onClick={() => setRejectingTransfer(t)}
                            >
                              Reject
                            </button>
                          </>
                        )}
                        {t.status === 'approved' && isOwner && (
                          <button
                            type="button"
                            className="workshop-btn workshop-btn-secondary workshop-btn-sm"
                            onClick={() => setReversingTransfer(t)}
                          >
                            Reverse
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

        {/* Modal: Initiate Transfer */}
        {showCreateModal && (
          <div
            style={{
              position: 'fixed',
              inset: 0,
              backgroundColor: 'rgba(15, 23, 42, 0.6)',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              zIndex: 50,
              padding: '1rem',
            }}
          >
            <div
              style={{
                background: 'var(--color-surface)',
                borderRadius: 'var(--radius-md)',
                padding: '1.5rem',
                maxWidth: '480px',
                width: '100%',
                boxShadow: '0 20px 25px -5px rgba(0, 0, 0, 0.1)',
              }}
            >
              <h3 style={{ marginTop: 0, color: 'var(--color-navy)' }}>
                Initiate Retail-to-Workshop Transfer
              </h3>
              <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', marginBottom: '1rem' }}>
                Move items from retail shop inventory to workshop stock. Requires Owner approval before stock balances change.
              </p>

              <form onSubmit={handleCreateSubmit} className="workshop-modal-form">
                <div className="workshop-form-group">
                  <label>Source Retail Product *</label>
                  <select
                    required
                    value={createForm.data.product_id}
                    onChange={(e) => createForm.setData('product_id', e.target.value)}
                  >
                    {products.map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.name} ({p.sku}) — Available: {p.available}
                      </option>
                    ))}
                  </select>
                  {selectedProduct && (
                    <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                      Available for transfer: <b>{selectedProduct.available}</b> units
                    </div>
                  )}
                </div>

                <div className="workshop-form-group">
                  <label>Destination Workshop Part</label>
                  <select
                    value={createForm.data.workshop_part_id}
                    onChange={(e) => createForm.setData('workshop_part_id', e.target.value)}
                  >
                    <option value="">-- General Stock / Not Mapped --</option>
                    {workshopParts.map((wp) => (
                      <option key={wp.id} value={wp.id}>
                        {wp.name} ({wp.part_number})
                      </option>
                    ))}
                  </select>
                </div>

                <div className="workshop-form-group">
                  <label>Transfer Quantity *</label>
                  <input
                    type="number"
                    min="1"
                    max={selectedProduct?.available || 9999}
                    required
                    value={createForm.data.quantity}
                    onChange={(e) => createForm.setData('quantity', parseInt(e.target.value) || 1)}
                  />
                </div>

                <div className="workshop-form-group">
                  <label>Reason / Transfer Notes</label>
                  <textarea
                    rows={2}
                    placeholder="e.g. Needed for bench laptop repairs"
                    value={createForm.data.notes}
                    onChange={(e) => createForm.setData('notes', e.target.value)}
                  />
                </div>

                <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '8px', marginTop: '1rem' }}>
                  <button
                    type="button"
                    className="workshop-btn workshop-btn-secondary"
                    onClick={() => setShowCreateModal(false)}
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    className="workshop-btn workshop-btn-primary"
                    disabled={createForm.processing}
                  >
                    {createForm.processing ? 'Submitting...' : 'Submit Request'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* Modal: Reject Transfer */}
        {rejectingTransfer && (
          <div
            style={{
              position: 'fixed',
              inset: 0,
              backgroundColor: 'rgba(15, 23, 42, 0.6)',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              zIndex: 50,
              padding: '1rem',
            }}
          >
            <div
              style={{
                background: 'var(--color-surface)',
                borderRadius: 'var(--radius-md)',
                padding: '1.5rem',
                maxWidth: '400px',
                width: '100%',
                boxShadow: '0 20px 25px -5px rgba(0, 0, 0, 0.1)',
              }}
            >
              <h3 style={{ marginTop: 0, color: '#DC2626' }}>Reject Stock Transfer</h3>
              <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', marginBottom: '1rem' }}>
                Provide a reason for rejecting transfer <b>{rejectingTransfer.reference}</b>:
              </p>

              <form onSubmit={handleRejectSubmit} className="workshop-modal-form">
                <div className="workshop-form-group">
                  <label>Rejection Reason *</label>
                  <textarea
                    rows={3}
                    required
                    value={rejectForm.data.rejection_reason}
                    onChange={(e) => rejectForm.setData('rejection_reason', e.target.value)}
                  />
                </div>

                <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '8px', marginTop: '1rem' }}>
                  <button
                    type="button"
                    className="workshop-btn workshop-btn-secondary"
                    onClick={() => setRejectingTransfer(null)}
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    className="workshop-btn workshop-btn-danger"
                    disabled={rejectForm.processing}
                  >
                    Reject Transfer
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* Modal: Reverse Transfer */}
        {reversingTransfer && (
          <div
            style={{
              position: 'fixed',
              inset: 0,
              backgroundColor: 'rgba(15, 23, 42, 0.6)',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              zIndex: 50,
              padding: '1rem',
            }}
          >
            <div
              style={{
                background: 'var(--color-surface)',
                borderRadius: 'var(--radius-md)',
                padding: '1.5rem',
                maxWidth: '400px',
                width: '100%',
                boxShadow: '0 20px 25px -5px rgba(0, 0, 0, 0.1)',
              }}
            >
              <h3 style={{ marginTop: 0, color: 'var(--color-navy)' }}>Reverse Stock Transfer</h3>
              <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', marginBottom: '1rem' }}>
                Reversing transfer <b>{reversingTransfer.reference}</b> will credit retail inventory and debit workshop stock.
              </p>

              <form onSubmit={handleReverseSubmit} className="workshop-modal-form">
                <div className="workshop-form-group">
                  <label>Reversal Reason *</label>
                  <textarea
                    rows={3}
                    required
                    value={reverseForm.data.reversal_reason}
                    onChange={(e) => reverseForm.setData('reversal_reason', e.target.value)}
                  />
                </div>

                <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '8px', marginTop: '1rem' }}>
                  <button
                    type="button"
                    className="workshop-btn workshop-btn-secondary"
                    onClick={() => setReversingTransfer(null)}
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    className="workshop-btn workshop-btn-primary"
                    disabled={reverseForm.processing}
                  >
                    Confirm Reversal
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}
      </div>
    </AdminLayout>
  );
}
