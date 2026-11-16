import React from 'react';
import { useForm } from '@inertiajs/react';

interface Props {
  isOpen: boolean;
  onClose: () => void;
  serviceReference: string;
  estimate: {
    id: number;
    version: number;
    total_payable_kobo: number;
    parts_subtotal_kobo: number;
    labour_subtotal_kobo: number;
    valid_until: string | null;
  } | null;
  customerEmail: string;
}

export default function ServiceEstimateReviewModal({ isOpen, onClose, serviceReference, estimate, customerEmail }: Props) {
  const { post, processing } = useForm();

  if (!isOpen || !estimate) {
    return null;
  }

  const handleSend = (e: React.FormEvent) => {
    e.preventDefault();
    post(`/admin/services/${serviceReference}/estimates/${estimate.id}/send`, {
      onSuccess: () => onClose(),
    });
  };

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 9999, display: 'flex', alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(15, 23, 42, 0.6)', padding: '16px' }}>
      <div style={{ backgroundColor: 'var(--color-surface)', borderRadius: '12px', maxWidth: '500px', width: '100%', padding: '24px', boxShadow: '0 20px 25px -5px rgba(0, 0, 0, 0.1)' }}>
        <h3 style={{ margin: '0 0 12px', fontSize: '18px', color: 'var(--color-navy)' }}>
          Dispatch Estimate v{estimate.version} to Customer
        </h3>

        <p style={{ fontSize: '14px', color: 'var(--color-muted)', lineHeight: 1.5, margin: '0 0 16px' }}>
          This will generate a cryptographically secure, hashed single-use decision link and dispatch a quotation email to <strong>{customerEmail}</strong>.
        </p>

        <div style={{ backgroundColor: 'var(--color-surface-alt)', border: '1px solid var(--color-border)', borderRadius: '8px', padding: '12px 16px', marginBottom: '20px', fontSize: '14px' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '6px' }}>
            <span style={{ color: 'var(--color-muted)' }}>Parts Subtotal:</span>
            <span>₦{(estimate.parts_subtotal_kobo / 100).toLocaleString()}</span>
          </div>
          <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '6px' }}>
            <span style={{ color: 'var(--color-muted)' }}>Labour Subtotal:</span>
            <span>₦{(estimate.labour_subtotal_kobo / 100).toLocaleString()}</span>
          </div>
          <div style={{ display: 'flex', justifyContent: 'space-between', fontWeight: 700, color: 'var(--color-blue)', borderTop: '1px solid var(--color-border)', paddingTop: '6px' }}>
            <span>Total Payable on Completion:</span>
            <span>₦{(estimate.total_payable_kobo / 100).toLocaleString()}</span>
          </div>
        </div>

        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '10px' }}>
          <button
            type="button"
            onClick={onClose}
            className="btn btn-secondary"
            style={{ padding: '8px 16px', minHeight: '38px' }}
          >
            Cancel
          </button>
          <button
            type="button"
            onClick={handleSend}
            disabled={processing}
            className="btn btn-primary"
            style={{ padding: '8px 20px', minHeight: '38px', fontWeight: 600 }}
          >
            {processing ? 'Sending...' : 'Confirm & Dispatch Estimate'}
          </button>
        </div>
      </div>
    </div>
  );
}
