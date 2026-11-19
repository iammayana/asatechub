import React from 'react';
import { Head, Link } from '@inertiajs/react';

interface FittedPart {
  part_name: string;
  part_number: string;
  quantity: number;
  unit_cost_kobo: number;
  selling_price_kobo: number;
  status: string;
}

interface ServiceItem {
  description: string;
  amount_kobo: number;
  type: string;
}

interface ServicesRendered {
  estimate_reference?: number;
  diagnostic_notes?: string | null;
  items?: ServiceItem[];
}

interface PaymentMethods {
  method: string;
  receiving_bank: string;
  receiving_account: string;
  bank_transaction_id: string;
  amount_verified_kobo: number;
  verified_at: string;
  verified_by: string;
}

interface ReceiptData {
  receipt_number: string;
  issued_at: string;
  customer_name: string;
  customer_phone: string;
  customer_email: string | null;
  amount_paid_kobo: number;
  total_service_amount_kobo: number;
  balance_remaining_kobo: number;
  fitted_parts_snapshot: FittedPart[];
  services_rendered_snapshot: ServicesRendered;
  payment_methods_summary: PaymentMethods;
  excess_credit_note: string | null;
  status: string;
}

interface JobData {
  reference: string;
  device_brand: string;
  device_model: string;
  serial_number: string | null;
  status: string;
}

interface Props {
  job: JobData;
  receipt: ReceiptData;
}

