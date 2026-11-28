import React from 'react';
import { Head, Link } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface OrderItemSummary {
    reference: string;
    created_at: string;
    total_naira: string;
    payment_status: string;
    fulfilment_status: string;
    item_count: number;
}

interface ServiceJobSummary {
    reference: string;
    device: string;
    category: string;
    service_type: string;
    status: string;
    created_at: string;
}

interface Props {
    customer: {
        id: number;
        name: string;
        email: string;
        phone: string;
        is_verified: boolean;
        email_verified_at: string | null;
        member_since: string;
    };
    stats: {
        total_orders: number;
        active_orders: number;
        total_jobs: number;
        active_jobs: number;
    };
    recent_orders: OrderItemSummary[];
    recent_jobs: ServiceJobSummary[];
}

export default function Dashboard({ customer, stats, recent_orders, recent_jobs }: Props) {
    const formatStatusBadge = (status: string) => {
        const normalized = status.toLowerCase();
        let badgeClass = 'badge-neutral';
        const label = status.replace(/_/g, ' ');

        if (['paid', 'ready', 'completed', 'delivered'].includes(normalized)) {
            badgeClass = 'badge-success';
        } else if (normalized.includes('pending') || normalized.includes('awaiting') || normalized.includes('in_repair') || normalized.includes('diagnosing')) {
            badgeClass = 'badge-warning';
        } else if (['cancelled', 'expired', 'rejected'].includes(normalized)) {
            badgeClass = 'badge-danger';
        }

        return (
            <span className={`portal-badge ${badgeClass}`}>
                {label}
            </span>
        );
    };

    return (
        <CustomerLayout activeDestination="overview" title="Account Overview">
            <Head title="Account Overview | ASATECHUB" />

            {/* Account Header Box */}
            <div className="portal-card" style={{ marginBottom: '1.5rem' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '1rem' }}>
                    <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', flexWrap: 'wrap' }}>
                            <h1 style={{ margin: 0, fontSize: '1.5rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                                Welcome back, {customer.name}
                            </h1>
                            {customer.is_verified ? (
                                <span className="portal-badge badge-success">
                                    <svg style={{ width: '12px', height: '12px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="3" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <span>Verified Account</span>
                                </span>
                            ) : (
                                <span className="portal-badge badge-warning">
                                    <span>Email Unverified</span>
                                </span>
                            )}
                        </div>
                        <p style={{ margin: '0.35rem 0 0 0', fontSize: '0.875rem', color: 'var(--color-muted)' }}>
                            Customer ID #{customer.id} • Registered {customer.member_since}
                        </p>
                    </div>

                    <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap' }}>
                        <Link href="/shop" className="btn btn-primary" style={{ padding: '6px 14px', fontSize: '13px' }}>
                            Shop Catalog
                        </Link>
                        <Link href="/services/book" className="btn btn-secondary" style={{ padding: '6px 14px', fontSize: '13px' }}>
                            Book a Repair
                        </Link>
                    </div>
                </div>
            </div>

            {/* Email Verification Advisory if Unverified */}
            {!customer.is_verified && (
                <div className="portal-advisory-banner">
                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '8px' }}>
                        <div>
                            <strong>Account Notice:</strong> Your registered email address <code>{customer.email}</code> is currently unverified. You may browse and place orders immediately.
                        </div>
                        <span style={{ fontSize: '12px', color: '#B45309' }}>Verification flow available in upcoming release</span>
                    </div>
                </div>
            )}

            {/* Quick Metric Statistics Grid */}
            <div className="account-metrics-grid" style={{ marginBottom: '1.5rem' }}>
                <div className="account-metric-card">
                    <div className="metric-value">{stats.total_orders}</div>
                    <div className="metric-label">Total Orders</div>
                </div>
                <div className="account-metric-card">
                    <div className="metric-value" style={{ color: 'var(--color-blue)' }}>{stats.active_orders}</div>
                    <div className="metric-label">Active Orders</div>
                </div>
                <div className="account-metric-card">
                    <div className="metric-value">{stats.total_jobs}</div>
                    <div className="metric-label">Service Requests</div>
                </div>
                <div className="account-metric-card">
                    <div className="metric-value" style={{ color: 'var(--color-cyan)' }}>{stats.active_jobs}</div>
                    <div className="metric-label">Active Repairs</div>
                </div>
            </div>

            <div className="account-grid">
                {/* Main Left Column: Recent Orders & Service Jobs */}
                <div>
                    {/* Recent Orders Section */}
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-blue)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                                </svg>
                                <span>Recent Orders</span>
                            </h2>
                            <Link href="/customer/orders" className="section-link">
                                View All Orders ({stats.total_orders}) →
                            </Link>
                        </div>

                        {recent_orders.length === 0 ? (
                            <div className="empty-state-box">
                                <svg style={{ width: '40px', height: '40px', margin: '0 auto 0.75rem', color: 'var(--color-muted)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                                </svg>
                                <h3>No orders placed yet</h3>
                                <p style={{ margin: '0 0 1rem 0', fontSize: '13px' }}>Explore genuine laptops, projectors, and printers.</p>
                                <Link href="/shop" className="btn btn-primary" style={{ fontSize: '13px' }}>
                                    Start Shopping
                                </Link>
                            </div>
                        ) : (
                            <div>
                                {recent_orders.map((order) => (
                                    <div key={order.reference} className="account-order-row">
                                        <div>
                                            <Link href={`/orders/${order.reference}`} className="order-ref" style={{ textDecoration: 'none' }}>
                                                {order.reference}
                                            </Link>
                                            <div className="order-meta">
                                                {order.created_at} • {order.item_count} {order.item_count === 1 ? 'item' : 'items'}
                                            </div>
                                        </div>

                                        <div style={{ display: 'flex', alignItems: 'center', gap: '12px' }}>
                                            <div style={{ textAlign: 'right' }}>
                                                <div className="order-amount">₦{order.total_naira}</div>
                                                <div style={{ marginTop: '2px', display: 'flex', gap: '4px', justifyContent: 'flex-end' }}>
                                                    {formatStatusBadge(order.payment_status)}
                                                </div>
                                            </div>

                                            <Link
                                                href={`/orders/${order.reference}`}
                                                className="btn btn-secondary btn-sm"
                                                style={{ fontSize: '12px' }}
                                            >
                                                Track
                                            </Link>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Recent Service Jobs Section */}
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-cyan)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                                <span>Recent Service &amp; Repair Requests</span>
                            </h2>
                            <Link href="/customer/services" className="section-link">
                                View All Requests ({stats.total_jobs}) →
                            </Link>
                        </div>

                        {recent_jobs.length === 0 ? (
                            <div className="empty-state-box">
                                <svg style={{ width: '40px', height: '40px', margin: '0 auto 0.75rem', color: 'var(--color-muted)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <h3>No repair requests found</h3>
                                <p style={{ margin: '0 0 1rem 0', fontSize: '13px' }}>Need laptop diagnostic, screen replacement, or hardware maintenance?</p>
                                <Link href="/services/book" className="btn btn-primary" style={{ fontSize: '13px' }}>
                                    Book a Service
                                </Link>
                            </div>
                        ) : (
                            <div>
                                {recent_jobs.map((job) => (
                                    <div key={job.reference} className="account-order-row">
                                        <div>
                                            <Link href={`/services/${job.reference}`} className="order-ref" style={{ textDecoration: 'none' }}>
                                                {job.reference}
                                            </Link>
                                            <div className="order-meta">
                                                {job.device} • {job.category} ({job.created_at})
                                            </div>
                                        </div>

                                        <div style={{ display: 'flex', alignItems: 'center', gap: '12px' }}>
                                            {formatStatusBadge(job.status)}
                                            <Link
                                                href={`/services/${job.reference}`}
                                                className="btn btn-secondary btn-sm"
                                                style={{ fontSize: '12px' }}
                                            >
                                                View Status
                                            </Link>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>

                {/* Right Column: Customer Profile & Assistance Notice */}
                <div>
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '18px', height: '18px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                <span>Customer Profile</span>
                            </h2>
                        </div>

                        <div className="profile-field-row">
                            <span className="profile-field-label">Full Name</span>
                            <span className="profile-field-value">{customer.name}</span>
                        </div>
                        <div className="profile-field-row">
                            <span className="profile-field-label">Email Address</span>
                            <span className="profile-field-value">{customer.email}</span>
                        </div>
                        <div className="profile-field-row">
                            <span className="profile-field-label">Phone Number</span>
                            <span className="profile-field-value">{customer.phone || 'Not provided'}</span>
                        </div>
                        <div className="profile-field-row">
                            <span className="profile-field-label">Verification</span>
                            <span className="profile-field-value" style={{ color: customer.is_verified ? 'var(--color-success)' : 'var(--color-warning)' }}>
                                {customer.is_verified ? 'Verified' : 'Unverified'}
                            </span>
                        </div>

                        <div style={{ marginTop: '1.25rem', paddingTop: '1rem', borderTop: '1px solid var(--color-border)' }}>
                            <Link
                                href="/customer/profile"
                                className="btn btn-secondary"
                                style={{
                                    width: '100%',
                                    display: 'inline-flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    fontSize: '13px',
                                    textDecoration: 'none',
                                    boxSizing: 'border-box',
                                }}
                            >
                                Manage Profile &amp; Security →
                            </Link>
                        </div>
                    </div>

                    {/* Customer Protection & Guarantees Card */}
                    <div className="portal-card" style={{ backgroundColor: 'var(--color-surface-alt)' }}>
                        <h3 style={{ margin: '0 0 0.5rem 0', fontSize: '0.9375rem', color: 'var(--color-navy)', display: 'flex', alignItems: 'center', gap: '0.4rem' }}>
                            <svg style={{ width: '16px', height: '16px', color: 'var(--color-blue)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span>Customer Protection &amp; Guarantees</span>
                        </h3>
                        <p style={{ margin: '0 0 0.25rem 0', fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.45 }}>
                            All bank transfer payments are independently verified before orders enter processing. Track order fulfilment and repair status directly using your reference.
                        </p>
                        <Link href="/services/track" className="customer-inline-link" style={{ fontSize: '12px', color: 'var(--color-blue)', fontWeight: 700, textDecoration: 'none' }}>
                            Track Service Job by Reference →
                        </Link>
                    </div>
                </div>
            </div>
        </CustomerLayout>
    );
}
