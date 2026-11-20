import React from 'react';
import { Head } from '@inertiajs/react';

interface PickSlipItem {
  id: number;
  sku: string;
  product_name: string;
  product_spec_summary: string;
  quantity: number;
  picked_quantity: number;
}

interface PickSlipProps {
  order: {
    reference: string;
    customer_name: string;
    customer_phone: string;
    fulfilment_type: 'delivery' | 'collection';
    fulfilment_status: string;
    paid_at: string | null;
    items: PickSlipItem[];
  };
}

export default function PickSlip({ order }: PickSlipProps) {
  return (
    <div style={{ maxWidth: '800px', margin: '0 auto', padding: '32px', fontFamily: 'sans-serif', color: '#0F172A' }}>
      <Head title={`Pick Slip — ${order.reference}`} />

      {/* Header */}
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', borderBottom: '2px solid #050B50', paddingBottom: '16px', marginBottom: '24px' }}>
        <div>
          <picture>
            <source srcSet="/images/brand/asatechub-horizontal-with-tagline.webp" type="image/webp" />
            <img
              src="/images/brand/asatechub-horizontal-with-tagline.png"
              alt="ASATECHUB — Technology • Reliability • Customer Satisfaction"
              className="brand-doc-logo"
              width={200}
              height={48}
              loading="eager"
            />
          </picture>
          <p style={{ margin: '6px 0 0 0', fontSize: '12px', color: '#64748B' }}>
            Kaduna State, Nigeria &bull; asatechub.com
          </p>
        </div>

        <div style={{ textAlign: 'right' }}>
          <h2 style={{ margin: 0, fontSize: '18px', fontWeight: 800, color: '#0737A6' }}>WAREHOUSE PICK SLIP</h2>
          <div style={{ fontSize: '16px', fontWeight: 900, marginTop: '4px' }}>{order.reference}</div>
          <div style={{ fontSize: '12px', color: '#64748B', marginTop: '2px' }}>
            Paid At: {order.paid_at || 'Verified'}
          </div>
        </div>
      </div>

      {/* Order & Customer Summary */}
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '20px', background: '#F8FAFC', padding: '16px', borderRadius: '8px', border: '1px solid #E2E8F0', marginBottom: '24px' }}>
        <div>
          <div style={{ fontSize: '11px', textTransform: 'uppercase', color: '#64748B', fontWeight: 700 }}>Customer Details</div>
          <div style={{ fontWeight: 800, fontSize: '15px', color: '#0F172A', marginTop: '2px' }}>{order.customer_name}</div>
          <div style={{ fontSize: '13px', color: '#64748B' }}>{order.customer_phone}</div>
        </div>

        <div>
          <div style={{ fontSize: '11px', textTransform: 'uppercase', color: '#64748B', fontWeight: 700 }}>Fulfilment Routing</div>
          <div style={{ fontWeight: 800, fontSize: '15px', color: '#0F172A', marginTop: '2px' }}>
            {order.fulfilment_type === 'collection' ? '🏢 Kaduna Centre Pickup Desk' : '🚚 Courier Dispatch'}
          </div>
          <div style={{ fontSize: '13px', color: '#64748B' }}>Stage: {order.fulfilment_status.toUpperCase()}</div>
        </div>
      </div>

      {/* Items to Pick */}
      <table style={{ width: '100%', borderCollapse: 'collapse', marginBottom: '32px' }}>
        <thead>
          <tr style={{ background: '#050B50', color: '#FFFFFF' }}>
            <th style={{ padding: '10px 12px', textAlign: 'left', fontSize: '12px', fontWeight: 800 }}>Item #</th>
            <th style={{ padding: '10px 12px', textAlign: 'left', fontSize: '12px', fontWeight: 800 }}>SKU</th>
            <th style={{ padding: '10px 12px', textAlign: 'left', fontSize: '12px', fontWeight: 800 }}>Product Description</th>
            <th style={{ padding: '10px 12px', textAlign: 'center', fontSize: '12px', fontWeight: 800 }}>Qty to Pick</th>
            <th style={{ padding: '10px 12px', textAlign: 'center', fontSize: '12px', fontWeight: 800 }}>Picked Check</th>
          </tr>
        </thead>
        <tbody>
          {order.items.map((item, idx) => (
            <tr key={item.id} style={{ borderBottom: '1px solid #E2E8F0' }}>
              <td style={{ padding: '12px', fontSize: '13px', fontWeight: 700 }}>#{idx + 1}</td>
              <td style={{ padding: '12px', fontSize: '12px', fontFamily: 'monospace', color: '#0737A6', fontWeight: 800 }}>
                {item.sku}
              </td>
              <td style={{ padding: '12px' }}>
                <div style={{ fontWeight: 800, fontSize: '14px', color: '#0F172A' }}>{item.product_name}</div>
                <div style={{ fontSize: '12px', color: '#64748B', marginTop: '2px' }}>{item.product_spec_summary}</div>
              </td>
              <td style={{ padding: '12px', textAlign: 'center', fontSize: '16px', fontWeight: 900, color: '#050B50' }}>
                {item.quantity}
              </td>
              <td style={{ padding: '12px', textAlign: 'center' }}>
                <div style={{ width: '24px', height: '24px', border: '2px solid #64748B', borderRadius: '4px', margin: '0 auto' }}>
                  {item.picked_quantity >= item.quantity && '✓'}
                </div>
              </td>
            </tr>
          ))}
        </tbody>
      </table>

      {/* Warehouse Signoff Box */}
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '32px', marginTop: '48px', paddingTop: '24px', borderTop: '1px dashed #CBD5E1' }}>
        <div>
          <div style={{ fontSize: '12px', fontWeight: 700, color: '#64748B', marginBottom: '32px' }}>
            Picked By (Warehouse Officer):
          </div>
          <div style={{ borderBottom: '1px solid #0F172A', width: '220px' }}></div>
          <div style={{ fontSize: '11px', color: '#64748B', marginTop: '4px' }}>Name & Signature / Date</div>
        </div>

        <div>
          <div style={{ fontSize: '12px', fontWeight: 700, color: '#64748B', marginBottom: '32px' }}>
            Inspected & Packed By:
          </div>
          <div style={{ borderBottom: '1px solid #0F172A', width: '220px' }}></div>
          <div style={{ fontSize: '11px', color: '#64748B', marginTop: '4px' }}>Name & Signature / Date</div>
        </div>
      </div>

      {/* Print Controls (hidden during print) */}
      <div style={{ marginTop: '32px', textAlign: 'center' }} className="no-print">
        <button
          type="button"
          onClick={() => window.print()}
          style={{
            background: '#0737A6',
            color: '#FFFFFF',
            border: 'none',
            padding: '10px 24px',
            borderRadius: '6px',
            fontWeight: 800,
            cursor: 'pointer',
          }}
        >
          🖨️ Print Warehouse Pick Slip
        </button>
      </div>

      <style>{`
        @media print {
          .no-print { display: none !important; }
          body { margin: 0; padding: 0; }
        }
      `}</style>
    </div>
  );
}