export default function Receipt({ job, receipt }: Props) {
  const formatNaira = (kobo: number) => {
    return '₦' + (kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };

  const handlePrint = () => {
    window.print();
  };

  return (
    <div style={{ background: '#F8FAFC', minHeight: '100vh', padding: '1.5rem 1rem' }}>
      <Head title={`Receipt ${receipt.receipt_number} | ASATECHUB`} />

      {/* Top Action Bar (Screen Only) */}
      <div className="sp-no-print" style={{ maxWidth: '800px', margin: '0 auto 1.5rem', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
        <Link href={`/services/${job.reference}`} style={{ textDecoration: 'none', color: 'var(--color-blue)', fontSize: '0.875rem', fontWeight: 600 }}>
          ← Back to Tracking ({job.reference})
        </Link>
        <button
          type="button"
          onClick={handlePrint}
          className="btn"
          style={{ padding: '0.5rem 1.25rem', background: 'var(--color-navy)', color: '#FFFFFF', border: 'none', borderRadius: '6px', fontWeight: 600, cursor: 'pointer', display: 'flex', alignItems: 'center', gap: '0.5rem' }}
        >
          🖨️ Print / Save PDF
        </button>
      </div>

      {/* Official Receipt Card */}
      <div className="sp-receipt-wrapper">
        {/* Header */}
        <div className="sp-receipt-header">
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
            <div style={{ fontSize: '0.8125rem', color: 'var(--color-muted)', marginTop: '0.25rem' }}>
              Kaduna State, Nigeria • asatechub.com
            </div>
          </div>
          <div className="sp-receipt-badge">
            <div style={{ fontSize: '0.75rem', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>
              Official Service Receipt
            </div>
            <div className="sp-receipt-number">{receipt.receipt_number}</div>
            <div style={{ fontSize: '0.8125rem', color: 'var(--color-muted)', marginTop: '0.25rem' }}>
              Issued: {new Date(receipt.issued_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}
            </div>
          </div>
        </div>

        {/* Customer & Job Metadata Grid */}
        <div className="sp-receipt-meta-grid">
          <div>
            <div style={{ fontSize: '0.75rem', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>
              Customer Details
            </div>
            <div style={{ fontWeight: 700, color: 'var(--color-ink)', marginTop: '0.25rem' }}>{receipt.customer_name}</div>
            <div style={{ fontSize: '0.8125rem', color: 'var(--color-muted)' }}>{receipt.customer_phone}</div>
            {receipt.customer_email && <div style={{ fontSize: '0.8125rem', color: 'var(--color-muted)' }}>{receipt.customer_email}</div>}
          </div>
          <div>
            <div style={{ fontSize: '0.75rem', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>
              Device Information
            </div>
            <div style={{ fontWeight: 700, color: 'var(--color-ink)', marginTop: '0.25rem' }}>
              {job.device_brand} {job.device_model}
            </div>
            <div style={{ fontSize: '0.8125rem', color: 'var(--color-muted)' }}>Job Ref: {job.reference}</div>
            {job.serial_number && <div style={{ fontSize: '0.8125rem', color: 'var(--color-muted)' }}>Serial: {job.serial_number}</div>}
          </div>
        </div>

        {/* Line Items Table: Services & Fitted Parts */}
        <table className="sp-table">
          <thead>
            <tr>
              <th>Item / Service Rendered</th>
              <th>Type</th>
              <th style={{ textAlign: 'center' }}>Qty</th>
              <th style={{ textAlign: 'right' }}>Amount</th>
            </tr>
          </thead>
          <tbody>
            {/* Labor / Services Rendered */}
            {receipt.services_rendered_snapshot?.items?.map((item, idx) => (
              <tr key={`labour-${idx}`}>
                <td>{item.description}</td>
                <td><span style={{ fontSize: '0.75rem', padding: '0.125rem 0.5rem', background: '#EFF6FF', color: '#1E40AF', borderRadius: '4px' }}>Labour</span></td>
                <td style={{ textAlign: 'center' }}>1</td>
                <td style={{ textAlign: 'right', fontWeight: 600 }}>{formatNaira(item.amount_kobo)}</td>
              </tr>
            ))}

            {/* Stage 3.3 Fitted Parts */}
            {receipt.fitted_parts_snapshot?.map((part, idx) => (
              <tr key={`part-${idx}`}>
                <td>
                  <div style={{ fontWeight: 600 }}>{part.part_name}</div>
                  <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>Part #: {part.part_number}</div>
                </td>
                <td><span style={{ fontSize: '0.75rem', padding: '0.125rem 0.5rem', background: '#F0FDF4', color: '#166534', borderRadius: '4px' }}>Hardware Part</span></td>
                <td style={{ textAlign: 'center' }}>{part.quantity}</td>
                <td style={{ textAlign: 'right', fontWeight: 600 }}>{formatNaira(part.selling_price_kobo * part.quantity)}</td>
              </tr>
            ))}

            {/* Total Row */}
            <tr className="sp-table-total-row">
              <td colSpan={3} style={{ textAlign: 'right' }}>Total Service Invoice:</td>
              <td style={{ textAlign: 'right' }}>{formatNaira(receipt.total_service_amount_kobo)}</td>
            </tr>
            <tr className="sp-table-total-row" style={{ color: 'var(--color-success)' }}>
              <td colSpan={3} style={{ textAlign: 'right' }}>Total Amount Paid:</td>
              <td style={{ textAlign: 'right' }}>{formatNaira(receipt.amount_paid_kobo)}</td>
            </tr>
            <tr className="sp-table-total-row">
              <td colSpan={3} style={{ textAlign: 'right' }}>Balance Remaining:</td>
              <td style={{ textAlign: 'right' }}>{formatNaira(receipt.balance_remaining_kobo)}</td>
            </tr>
          </tbody>
        </table>

        {/* Payment Verification Method Details */}
        <div style={{ background: 'var(--color-surface-alt)', padding: '1rem', borderRadius: '8px', fontSize: '0.8125rem', marginBottom: '1.5rem', border: '1px solid var(--color-border)' }}>
          <div style={{ fontWeight: 700, color: 'var(--color-ink)', marginBottom: '0.25rem' }}>Bank Payment Verification Audit Trail</div>
          <div style={{ color: 'var(--color-muted)' }}>
            Receiving Bank: <strong>{receipt.payment_methods_summary?.receiving_bank}</strong> • Account: <strong>{receipt.payment_methods_summary?.receiving_account}</strong>
          </div>
          <div style={{ color: 'var(--color-muted)', marginTop: '0.25rem' }}>
            Official Bank Transaction ID: <strong style={{ color: 'var(--color-navy)' }}>{receipt.payment_methods_summary?.bank_transaction_id}</strong>
          </div>
          <div style={{ color: 'var(--color-muted)', marginTop: '0.25rem' }}>
            Verified By Staff: <strong>{receipt.payment_methods_summary?.verified_by}</strong> on {receipt.payment_methods_summary?.verified_at ? new Date(receipt.payment_methods_summary.verified_at).toLocaleString('en-GB') : 'N/A'}
          </div>
        </div>

        {/* Excess Credit Footnote if applicable */}
        {receipt.excess_credit_note && (
          <div className="sp-receipt-footnote">
            <strong>Credit Balance Notice:</strong> {receipt.excess_credit_note}
          </div>
        )}

        {/* Official Stamp */}
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', marginTop: '2rem' }}>
          <div>
            <div className={`sp-receipt-stamp ${receipt.status === 'voided' ? 'voided' : ''}`}>
              {receipt.status === 'voided' ? 'VOIDED — PAYMENT REVERSED' : 'PAID IN FULL'}
            </div>
          </div>
          <div style={{ textAlign: 'right', fontSize: '0.75rem', color: 'var(--color-muted)' }}>
            <div>ASATECHUB Financial Audit Clearance</div>
            <div>Computer Products & ICT Solutions</div>
          </div>
        </div>
      </div>
    </div>
  );
}
