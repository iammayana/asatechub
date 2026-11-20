import React from 'react';
import { Head } from '@inertiajs/react';

interface DeliveryNoteItem {
  id: number;
  product_name: string;
  product_spec_summary: string;
  quantity: number;
}

interface DeliveryNoteProps {
  order: {
    reference: string;
    customer_name: string;
    customer_phone: string;
    delivery_address: string | null;
    fulfilment_type: 'delivery' | 'collection';
    fulfilment_status: string;
    courier_name: string | null;
    courier_tracking_reference: string | null;
    dispatched_at: string | null;
    collected_at: string | null;
    items: DeliveryNoteItem[];
  };
  handover: {
    collector_name: string;
    collector_phone: string;
    collector_relationship: string | null;
    id_type_presented: string | null;
    id_reference_masked: string | null;
    handed_over_at: string;
    staff_name: string | null;
    is_owner_override: boolean;
  } | null;
}

export default function DeliveryNote({ order, handover }: DeliveryNoteProps) {
  const isCollection = order.fulfilment_type === 'collection';

  return (
    <div style={{ maxWidth: '800px', margin: '0 auto', padding: '32px', fontFamily: 'sans-serif', color: '#0F172A' }}>
      <Head title={`Delivery Note — ${order.reference}`} />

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
          <h2 style={{ margin: 0, fontSize: '18px', fontWeight: 800, color: '#0737A6' }}>
            {isCollection ? 'COLLECTION HANDOVER DOCKET' : 'DELIVERY DOCKET / DISPATCH SLIP'}
          </h2>
          <div style={{ fontSize: '16px', fontWeight: 900, marginTop: '4px' }}>{order.reference}</div>
          <div style={{ fontSize: '12px', color: '#64748B', marginTop: '2px' }}>
            Status: {order.fulfilment_status.replace(/_/g, ' ').toUpperCase()}
          </div>
        </div>
      </div>

      {/* Recipient & Routing Details */}
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '20px', background: '#F8FAFC', padding: '16px', borderRadius: '8px', border: '1px solid #E2E8F0', marginBottom: '24px' }}>
        <div>
          <div style={{ fontSize: '11px', textTransform: 'uppercase', color: '#64748B', fontWeight: 700 }}>Recipient Information</div>
          <div style={{ fontWeight: 800, fontSize: '15px', color: '#0F172A', marginTop: '2px' }}>{order.customer_name}</div>
          <div style={{ fontSize: '13px', color: '#64748B' }}>{order.customer_phone}</div>
          {order.delivery_address && (
            <div style={{ fontSize: '13px', color: '#0F172A', marginTop: '4px' }}>
              {order.delivery_address}
            </div>
          )}
        </div>

        <div>
          <div style={{ fontSize: '11px', textTransform: 'uppercase', color: '#64748B', fontWeight: 700 }}>
            {isCollection ? 'Pickup Location & Handover' : 'Courier Dispatch Info'}
          </div>
          {isCollection ? (
            <div style={{ fontSize: '13px', color: '#0F172A', marginTop: '2px' }}>
              <div><b>ASATECHUB Kaduna Centre</b></div>
              <div>Collection Counter, Kaduna State</div>
              {handover && (
                <div style={{ marginTop: '4px', color: '#15803D', fontWeight: 700 }}>
                  Collected By: {handover.collector_name} ({handover.collector_relationship || 'Customer'})
                </div>
              )}
            </div>
          ) : (
            <div style={{ fontSize: '13px', color: '#0F172A', marginTop: '2px' }}>
              <div>Courier: <b>{order.courier_name || 'In-House'}</b></div>
              <div>Tracking: <b>{order.courier_tracking_reference || 'N/A'}</b></div>
              <div>Dispatched At: {order.dispatched_at || 'Pending'}</div>
            </div>
          )}
        </div>
      </div>

      {/* Line Items Table */}
      <table style={{ width: '100%', borderCollapse: 'collapse', marginBottom: '32px' }}>
        <thead>
          <tr style={{ background: '#050B50', color: '#FFFFFF' }}>
            <th style={{ padding: '10px 12px', textAlign: 'left', fontSize: '12px', fontWeight: 800 }}>#</th>
            <th style={{ padding: '10px 12px', textAlign: 'left', fontSize: '12px', fontWeight: 800 }}>Product Description</th>
            <th style={{ padding: '10px 12px', textAlign: 'center', fontSize: '12px', fontWeight: 800 }}>Quantity</th>
            <th style={{ padding: '10px 12px', textAlign: 'right', fontSize: '12px', fontWeight: 800 }}>Verification</th>
          </tr>
        </thead>
        <tbody>
          {order.items.map((item, idx) => (
            <tr key={item.id} style={{ borderBottom: '1px solid #E2E8F0' }}>
              <td style={{ padding: '12px', fontSize: '13px', fontWeight: 700 }}>{idx + 1}</td>
              <td style={{ padding: '12px' }}>
                <div style={{ fontWeight: 800, fontSize: '14px', color: '#0F172A' }}>{item.product_name}</div>
                <div style={{ fontSize: '12px', color: '#64748B', marginTop: '2px' }}>{item.product_spec_summary}</div>
              </td>
              <td style={{ padding: '12px', textAlign: 'center', fontSize: '15px', fontWeight: 900, color: '#050B50' }}>
                {item.quantity} unit(s)
              </td>
              <td style={{ padding: '12px', textAlign: 'right', fontSize: '12px', color: '#15803D', fontWeight: 800 }}>
                ✓ Verified
              </td>
            </tr>
          ))}
        </tbody>
      </table>

      {/* Legal Acknowledgement Clause */}
      <div style={{ background: '#F8FAFC', padding: '14px', borderRadius: '6px', border: '1px solid #E2E8F0', fontSize: '12px', color: '#475569', marginBottom: '32px', lineHeight: 1.5 }}>
        <strong>Customer Receipt Acknowledgement:</strong> I confirm receipt of the items listed above in sound condition and complete quantity. I understand that all warranty coverage adheres to ASATECHUB's published hardware warranty policies.
      </div>

      {/* Dual Signatures */}
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '32px', marginTop: '32px' }}>
        <div>
          <div style={{ fontSize: '12px', fontWeight: 700, color: '#64748B', marginBottom: '32px' }}>
            Recipient / Collector Signature:
          </div>
          <div style={{ borderBottom: '1px solid #0F172A', width: '220px' }}></div>
          <div style={{ fontSize: '11px', color: '#64748B', marginTop: '4px' }}>Signature & Date</div>
        </div>

        <div>
          <div style={{ fontSize: '12px', fontWeight: 700, color: '#64748B', marginBottom: '32px' }}>
            Issuing Staff Officer:
          </div>
          <div style={{ borderBottom: '1px solid #0F172A', width: '220px' }}></div>
          <div style={{ fontSize: '11px', color: '#64748B', marginTop: '4px' }}>
            {handover?.staff_name || 'ASATECHUB Officer'} • Signature & Date
          </div>
        </div>
      </div>

      {/* Print Controls */}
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
          🖨️ Print Delivery Docket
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
