import React from 'react';
import { useForm } from '@inertiajs/react';

interface Props {
  isOpen: boolean;
  onClose: () => void;
  serviceReference: string;
  assessment: {
    id: number;
    amount_kobo: number;
    fee_type: string;
  } | null;
}

export default function OwnerFeeWaiverModal({ isOpen, onClose, serviceReference, assessment }: Props) {
  const { data, setData, post, processing, errors, reset } = useForm({
    waiver_reason: '',
  });

  if (!isOpen || !assessment) {
    return null;
  }

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post(`/admin/services/${serviceReference}/fees/${assessment.id}/waive`, {
      onSuccess: () => {
        reset();
        onClose();
      },
    });
  };

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 9999, display: 'flex', alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(15, 23, 42, 0.6)', padding: '16px' }}>
      <div style={{ backgroundColor: 'var(--color-surface)', borderRadius: '12px', maxWidth: '480px', width: '100%', padding: '24px', boxShadow: '0 20px 25px -5px rgba(0, 0, 0, 0.1)' }}>
        <h3 style={{ margin: '0 0 12px', fontSize: '18px', color: 'var(--color-navy)' }}>
          Authorize Diagnostic Fee Waiver
        </h3>

        <div style={{ backgroundColor: '#FEF2F2', border: '1px solid #FECACA', borderRadius: '8px', padding: '12px 14px', marginBottom: '16px', fontSize: '13px', color: '#991B1B' }}>
          <strong>Owner Authority Required:</strong> Waiving this obligation of <strong>₦{(assessment.amount_kobo / 100).toLocaleString()}</strong> will clear the fee balance and make the equipment eligible for customer collection.
        </div>

        <form onSubmit={handleSubmit} className="modal-estimate-form">
          <div>
            <label htmlFor="waiver_reason">Waiver Justification / Business Reason *</label>
            <textarea
              id="waiver_reason"
              rows={3}
              value={data.waiver_reason}
              onChange={(e) => setData('waiver_reason', e.target.value)}
              placeholder="e.g. Unrepairable catastrophic fault; goodwill waiver granted for repeat customer..."
              required
            />
            {errors.waiver_reason && <p style={{ color: 'var(--color-danger)', fontSize: '12px', margin: '-8px 0 12px' }}>{errors.waiver_reason}</p>}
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
              type="submit"
              disabled={processing}
              className="btn btn-primary"
              style={{ backgroundColor: 'var(--color-danger)', borderColor: 'var(--color-danger)', padding: '8px 20px', minHeight: '38px', fontWeight: 600 }}
            >
              {processing ? 'Processing Waiver...' : 'Authorize Fee Waiver'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
