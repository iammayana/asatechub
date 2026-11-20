import React from 'react';
import { Head, Link } from '@inertiajs/react';
import StorefrontLayout from '../../Layouts/StorefrontLayout';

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
        let bg = '#F1F5F9';
        let color = '#475569';
        let label = status.replace(/_/g, ' ');

        if (normalized === 'paid' || normalized === 'ready' || normalized === 'completed' || normalized === 'delivered') {
            bg = '#DCFCE7';
            color = '#166534';
        } else if (normalized.includes('pending') || normalized.includes('awaiting') || normalized.includes('in_repair')) {
            bg = '#FEF3C7';
            color = '#92400E';
        } else if (normalized === 'cancelled' || normalized === 'expired' || normalized === 'rejected') {
            bg = '#FEE2E2';
            color = '#991B1B';
        }

        return (
            <span
                style={{
                    display: 'inline-block',
                    padding: '2px 8px',
                    borderRadius: '999px',
                    fontSize: '11px',
                    fontWeight: 700,
                    textTransform: 'capitalize',
                    backgroundColor: bg,
                    color: color,
                }}
            >
                {label}
            </span>
        );
    };

    return (
        <StorefrontLayout>
            <Head title="My Account | ASATECHUB" />

            <div className="account-container">
                {/* Account Welcome Header */}
                <div className="account-header-box">
                    <div className="account-title-group">
                        <div style={{ display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
                            <h1>Welcome back, {customer.name}</h1>
                            {customer.is_verified ? (
                                <span className="verified-chip">✓ Verified Account</span>
                            ) : (
                                <span className="unverified-chip" title="Email address has not yet been verified. You can still place orders.">
                                    ⚠️ Email Unverified
                                </span>
                            )}
                        </div>
                        <p>Customer ID #{customer.id} • Registered {customer.member_since}</p>
                    </div>

                    <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
                        <Link href="/shop" className="btn btn-primary" style={{ minHeight: '38px', padding: '6px 14px', fontSize: '13px' }}>
                            Shop Catalog
                        </Link>
                        <Link href="/services/book" className="btn btn-secondary" style={{ minHeight: '38px', padding: '6px 14px', fontSize: '13px' }}>
                            Book a Repair
                        </Link>
                    </div>
                </div>

                {/* Email Verification Advisory if Unverified */}
                {!customer.is_verified && (
                    <div
                        style={{
                            background: '#FFFBEB',
                            border: '1px solid #FDE68A',
                            borderRadius: 'var(--radius-sm)',
                            padding: '0.875rem 1rem',
                            marginBottom: '1.5rem',
                            fontSize: '0.875rem',
                            color: '#92400E',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'space-between',
                            flexWrap: 'wrap',
                            gap: '8px',
                        }}
                    >
                        <div>
                            <strong>Account Notice:</strong> Your email address <code>{customer.email}</code> is currently unverified. You may browse and place orders immediately.
                        </div>
                        <span style={{ fontSize: '12px', color: '#B45309' }}>Verification flow available in upcoming release</span>
                    </div>
                )}

                {/* Quick Metric Statistics Grid */}
                <div className="account-metrics-grid">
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
                        <div className="account-section-card">
                            <div className="section-header-row">
                                <h2>Recent Orders</h2>
                                <Link href="/customer/orders" className="section-link">
                                    View All Orders ({stats.total_orders}) →
                                </Link>
                            </div>

                            {recent_orders.length === 0 ? (
                                <div className="empty-state-box">
                                    <div style={{ fontSize: '2rem' }}>📦</div>
                                    <h3>No orders placed yet</h3>
                                    <p style={{ margin: '0 0 1rem 0', fontSize: '13px' }}>Explore genuine laptops, projectors, and printers.</p>
                                    <Link href="/shop" className="btn btn-primary" style={{ fontSize: '13px', minHeight: '36px' }}>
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
                                                    className="btn btn-secondary"
                                                    style={{ padding: '4px 10px', fontSize: '12px', minHeight: '32px' }}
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
                        <div className="account-section-card">
                            <div className="section-header-row">
                                <h2>Recent Service &amp; Repair Requests</h2>
                                <Link href="/services/track" className="section-link">
                                    Track by Reference →
                                </Link>
                            </div>

                            {recent_jobs.length === 0 ? (
                                <div className="empty-state-box">
                                    <div style={{ fontSize: '2rem' }}>🔧</div>
                                    <h3>No repair requests found</h3>
                                    <p style={{ margin: '0 0 1rem 0', fontSize: '13px' }}>Need laptop diagnostic, screen replacement or maintenance?</p>
                                    <Link href="/services/book" className="btn btn-primary" style={{ fontSize: '13px', minHeight: '36px' }}>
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
                                                    className="btn btn-secondary"
                                                    style={{ padding: '4px 10px', fontSize: '12px', minHeight: '32px' }}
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

                    {/* Right Column: Customer Profile & Quick Settings */}
                    <div>
                        <div className="account-section-card">
                            <div className="section-header-row">
                                <h2>Customer Profile</h2>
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

                            <div style={{ marginTop: '1.5rem', paddingTop: '1rem', borderTop: '1px solid var(--color-border)' }}>
                                <Link
                                    href="/logout"
                                    className="btn btn-secondary"
                                    style={{
                                        width: '100%',
                                        display: 'inline-flex',
                                        alignItems: 'center',
                                        justifyContent: 'center',
                                        color: 'var(--color-danger)',
                                        borderColor: '#FECACA',
                                        boxSizing: 'border-box',
                                        fontSize: '13px',
                                        minHeight: '38px',
                                        textDecoration: 'none',
                                    }}
                                >
                                    Sign Out of Account
                                </Link>
                            </div>
                        </div>

                        {/* Customer Assistance Card */}
                        <div className="account-section-card" style={{ backgroundColor: 'var(--color-surface-alt)' }}>
                            <h3 style={{ margin: '0 0 0.5rem 0', fontSize: '0.9375rem', color: 'var(--color-navy)' }}>
                                🛡️ Customer Protection &amp; Guarantees
                            </h3>
                            <p style={{ margin: '0 0 0.75rem 0', fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.4 }}>
                                All bank transfer payments are independently verified before shipping. Orders are backed by official warranty and direct customer support in Kaduna.
                            </p>
                            <Link href="/services" style={{ fontSize: '12px', color: 'var(--color-blue)', fontWeight: 700, textDecoration: 'none' }}>
                                View Service Warranty Policies →
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </StorefrontLayout>
    );
}
