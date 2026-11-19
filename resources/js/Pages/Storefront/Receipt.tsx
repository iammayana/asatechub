import React from 'react';
import { Head, Link } from '@inertiajs/react';
import StorefrontLayout from '@/Layouts/StorefrontLayout';

interface ReceiptItem {
  name: string;
  spec_summary: string | null;
  quantity: number;
  unit_price_naira: string;
  line_total_naira: string;
}

interface ReceiptData {
  reference: string;
  customer_name: string;
  customer_email: string;
  customer_phone: string;
  fulfilment_type: 'delivery' | 'collection';
  delivery_address: string | null;
  paid_at: string;
  subtotal_naira: string;
  delivery_fee_naira: string;
  total_amount_naira: string;
  items: ReceiptItem[];
}

interface Props {
  receipt: ReceiptData;
}

export default function Receipt({ receipt }: Props) {
  return (
    <StorefrontLayout title={`Receipt ${receipt.reference}`}>
      <div className="receipt-wrapper">
        {/* Receipt Header */}
        <div className="receipt-header">
          <div className="receipt-brand">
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
            <p className="muted" style={{ margin: '6px 0 0 0', fontSize: '0.85rem', lineHeight: '1.4' }}>
              Kaduna State, Nigeria &bull; asatechub.com
            </p>
          </div>

          <div className="receipt-meta">
            <div style={{ fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-navy)' }}>OFFICIAL RECEIPT</div>
            <div style={{ fontWeight: 700, color: 'var(--color-blue)', fontSize: '0.95rem' }}>{receipt.reference}</div>
            <div className="muted" style={{ fontSize: '0.85rem', marginTop: '2px' }}>{receipt.paid_at}</div>
          </div>
        </div>

        <hr style={{ border: 'none', borderTop: '1px solid var(--color-border)', margin: '20px 0' }} />

        {/* Order Details */}
        <div style={{ fontSize: '0.9rem', lineHeight: '1.6', marginBottom: '20px' }}>
          <div>Customer: <strong>{receipt.customer_name}</strong></div>
          <div>Order Reference: <strong>{receipt.reference}</strong></div>
          <div>Payment Method: <strong>Manual Bank Transfer (Verified)</strong></div>
          <div>
            Fulfilment:{' '}
            <strong>
              {receipt.fulfilment_type === 'delivery'
                ? `Delivery — ${receipt.delivery_address || 'Kaduna'}`
                : 'Collection — Store Pickup (Kaduna)'}
            </strong>
          </div>
        </div>

        {/* Items Table */}
        <table className="receipt-table" aria-label="Receipt items and charges">
          <thead>
            <tr>
              <th scope="col">Item</th>
              <th scope="col" style={{ width: '60px', textAlign: 'center' }}>Qty</th>
              <th scope="col" style={{ width: '130px', textAlign: 'right' }}>Amount (₦)</th>
            </tr>
          </thead>
          <tbody>
            {receipt.items.map((item, idx) => (
              <tr key={idx}>
                <td>
                  <strong>{item.name}</strong>
                  {item.spec_summary && (
                    <div className="muted" style={{ fontSize: '0.8rem' }}>{item.spec_summary}</div>
                  )}
                </td>
                <td style={{ textAlign: 'center' }}>{item.quantity}</td>
                <td style={{ textAlign: 'right' }}>{item.line_total_naira}</td>
              </tr>
            ))}
            {receipt.fulfilment_type === 'delivery' && (
              <tr>
                <td>Delivery fee</td>
                <td style={{ textAlign: 'center' }}>—</td>
                <td style={{ textAlign: 'right' }}>{receipt.delivery_fee_naira}</td>
              </tr>
            )}
            <tr>
              <td className="receipt-total-cell">TOTAL PAID</td>
              <td></td>
              <td className="receipt-total-cell" style={{ textAlign: 'right' }}>₦{receipt.total_amount_naira}</td>
            </tr>
          </tbody>
        </table>

        {/* Verification Status Box */}
        <div className="receipt-verified-box" role="status">
          <div style={{ fontWeight: 800, fontSize: '0.95rem' }}>✓ Payment Status: Paid — Verified by Staff</div>
          <div style={{ fontSize: '0.85rem', marginTop: '4px', lineHeight: '1.4' }}>
            This receipt is issued only after an authorized administrator has verified receipt of funds in ASATECHUB's bank account. A transfer receipt upload alone does not create this document.
          </div>
        </div>

        {/* Closing Notice */}
        <p className="muted" style={{ fontSize: '0.8rem', lineHeight: '1.5', margin: '20px 0' }}>
          Thank you for shopping with ASATECHUB — Technology • Reliability • Customer Satisfaction.<br />
          Warranty, delivery and after-sales terms are as agreed for this order. For enquiries, quote order reference <strong>{receipt.reference}</strong>.
        </p>

        {/* Actions (suppressed in print) */}
        <div className="receipt-actions noprint">
          <button
            type="button"
            onClick={() => window.print()}
            className="primary-btn"
            style={{ minHeight: '44px', padding: '10px 20px', cursor: 'pointer' }}
          >
            Print / Save as PDF
          </button>
          <Link
            href={`/orders/${receipt.reference}`}
            className="outline-btn"
            style={{
              minHeight: '44px',
              padding: '10px 18px',
              display: 'inline-flex',
              alignItems: 'center',
              textDecoration: 'none',
              borderRadius: 'var(--radius-sm)',
              border: '1px solid var(--color-border)',
              color: 'var(--color-ink)',
              fontWeight: 600,
            }}
          >
            Back to Order Tracking
          </Link>
        </div>
      </div>
    </StorefrontLayout>
  );
}
