import React from 'react';
import { Head } from '@inertiajs/react';

interface WarrantyProps {
    job: {
        reference: string;
        customer_name: string;
        device_brand: string;
        device_model: string;
        serial_number: string | null;
        reported_fault: string;
    };
    warranty: {
        id: number;
        reference: string;
        duration_days: number;
        starts_at_wat: string;
        expires_at_wat: string;
        is_active: boolean;
        days_remaining: number;
        status: string;
        coverage_snapshot: {
            device_brand?: string;
            device_model?: string;
            serial_number?: string;
            reported_fault?: string;
            repaired_components?: Array<{
                part_name: string;
                part_sku: string;
                quantity: number;
            }>;
        } | null;
        certificate_data: {
            customer_name?: string;
            collector_name?: string;
            collector_type?: string;
            terms?: string;
        } | null;
    };
    handover: {
        collector_name: string;
        collector_type: string;
        released_at_wat: string;
    };
}

export default function Warranty({ job, warranty, handover }: WarrantyProps) {
    const handlePrint = () => {
        window.print();
    };

    return (
        <div style={{ background: 'var(--color-surface-alt)', minHeight: '100vh', padding: '32px 16px', boxSizing: 'border-box' }}>
            <Head title={`Warranty Certificate: ${warranty.reference} - ASATECHUB`} />

            <div className="warranty-cert-card">
                {/* Visual Seal */}
                <div className="warranty-seal">
                    <span>ASATECHUB</span>
                    <span>30-DAY</span>
                    <span>WARRANTY</span>
                </div>

                {/* Header */}
                <div style={{ borderBottom: '2px solid var(--color-navy)', paddingBottom: '20px', marginBottom: '24px' }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', flexWrap: 'wrap', gap: '16px' }}>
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
                            <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginTop: '4px' }}>
                                Kaduna State, Nigeria &bull; asatechub.com
                            </div>
                        </div>
                        <div style={{ textAlign: 'right' }}>
                            <div style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-blue)', textTransform: 'uppercase' }}>
                                Repair Warranty Certificate
                            </div>
                            <div className="warranty-cert-ref" style={{ fontFamily: 'monospace', fontSize: '18px', fontWeight: 700, color: 'var(--color-navy)', marginTop: '2px' }}>
                                {warranty.reference}
                            </div>
                            <span className={`badge-pill ${warranty.is_active ? 'badge-success' : 'badge-danger'}`} style={{ marginTop: '6px' }}>
                                {warranty.is_active ? `ACTIVE (${warranty.days_remaining} DAYS LEFT)` : warranty.status.toUpperCase()}
                            </span>
                        </div>
                    </div>
                </div>

                {/* Device & Job Details */}
                <div style={{ marginBottom: '24px' }}>
                    <h2 style={{ fontSize: '15px', fontWeight: 700, color: 'var(--color-navy)', margin: '0 0 12px 0', textTransform: 'uppercase', letterSpacing: '0.5px', borderBottom: '1px solid var(--color-border)', paddingBottom: '4px' }}>
                        Hardware & Service Details
                    </h2>
                    <table className="info-table">
                        <tbody>
                            <tr><th>Service Reference:</th><td><strong>{job.reference}</strong></td></tr>
                            <tr><th>Customer Name:</th><td>{job.customer_name}</td></tr>
                            <tr><th>Device:</th><td>{job.device_brand} {job.device_model}</td></tr>
                            <tr><th>Serial Number:</th><td>{job.serial_number || 'N/A'}</td></tr>
                            <tr><th>Reported Fault:</th><td>{job.reported_fault}</td></tr>
                        </tbody>
                    </table>
                </div>

                {/* Warranty Coverage Period */}
                <div style={{ marginBottom: '24px' }}>
                    <h2 style={{ fontSize: '15px', fontWeight: 700, color: 'var(--color-navy)', margin: '0 0 12px 0', textTransform: 'uppercase', letterSpacing: '0.5px', borderBottom: '1px solid var(--color-border)', paddingBottom: '4px' }}>
                        Warranty Coverage Duration (30 Calendar Days)
                    </h2>
                    <table className="info-table">
                        <tbody>
                            <tr><th>Commencement Timestamp:</th><td>{warranty.starts_at_wat}</td></tr>
                            <tr><th>Expiration Timestamp:</th><td><strong>{warranty.expires_at_wat}</strong></td></tr>
                            <tr><th>Custody Released To:</th><td>{handover.collector_name} ({handover.collector_type})</td></tr>
                        </tbody>
                    </table>
                </div>

                {/* Covered Components */}
                {warranty.coverage_snapshot?.repaired_components && warranty.coverage_snapshot.repaired_components.length > 0 && (
                    <div style={{ marginBottom: '24px' }}>
                        <h2 style={{ fontSize: '15px', fontWeight: 700, color: 'var(--color-navy)', margin: '0 0 12px 0', textTransform: 'uppercase', letterSpacing: '0.5px', borderBottom: '1px solid var(--color-border)', paddingBottom: '4px' }}>
                            Installed Components Covered
                        </h2>
                        <ul style={{ margin: 0, paddingLeft: '20px', fontSize: '13px', color: 'var(--color-ink)' }}>
                            {warranty.coverage_snapshot.repaired_components.map((part, index) => (
                                <li key={index} style={{ marginBottom: '4px' }}>
                                    <strong>{part.part_name}</strong> (SKU: {part.part_sku}) &times; {part.quantity}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                {/* Terms and Exclusions */}
                <div className="declaration-box" style={{ fontSize: '12px', background: '#F8FAFC', borderLeftColor: 'var(--color-cyan)', marginTop: '24px' }}>
                    <strong>Official Warranty Coverage Terms:</strong><br />
                    This certificate guarantees workmanship and installed replacement components against recurring defects under normal operating conditions for exactly 30 calendar days from device handover.
                    <br /><br />
                    <strong>Explicit Exclusions:</strong><br />
                    This warranty strictly excludes physical drops, cracked displays, liquid ingress, customer tampering, broken warranty security seals, lightning or electrical surge damage, and unauthorized third-party disassembly or software modification.
                </div>

                {/* Action Controls */}
                <div style={{ display: 'flex', gap: '12px', justifyContent: 'center', marginTop: '32px', flexWrap: 'wrap' }} className="no-print">
                    <button type="button" onClick={handlePrint} className="btn-handover-primary">
                        Print Certificate
                    </button>
                    <a
                        href={`/services/${job.reference}/warranty/pdf`}
                        className="btn-handover-primary"
                        style={{ background: 'var(--color-navy)', textDecoration: 'none' }}
                    >
                        Download Official PDF
                    </a>
                    <a
                        href={`/services/${job.reference}`}
                        className="type-btn"
                        style={{ textDecoration: 'none', display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}
                    >
                        Back to Tracking
                    </a>
                </div>
            </div>
        </div>
    );
}
