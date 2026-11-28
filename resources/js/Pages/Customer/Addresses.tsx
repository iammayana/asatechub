import React from 'react';
import { Head, Link } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface RecentAddress {
    order_reference: string;
    full_address: string;
    city: string;
    state: string;
    last_used_at: string;
}

interface Props {
    recent_addresses: RecentAddress[];
}

export default function Addresses({ recent_addresses }: Props) {
    return (
        <CustomerLayout activeDestination="addresses" title="Delivery Addresses">
            <Head title="Delivery Addresses | ASATECHUB" />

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
                            Delivery Addresses
                        </h1>
                        <p style={{ margin: 0, fontSize: '0.875rem', color: 'var(--color-muted)' }}>
                            Delivery addresses submitted with your previous orders.
                        </p>
                    </div>

                    <div>
                        <Link href="/shop" className="btn btn-primary" style={{ padding: '6px 14px', fontSize: '13px' }}>
                            New Order
                        </Link>
                    </div>
                </div>
            </div>

            {/* v1.0 Operational Model Notice */}
            <div className="portal-advisory-banner" style={{ background: '#F8FAFC', borderColor: 'var(--color-border)', color: 'var(--color-ink)' }}>
                <div style={{ display: 'flex', alignItems: 'flex-start', gap: '0.75rem' }}>
                    <svg style={{ width: '22px', height: '22px', color: 'var(--color-blue)', flexShrink: 0, marginTop: '2px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div>
                        <strong style={{ color: 'var(--color-navy)', display: 'block', marginBottom: '0.25rem' }}>
                            How delivery addresses work in ASATECHUB v1.0
                        </strong>
                        <p style={{ margin: 0, fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.5 }}>
                            Because orders are settled via manual bank transfer and fulfilled via verified local dispatch, your delivery address is captured securely per-order during checkout. To maintain financial and delivery integrity, each order's delivery destination is permanently locked to its unique <code>ASH-...</code> reference.
                        </p>
                    </div>
                </div>
            </div>

            {/* Recent Delivery Addresses List */}
            <div className="portal-card">
                <div className="portal-card-header">
                    <h2 className="portal-card-title">
                        <svg style={{ width: '20px', height: '20px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>Recent Delivery Destinations</span>
                    </h2>
                    <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                        Addresses are recorded when you place a delivery order.
                    </span>
                </div>

                {recent_addresses.length === 0 ? (
                    <div className="empty-state-box">
                        <svg style={{ width: '48px', height: '48px', margin: '0 auto 0.75rem', color: 'var(--color-muted)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <h3>No delivery addresses on record</h3>
                        <p style={{ margin: '0 0 1rem 0', fontSize: '13px' }}>
                            No delivery addresses have been recorded for your orders yet. When you place a delivery order, the destination will appear here for your reference.
                        </p>
                        <Link href="/shop" className="btn btn-primary" style={{ fontSize: '13px' }}>
                            Browse Catalog
                        </Link>
                    </div>
                ) : (
                    <div className="portal-cards-grid">
                        {recent_addresses.map((addr, idx) => (
                            <div key={idx} className="portal-info-box" style={{ margin: 0 }}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.5rem' }}>
                                    <span className="portal-badge badge-cyan">
                                        Used on Order
                                    </span>
                                    <span style={{ fontSize: '11px', color: 'var(--color-muted)' }}>
                                        {addr.last_used_at}
                                    </span>
                                </div>
                                <div style={{ fontSize: '14px', fontWeight: 700, color: 'var(--color-navy)', marginBottom: '0.35rem', lineHeight: 1.4 }}>
                                    {addr.full_address}
                                </div>
                                <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginBottom: '0.75rem' }}>
                                    {addr.city ? `${addr.city}, ` : ''}{addr.state}
                                </div>
                                <div style={{ paddingTop: '0.25rem', borderTop: '1px solid var(--color-border)', fontSize: '12px', color: 'var(--color-muted)', display: 'flex', alignItems: 'center', gap: '4px', flexWrap: 'wrap' }}>
                                    <span>Associated Order:</span>
                                    <Link href={`/orders/${addr.order_reference}`} className="customer-inline-link" style={{ color: 'var(--color-blue)', textDecoration: 'none', fontWeight: 600 }}>
                                        {addr.order_reference}
                                    </Link>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {/* Phase 5 Feature Roadmap Disclosure Card */}
            <div className="portal-card" style={{ backgroundColor: 'var(--color-surface-alt)' }}>
                <div style={{ display: 'flex', alignItems: 'flex-start', gap: '0.75rem' }}>
                    <svg style={{ width: '22px', height: '22px', color: 'var(--color-muted)', flexShrink: 0, marginTop: '2px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                    </svg>
                    <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', flexWrap: 'wrap', marginBottom: '0.25rem' }}>
                            <h3 style={{ margin: 0, fontSize: '0.9375rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                                Saved Address Book &amp; Default Locations
                            </h3>
                            <span className="portal-badge badge-neutral" style={{ fontSize: '11px' }}>
                                Phase 5 Roadmap
                            </span>
                        </div>
                        <p style={{ margin: 0, fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.5 }}>
                            Multi-address management (pre-saving default Home, Office, or School delivery destinations, setting primary default locations, and inline address editing) is planned for Phase 5. In v1.0, you can specify or update your destination anytime during checkout.
                        </p>
                    </div>
                </div>
            </div>
        </CustomerLayout>
    );
}
