import React from 'react';
import { Head, Link } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface OrderItemDetail {
    product_name: string;
    quantity: number;
    unit_price_naira: string;
}

interface CustomerOrder {
    reference: string;
    created_at: string;
    total_naira: string;
    payment_status: string;
    fulfilment_status: string;
    fulfilment_type: string;
    item_count: number;
    items: OrderItemDetail[];
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface Props {
    orders: {
        data: CustomerOrder[];
        links: PaginationLink[];
        total: number;
        current_page: number;
        last_page: number;
    };
}

export default function Orders({ orders }: Props) {
    const formatStatusBadge = (status: string) => {
        const normalized = status.toLowerCase();
        let badgeClass = 'badge-neutral';
        const label = status.replace(/_/g, ' ');

        if (['paid', 'ready', 'completed', 'delivered'].includes(normalized)) {
            badgeClass = 'badge-success';
        } else if (normalized.includes('pending') || normalized.includes('awaiting') || normalized.includes('in_repair') || normalized.includes('picking') || normalized.includes('packed')) {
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
        <CustomerLayout activeDestination="orders" title="My Orders">
            <Head title="My Orders | ASATECHUB" />

            {/* Orders Header Box */}
            <div className="portal-card" style={{ marginBottom: '1.5rem' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '1rem' }}>
                    <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem' }}>
                            <Link href="/customer/dashboard" className="customer-back-link" style={{ fontSize: '13px', color: 'var(--color-blue)', textDecoration: 'none', fontWeight: 600 }}>
                                ← Back to Overview
                            </Link>
                        </div>
                        <h1 style={{ margin: '0.25rem 0 0.15rem 0', fontSize: '1.5rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                            Order History &amp; Tracking
                        </h1>
                        <p style={{ margin: 0, fontSize: '0.875rem', color: 'var(--color-muted)' }}>
                            Showing your purchases and verified payment status ({orders.total} total orders)
                        </p>
                    </div>

                    <div>
                        <Link href="/shop" className="btn btn-primary" style={{ padding: '6px 14px', fontSize: '13px' }}>
                            Shop Catalog
                        </Link>
                    </div>
                </div>
            </div>

            {/* Orders List Container */}
            <div className="portal-card">
                {orders.data.length === 0 ? (
                    <div className="empty-state-box">
                        <svg style={{ width: '48px', height: '48px', margin: '0 auto 0.75rem', color: 'var(--color-muted)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                        </svg>
                        <h3>No orders found</h3>
                        <p style={{ margin: '0 0 1rem 0', fontSize: '13px' }}>
                            You have not placed any orders yet under this account. Browse our verified products catalog, or track a guest order using its ASH reference.
                        </p>
                        <div style={{ display: 'flex', flexWrap: 'wrap', gap: '10px', justifyContent: 'center' }}>
                            <Link href="/shop" className="btn btn-primary" style={{ fontSize: '13px', minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center' }}>
                                Start Shopping
                            </Link>
                            <Link href="/orders/track" className="btn btn-outline" style={{ fontSize: '13px', minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center' }}>
                                Track by ASH Reference
                            </Link>
                        </div>
                    </div>
                ) : (
                    <div>
                        {orders.data.map((order) => (
                            <div key={order.reference} className="portal-info-box" style={{ marginBottom: '1rem' }}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', flexWrap: 'wrap', gap: '0.75rem', paddingBottom: '0.75rem', borderBottom: '1px solid var(--color-border)', marginBottom: '0.75rem' }}>
                                    <div>
                                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', flexWrap: 'wrap' }}>
                                            <Link href={`/orders/${order.reference}`} className="order-ref" style={{ textDecoration: 'none' }}>
                                                {order.reference}
                                            </Link>
                                            <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                                                • {order.created_at}
                                            </span>
                                            <span className="portal-badge badge-neutral" style={{ textTransform: 'capitalize' }}>
                                                {order.fulfilment_type}
                                            </span>
                                        </div>
                                        <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginTop: '2px' }}>
                                            {order.item_count} {order.item_count === 1 ? 'item' : 'items'}
                                        </div>
                                    </div>

                                    <div style={{ textAlign: 'right' }}>
                                        <div className="order-amount" style={{ fontSize: '1.0625rem' }}>
                                            ₦{order.total_naira}
                                        </div>
                                        <div style={{ display: 'flex', gap: '0.35rem', justifyContent: 'flex-end', marginTop: '0.25rem', flexWrap: 'wrap' }}>
                                            {formatStatusBadge(order.payment_status)}
                                            {formatStatusBadge(order.fulfilment_status)}
                                        </div>
                                    </div>
                                </div>

                                {/* Order Item Breakdown */}
                                <div style={{ marginBottom: '0.75rem' }}>
                                    <div style={{ fontSize: '12px', fontWeight: 700, color: 'var(--color-muted)', marginBottom: '0.35rem', textTransform: 'uppercase', letterSpacing: '0.03em' }}>
                                        Items in Order
                                    </div>
                                    <div style={{ display: 'flex', flexDirection: 'column', gap: '4px' }}>
                                        {order.items.map((item, idx) => (
                                            <div key={idx} style={{ display: 'flex', justifyContent: 'space-between', fontSize: '13px', color: 'var(--color-ink)' }}>
                                                <span>
                                                    {item.quantity} × {item.product_name}
                                                </span>
                                                <span style={{ color: 'var(--color-muted)' }}>
                                                    ₦{item.unit_price_naira} each
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div style={{ display: 'flex', justifyContent: 'flex-end', paddingTop: '0.5rem', borderTop: '1px dashed var(--color-border)' }}>
                                    <Link
                                        href={`/orders/${order.reference}`}
                                        className="btn btn-secondary btn-sm"
                                        style={{ fontSize: '12px' }}
                                    >
                                        View Tracking &amp; Payment Details →
                                    </Link>
                                </div>
                            </div>
                        ))}

                        {/* Pagination Links */}
                        {orders.last_page > 1 && (
                            <div style={{ display: 'flex', justifyContent: 'center', gap: '6px', marginTop: '1.5rem', flexWrap: 'wrap' }}>
                                {orders.links.map((link, idx) => {
                                    if (!link.url) {
                                        return (
                                            <span
                                                key={idx}
                                                style={{
                                                    display: 'inline-flex',
                                                    alignItems: 'center',
                                                    minHeight: '44px',
                                                    padding: '6px 12px',
                                                    borderRadius: 'var(--radius-sm)',
                                                    border: '1px solid var(--color-border)',
                                                    color: 'var(--color-muted)',
                                                    fontSize: '13px',
                                                    boxSizing: 'border-box',
                                                }}
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                            />
                                        );
                                    }

                                    return (
                                        <Link
                                            key={idx}
                                            href={link.url}
                                            className="btn btn-secondary btn-sm"
                                            style={{
                                                fontSize: '13px',
                                                minWidth: '44px',
                                                backgroundColor: link.active ? 'var(--color-navy)' : 'var(--color-surface)',
                                                color: link.active ? '#FFFFFF' : 'var(--color-ink)',
                                                borderColor: link.active ? 'var(--color-navy)' : 'var(--color-border)',
                                            }}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    );
                                })}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </CustomerLayout>
    );
}
