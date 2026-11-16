import React, { useState } from 'react';
import { useForm, router } from '@inertiajs/react';

interface Props {
  job: {
    reference: string;
    status: string;
  };
  disclosedFeeKobo: number;
  initialEstimateApproved: boolean;
}

interface EstimateItemInput {
  item_type: 'part' | 'labour';
  description: string;
  quantity: number;
  unit_price: number; // in Naira for input
  is_absorbed_diagnosis?: boolean;
}

export default function TechnicianEstimateBuilder({ job, disclosedFeeKobo, initialEstimateApproved }: Props) {
  const [items, setItems] = useState<EstimateItemInput[]>([
    { item_type: 'labour', description: 'Hardware Diagnostic & Repair Labour', quantity: 1, unit_price: 15000, is_absorbed_diagnosis: true },
    { item_type: 'part', description: 'Replacement Component', quantity: 1, unit_price: 25000, is_absorbed_diagnosis: false },
  ]);

  const { data, setData, post, processing, errors } = useForm<{
    valid_until: string;
    notes_to_customer: string;
    items: Array<{
      item_type: 'part' | 'labour';
      description: string;
      quantity: number;
      unit_price_kobo: number;
      is_absorbed_diagnosis?: boolean;
    }>;
  }>({
    valid_until: '',
    notes_to_customer: '',
    items: [],
  });

  const addItem = (type: 'part' | 'labour') => {
    setItems([
      ...items,
      { item_type: type, description: '', quantity: 1, unit_price: 0, is_absorbed_diagnosis: false },
    ]);
  };

  const removeItem = (index: number) => {
    setItems(items.filter((_, i) => i !== index));
  };

  const updateItem = (index: number, field: keyof EstimateItemInput, value: any) => {
    const updated = [...items];
    updated[index] = { ...updated[index], [field]: value };
    setItems(updated);
  };

  const partsSubtotal = items
    .filter((i) => i.item_type === 'part')
    .reduce((sum, i) => sum + i.quantity * (i.unit_price || 0), 0);

  const labourSubtotal = items
    .filter((i) => i.item_type === 'labour')
    .reduce((sum, i) => sum + i.quantity * (i.unit_price || 0), 0);

  const totalPayable = partsSubtotal + labourSubtotal;
  const absorbedNaira = disclosedFeeKobo / 100;

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    const formattedItems = items.map((i) => ({
      item_type: i.item_type,
      description: i.description,
      quantity: Number(i.quantity) || 1,
      unit_price_kobo: Math.round((Number(i.unit_price) || 0) * 100),
      is_absorbed_diagnosis: !!i.is_absorbed_diagnosis,
    }));

    router.post(`/admin/technician/jobs/${job.reference}/estimates`, {
      ...data,
      items: formattedItems,
    });
  };

  return (
    <div className="estimate-builder-card">
      <h3 style={{ margin: '0 0 16px', fontSize: '18px', color: 'var(--color-navy)' }}>
        Itemized Repair Estimate Builder
      </h3>

      <form onSubmit={handleSubmit}>
        <div style={{ display: 'flex', gap: '8px', marginBottom: '12px' }}>
          <button
            type="button"
            onClick={() => addItem('part')}
            className="btn btn-secondary"
            style={{ fontSize: '13px', padding: '6px 12px' }}
          >
            + Add Replacement Part
          </button>
          <button
            type="button"
            onClick={() => addItem('labour')}
            className="btn btn-secondary"
            style={{ fontSize: '13px', padding: '6px 12px' }}
          >
            + Add Technical Labour
          </button>
        </div>

        <div style={{ overflowX: 'auto' }}>
          <table className="estimate-items-table">
            <thead>
              <tr>
                <th style={{ width: '15%' }}>Type</th>
                <th style={{ width: '45%' }}>Description</th>
                <th style={{ width: '12%' }}>Qty</th>
                <th style={{ width: '18%' }}>Unit Price (₦)</th>
                <th style={{ width: '10%' }}>Action</th>
              </tr>
            </thead>
            <tbody>
              {items.map((item, idx) => (
                <tr key={idx} className={item.is_absorbed_diagnosis ? 'absorbed-row' : ''}>
                  <td>
                    <span style={{
                      display: 'inline-block',
                      padding: '2px 8px',
                      borderRadius: '4px',
                      fontSize: '11px',
                      fontWeight: 600,
                      backgroundColor: item.item_type === 'part' ? '#E0E7FF' : '#FEF3C7',
                      color: item.item_type === 'part' ? '#3730A3' : '#92400E',
                    }}>
                      {item.item_type === 'part' ? 'PART' : 'LABOUR'}
                    </span>
                  </td>
                  <td>
                    <input
                      type="text"
                      value={item.description}
                      onChange={(e) => updateItem(idx, 'description', e.target.value)}
                      placeholder="Line item description"
                      required
                    />
                  </td>
                  <td>
                    <input
                      type="number"
                      min="1"
                      value={item.quantity}
                      onChange={(e) => updateItem(idx, 'quantity', parseInt(e.target.value, 10) || 1)}
                      required
                    />
                  </td>
                  <td>
                    <input
                      type="number"
                      min="0"
                      step="100"
                      value={item.unit_price}
                      onChange={(e) => updateItem(idx, 'unit_price', parseFloat(e.target.value) || 0)}
                      required
                    />
                  </td>
                  <td>
                    {items.length > 1 && (
                      <button
                        type="button"
                        onClick={() => removeItem(idx)}
                        style={{ background: 'none', border: 'none', color: 'var(--color-danger)', cursor: 'pointer', fontSize: '14px' }}
                      >
                        ✕
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {/* DEC-02 Absorption Transparency Box */}
        {absorbedNaira > 0 && (
          <div style={{ backgroundColor: '#F0FDF4', border: '1px solid #BBF7D0', padding: '10px 14px', borderRadius: '6px', fontSize: '13px', color: '#166534', margin: '12px 0' }}>
            <strong>DEC-02 Diagnosis Fee Absorption:</strong> Disclosed intake fee (₦{absorbedNaira.toLocaleString()}) is included in the labour total above. No duplicate fee is charged when repair proceeds.
          </div>
        )}

        <div className="estimate-subtotal-box">
          <div className="estimate-subtotal-row">
            <span>Parts Subtotal:</span>
            <span>₦{partsSubtotal.toLocaleString()}</span>
          </div>
          <div className="estimate-subtotal-row">
            <span>Technical Labour Subtotal:</span>
            <span>₦{labourSubtotal.toLocaleString()}</span>
          </div>
          <div className="estimate-subtotal-row total">
            <span>Total Payable on Completion:</span>
            <span>₦{totalPayable.toLocaleString()}</span>
          </div>
        </div>

        <div className="estimate-form-row">
          <div>
            <label style={{ display: 'block', fontSize: '13px', fontWeight: 600, marginBottom: '4px' }}>Estimate Valid Until (Optional)</label>
            <input
              type="date"
              value={data.valid_until}
              onChange={(e) => setData('valid_until', e.target.value)}
              style={{ width: '100%', padding: '8px', border: '1px solid var(--color-border)', borderRadius: '6px' }}
            />
          </div>
          <div>
            <label style={{ display: 'block', fontSize: '13px', fontWeight: 600, marginBottom: '4px' }}>Customer Notes / Warranty</label>
            <input
              type="text"
              value={data.notes_to_customer}
              onChange={(e) => setData('notes_to_customer', e.target.value)}
              placeholder="e.g. 30 days warranty on replacement screen"
              style={{ width: '100%', padding: '8px', border: '1px solid var(--color-border)', borderRadius: '6px' }}
            />
          </div>
        </div>

        <div style={{ marginTop: '20px', textAlign: 'right' }}>
          <button
            type="submit"
            disabled={processing}
            className="btn btn-primary"
            style={{ minHeight: '44px', padding: '10px 24px', fontWeight: 600 }}
          >
            {processing ? 'Creating Draft Estimate...' : 'Save Draft Estimate'}
          </button>
        </div>
      </form>
    </div>
  );
}
