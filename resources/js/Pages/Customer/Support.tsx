import React from 'react';
import { Head, Link } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface ContactInfo {
    phone: string | null;
    whatsapp: string | null;
    email: string | null;
    address: string | null;
}

interface Props {
    contact_info: ContactInfo;
    recent_order_references: string[];
    recent_job_references: string[];
}

export default function Support({
    contact_info,
    recent_order_references,
    recent_job_references,
}: Props) {
    const hasPhone = Boolean(contact_info.phone);
    const hasWhatsApp = Boolean(contact_info.whatsapp);
    const hasEmail = Boolean(contact_info.email);
    const hasAddress = Boolean(contact_info.address);

    return (
        <CustomerLayout activeDestination="support" title="Customer Support">
            <Head title="Customer Support | ASATECHUB" />

            {/* Header Box */}
            <div className="portal-card" style={{ marginBottom: '1.5rem' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '1rem' }}>
                    <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem' }}>
                            <Link href="/customer/dashboard" className="customer-back-link" style={{ fontSize: '13px', color: 'var(--color-blue)', textDecoration: 'none', fontWeight: 600 }}>
                                ← Back to Overview
                            </Link>
                        </div>
                        <h1 style={{ margin: '0.25rem 0 0.15rem 0', fontSize: '1.5rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                            Customer Support &amp; Help Desk
                        </h1>
                        <p style={{ margin: 0, fontSize: '0.875rem', color: 'var(--color-muted)' }}>
                            Assistance for orders, equipment servicing, and technical inquiries
                        </p>
                    </div>

                    <div>
                        <Link href="/services/track" className="btn btn-secondary" style={{ padding: '6px 14px', fontSize: '13px' }}>
                            Track Service Job
                        </Link>
                    </div>
                </div>
            </div>

            {/* Reference Readiness Advice Card */}
            <div className="portal-advisory-banner" style={{ background: '#EFF6FF', borderColor: '#BFDBFE', color: '#1E3A8A' }}>
                <div style={{ display: 'flex', alignItems: 'flex-start', gap: '0.75rem' }}>
                    <svg style={{ width: '22px', height: '22px', color: 'var(--color-blue)', flexShrink: 0, marginTop: '2px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div>
                        <strong style={{ display: 'block', marginBottom: '0.25rem', color: 'var(--color-navy)' }}>
                            For fast assistance, keep your reference number ready
                        </strong>
                        <p style={{ margin: 0, fontSize: '13px', lineHeight: 1.5, color: '#1E40AF' }}>
                            When reaching out to ASATECHUB, please have your permanent <strong><code>ASH-...</code> order reference</strong> or <strong><code>SRV-...</code> service job reference</strong> available. This allows staff to immediately locate your verified payment, inventory, or workshop inspection record.
                        </p>

                        {(recent_order_references.length > 0 || recent_job_references.length > 0) && (
                            <div style={{ marginTop: '0.75rem', paddingTop: '0.5rem', borderTop: '1px solid #DBEAFE', display: 'flex', flexWrap: 'wrap', gap: '0.5rem', alignItems: 'center' }}>
                                <span style={{ fontSize: '12px', fontWeight: 700, color: '#1E3A8A' }}>
                                    Your Recent References:
                                </span>
                                {recent_order_references.map((ref) => (
                                    <Link key={ref} href={`/orders/${ref}`} className="portal-badge badge-neutral customer-chip-link" style={{ textDecoration: 'none' }}>
                                        Order {ref}
                                    </Link>
                                ))}
                                {recent_job_references.map((ref) => (
                                    <Link key={ref} href={`/services/${ref}`} className="portal-badge badge-cyan customer-chip-link" style={{ textDecoration: 'none' }}>
                                        Service {ref}
                                    </Link>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* Official Contact Channels */}
            <div className="portal-card">
                <div className="portal-card-header">
                    <h2 className="portal-card-title">
                        <svg style={{ width: '20px', height: '20px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                        </svg>
                        <span>Official Contact Channels</span>
                    </h2>
                    <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                        Kaduna State Operations
                    </span>
                </div>

                <div className="portal-cards-grid">
                    {/* Voice Contact */}
                    <div className="portal-info-box" style={{ margin: 0 }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', marginBottom: '0.35rem' }}>
                            <svg style={{ width: '18px', height: '18px', color: 'var(--color-blue)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                            </svg>
                            <span style={{ fontSize: '12px', fontWeight: 700, color: 'var(--color-muted)', textTransform: 'uppercase', letterSpacing: '0.03em' }}>
                                Telephone Inquiries
                            </span>
                        </div>
                        {hasPhone ? (
                            <div style={{ fontSize: '15px', fontWeight: 800, color: 'var(--color-navy)' }}>
                                <a href={`tel:${contact_info.phone}`} className="customer-inline-link" style={{ color: 'var(--color-blue)', textDecoration: 'none' }}>
                                    {contact_info.phone}
                                </a>
                            </div>
                        ) : (
                            <div>
                                <div style={{ fontSize: '13px', color: 'var(--color-muted)', fontStyle: 'italic' }}>
                                    Contact details are currently being finalized.
                                </div>
                                <div style={{ fontSize: '11px', color: 'var(--color-muted)', marginTop: '2px' }}>
                                    Available contact channels will appear here once confirmed by ASATECHUB.
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Email Contact */}
                    <div className="portal-info-box" style={{ margin: 0 }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', marginBottom: '0.35rem' }}>
                            <svg style={{ width: '18px', height: '18px', color: 'var(--color-blue)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                            <span style={{ fontSize: '12px', fontWeight: 700, color: 'var(--color-muted)', textTransform: 'uppercase', letterSpacing: '0.03em' }}>
                                Email Support
                            </span>
                        </div>
                        {hasEmail ? (
                            <div style={{ fontSize: '15px', fontWeight: 800, color: 'var(--color-navy)' }}>
                                <a href={`mailto:${contact_info.email}`} className="customer-inline-link" style={{ color: 'var(--color-blue)', textDecoration: 'none' }}>
                                    {contact_info.email}
                                </a>
                            </div>
                        ) : (
                            <div>
                                <div style={{ fontSize: '13px', color: 'var(--color-muted)', fontStyle: 'italic' }}>
                                    Contact details are currently being finalized.
                                </div>
                                <div style={{ fontSize: '11px', color: 'var(--color-muted)', marginTop: '2px' }}>
                                    Official support email will appear here once confirmed by ASATECHUB.
                                </div>
                            </div>
                        )}
                    </div>

                    {/* WhatsApp Business */}
                    <div className="portal-info-box" style={{ margin: 0 }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', marginBottom: '0.35rem' }}>
                            <svg style={{ width: '18px', height: '18px', color: 'var(--color-success)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                            </svg>
                            <span style={{ fontSize: '12px', fontWeight: 700, color: 'var(--color-muted)', textTransform: 'uppercase', letterSpacing: '0.03em' }}>
                                WhatsApp Desk
                            </span>
                        </div>
                        {hasWhatsApp ? (
                            <div>
                                <a
                                    href={`https://wa.me/${contact_info.whatsapp?.replace(/[^0-9]/g, '')}`}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="btn btn-secondary"
                                    style={{ padding: '6px 12px', fontSize: '12px', display: 'inline-flex', alignItems: 'center', gap: '6px' }}
                                >
                                    <span>Chat on WhatsApp</span>
                                </a>
                            </div>
                        ) : (
                            <div>
                                <button
                                    type="button"
                                    disabled
                                    className="btn btn-secondary"
                                    style={{
                                        padding: '6px 12px',
                                        fontSize: '12px',
                                        opacity: 0.6,
                                        cursor: 'not-allowed',
                                        display: 'inline-flex',
                                        alignItems: 'center',
                                        gap: '6px',
                                    }}
                                >
                                    <span>Chat on WhatsApp</span>
                                </button>
                                <div style={{ fontSize: '11px', color: 'var(--color-muted)', marginTop: '4px' }}>
                                    WhatsApp desk will activate once the business line is confirmed.
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Physical Location */}
                    <div className="portal-info-box" style={{ margin: 0 }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', marginBottom: '0.35rem' }}>
                            <svg style={{ width: '18px', height: '18px', color: 'var(--color-blue)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span style={{ fontSize: '12px', fontWeight: 700, color: 'var(--color-muted)', textTransform: 'uppercase', letterSpacing: '0.03em' }}>
                                Service Center Location
                            </span>
                        </div>
                        {hasAddress ? (
                            <div style={{ fontSize: '14px', fontWeight: 700, color: 'var(--color-navy)', lineHeight: 1.4 }}>
                                {contact_info.address}
                            </div>
                        ) : (
                            <div>
                                <div style={{ fontSize: '13px', color: 'var(--color-muted)', fontStyle: 'italic' }}>
                                    Kaduna State, Nigeria
                                </div>
                                <div style={{ fontSize: '11px', color: 'var(--color-muted)', marginTop: '2px' }}>
                                    Physical service centre address is currently being finalized.
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* In-App Support Ticketing Roadmap Disclosure */}
            <div className="portal-card" style={{ backgroundColor: 'var(--color-surface-alt)' }}>
                <div style={{ display: 'flex', alignItems: 'flex-start', gap: '0.75rem' }}>
                    <svg style={{ width: '22px', height: '22px', color: 'var(--color-muted)', flexShrink: 0, marginTop: '2px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                    </svg>
                    <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', flexWrap: 'wrap', marginBottom: '0.25rem' }}>
                            <h3 style={{ margin: 0, fontSize: '0.9375rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                                Interactive In-App Support Threads
                            </h3>
                            <span className="portal-badge badge-neutral" style={{ fontSize: '11px' }}>
                                Phase 5 Roadmap
                            </span>
                        </div>
                        <p style={{ margin: 0, fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.5 }}>
                            In-app support ticketing, live customer-staff conversation threads, and case resolution tracking are planned for Phase 5. Contact details are currently being finalized. Available contact channels will appear here once confirmed by ASATECHUB. For assistance, keep your <code>ASH-...</code> order or <code>SRV-...</code> service reference available.
                        </p>
                    </div>
                </div>
            </div>
        </CustomerLayout>
    );
}
