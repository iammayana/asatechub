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

  const getItemTypeBadge = (type?: string) => {
    const normalized = (type || '').toLowerCase().trim();
    switch (normalized) {
      case 'part':
        return {
          label: 'Replacement Part',
          bg: '#F0FDF4',
          color: '#166534',
          border: '1px solid #BBF7D0',
        };
      case 'labour':
      case 'labor':
        return {
          label: 'Labour / Service',
          bg: '#EFF6FF',
          color: '#1E40AF',
          border: '1px solid #BFDBFE',
        };
      case 'diagnostic':
      case 'diagnosis':
        return {
          label: 'Diagnostic Assessment',
          bg: '#FEF3C7',
          color: '#92400E',
          border: '1px solid #FDE68A',
        };
      default:
        return {
          label: type ? type.charAt(0).toUpperCase() + type.slice(1) : 'Service Item',
          bg: '#F1F5F9',
          color: '#334155',
          border: '1px solid #E2E8F0',
        };
    }
  };

  const handlePrint = () => {
    window.print();
  };

  const billableItems = receipt.services_rendered_snapshot?.items || [];
  const fittedParts = receipt.fitted_parts_snapshot || [];

  return (
    <div className="sp-receipt-page" style={{ background: '#F8FAFC', minHeight: '100vh', padding: '1.5rem 1rem' }}>
      <Head title={`Receipt ${receipt.receipt_number} | ASATECHUB`} />

      <style>{`
        @media print {
          @page {
            size: A4 portrait;
            margin: 8mm 10mm;
          }
          body, html {
            background: #FFFFFF !important;
            color: #0F172A !important;
          }
          .sp-no-print {
            display: none !important;
          }
          .sp-receipt-page {
            background: #FFFFFF !important;
            padding: 0 !important;
            min-height: auto !important;
          }
          .sp-receipt-wrapper {
            box-shadow: none !important;
            border: none !important;
            padding: 0 !important;
            margin: 0 !important;
            max-width: 100% !important;
          }
          .sp-receipt-header {
            margin-bottom: 0.625rem !important;
            padding-bottom: 0.625rem !important;
            border-bottom: 1.5px solid var(--color-navy) !important;
          }
          .sp-receipt-meta-grid {
            margin-bottom: 0.625rem !important;
            padding: 0.5rem 0.75rem !important;
            gap: 0.75rem !important;
          }
          .sp-table {
            margin-bottom: 0.625rem !important;
          }
          .sp-table tr {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
          }
          .sp-table th {
            padding: 0.35rem 0.5rem !important;
            font-size: 0.7rem !important;
            background: #F1F5F9 !important;
          }
          .sp-table td {
            padding: 0.4rem 0.5rem !important;
            font-size: 0.8125rem !important;
          }
          .sp-table-total-row td {
            padding: 0.35rem 0.5rem !important;
            font-size: 0.875rem !important;
          }
          .sp-fitted-parts-section {
            margin-top: 0.625rem !important;
            margin-bottom: 0.625rem !important;
            padding: 0.4rem 0.625rem !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
          }
          .sp-fitted-parts-section table th,
          .sp-fitted-parts-section table td {
            padding-top: 2px !important;
            padding-bottom: 2px !important;
          }
          .sp-audit-trail-box {
            margin-bottom: 0.625rem !important;
            padding: 0.4rem 0.625rem !important;
            font-size: 0.75rem !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
          }
          .sp-receipt-footnote {
            margin-top: 0 !important;
            margin-bottom: 0.625rem !important;
            padding: 0.4rem 0.625rem !important;
            font-size: 0.75rem !important;
          }
          .sp-receipt-stamp-block {
            margin-top: 0.625rem !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
          }
          .sp-receipt-stamp {
            margin-top: 0 !important;
            padding: 0.2rem 0.625rem !important;
            font-size: 0.9375rem !important;
          }
        }
      `}</style>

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

        {/* Billable Items Table (Authoritative Approved Estimate Items) */}
        <table className="sp-table" aria-label="Billable service items and charges">
          <thead>
            <tr>
              <th>Item / Service Rendered</th>
              <th>Type</th>
              <th style={{ textAlign: 'center' }}>Qty</th>
              <th style={{ textAlign: 'right' }}>Amount</th>
            </tr>
          </thead>
          <tbody>
            {billableItems.length > 0 ? (
              billableItems.map((item, idx) => {
                const badge = getItemTypeBadge(item.type);
                return (
                  <tr key={`item-${idx}`}>
                    <td>
                      <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{item.description}</div>
                    </td>
                    <td>
                      <span
                        style={{
                          fontSize: '0.75rem',
                          padding: '0.125rem 0.5rem',
                          background: badge.bg,
                          color: badge.color,
                          border: badge.border,
                          borderRadius: '4px',
                          fontWeight: 600,
                          display: 'inline-block',
                          whiteSpace: 'nowrap',
                        }}
                      >
                        {badge.label}
                      </span>
                    </td>
                    <td style={{ textAlign: 'center' }}>1</td>
                    <td style={{ textAlign: 'right', fontWeight: 600 }}>{formatNaira(item.amount_kobo)}</td>
                  </tr>
                );
              })
            ) : (
              <tr>
                <td colSpan={4} style={{ textAlign: 'center', color: 'var(--color-muted)', padding: '1rem' }}>
                  Standard Technical Maintenance Service
                </td>
              </tr>
            )}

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

        {/* Informational Section: Workshop Hardware Traceability Record */}
        {fittedParts.length > 0 && (
          <div
            className="sp-fitted-parts-section"
            style={{
              marginTop: '1.25rem',
              marginBottom: '1.25rem',
              padding: '0.875rem 1rem',
              background: 'var(--color-surface-alt)',
              border: '1px solid var(--color-border)',
              borderRadius: '8px',
            }}
          >
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', marginBottom: '0.5rem', flexWrap: 'wrap', gap: '4px' }}>
              <div style={{ fontWeight: 700, fontSize: '0.8125rem', color: 'var(--color-ink)', textTransform: 'uppercase', letterSpacing: '0.5px' }}>
                Hardware Components Fitted — Workshop Record
              </div>
              <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)', fontStyle: 'italic' }}>
                Workshop installation record — not an additional receipt charge
              </div>
            </div>
            <table style={{ width: '100%', fontSize: '0.8125rem', borderCollapse: 'collapse' }}>
              <thead>
                <tr style={{ borderBottom: '1px solid var(--color-border)', color: 'var(--color-muted)', textAlign: 'left' }}>
                  <th style={{ padding: '4px 8px 4px 0', fontWeight: 600 }}>Component / Part</th>
                  <th style={{ padding: '4px 8px', fontWeight: 600 }}>Part # / Spec</th>
                  <th style={{ padding: '4px 8px', textAlign: 'center', fontWeight: 600 }}>Qty</th>
                  <th style={{ padding: '4px 0 4px 8px', textAlign: 'right', fontWeight: 600 }}>Status</th>
                </tr>
              </thead>
              <tbody>
                {fittedParts.map((part, idx) => (
                  <tr key={`fitted-${idx}`} style={{ borderBottom: idx < fittedParts.length - 1 ? '1px dashed var(--color-border)' : 'none' }}>
                    <td style={{ padding: '6px 8px 6px 0', fontWeight: 600, color: 'var(--color-ink)' }}>{part.part_name}</td>
                    <td style={{ padding: '6px 8px', color: 'var(--color-muted)', fontFamily: 'monospace' }}>{part.part_number || 'N/A'}</td>
                    <td style={{ padding: '6px 8px', textAlign: 'center' }}>{part.quantity}</td>
                    <td style={{ padding: '6px 0 6px 8px', textAlign: 'right' }}>
                      <span
                        style={{
                          fontSize: '0.7rem',
                          padding: '2px 6px',
                          background: '#F0FDF4',
                          color: '#166534',
                          border: '1px solid #BBF7D0',
                          borderRadius: '4px',
                          fontWeight: 600,
                          textTransform: 'uppercase',
                        }}
                      >
                        {part.status || 'FITTED'}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {/* Payment Verification Method Details */}
        <div className="sp-audit-trail-box" style={{ background: 'var(--color-surface-alt)', padding: '0.875rem 1rem', borderRadius: '8px', fontSize: '0.8125rem', marginBottom: '1.25rem', border: '1px solid var(--color-border)' }}>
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
          <div className="sp-receipt-footnote" style={{ marginBottom: '1.25rem' }}>
            <strong>Credit Balance Notice:</strong> {receipt.excess_credit_note}
          </div>
        )}

        {/* Official Stamp & Financial Audit Clearance */}
        <div className="sp-receipt-stamp-block" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', marginTop: '1.25rem', pageBreakInside: 'avoid', breakInside: 'avoid' }}>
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
