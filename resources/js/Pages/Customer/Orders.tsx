import React from 'react';
import { Head, Link } from '@inertiajs/react';
import StorefrontLayout from '../../Layouts/StorefrontLayout';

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
            <Head title="My Orders | ASATECHUB" />

            <div className="account-container">
                {/* Orders Header */}
                <div className="account-header-box">
                    <div className="account-title-group">
                        <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                            <Link href="/customer/dashboard" style={{ fontSize: '13px', color: 'var(--color-blue)', textDecoration: 'none', fontWeight: 600 }}>
                                ← Back to Dashboard
                            </Link>
                        </div>
                        <h1 style={{ marginTop: '0.25rem' }}>Order History &amp; Tracking</h1>
                        <p>Showing your purchases and status updates ({orders.total} total orders)</p>
                    </div>

                    <div>
                        <Link href="/shop" className="btn btn-primary" style={{ minHeight: '38px', padding: '6px 14px', fontSize: '13px' }}>
                            Shop Catalog
                        </Link>
                    </div>
                </div>

                {/* Orders List Container */}
                <div className="account-section-card">
                    {orders.data.length === 0 ? (
                        <div className="empty-state-box">
                            <div style={{ fontSize: '2.5rem' }}>📦</div>
                            <h3>No orders on file</h3>
                            <p style={{ margin: '0.25rem 0 1.25rem 0', fontSize: '13px' }}>You have not placed any orders under this customer account yet.</p>
                            <Link href="/shop" className="btn btn-primary">
                                Browse Storefront Catalog
                            </Link>
                        </div>
                    ) : (
                        <div>
                            {orders.data.map((order) => (
                                <div
                                    key={order.reference}
                                    style={{
                                        border: '1px solid var(--color-border)',
                                        borderRadius: 'var(--radius-md)',
                                        padding: '1.25rem',
                                        marginBottom: '1rem',
                                        backgroundColor: 'var(--color-surface)',
                                        boxShadow: '0 2px 6px rgba(15, 23, 42, 0.03)',
                                    }}
                                >
                                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '8px', borderBottom: '1px solid var(--color-border)', paddingBottom: '0.75rem', marginBottom: '0.75rem' }}>
                                        <div>
                                            <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
                                                <Link href={`/orders/${order.reference}`} style={{ fontSize: '1rem', fontWeight: 800, color: 'var(--color-blue)', textDecoration: 'none' }}>
                                                    {order.reference}
                                                </Link>
                                                <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                                                    ({order.fulfilment_type.toUpperCase()})
                                                </span>
                                            </div>
                                            <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginTop: '2px' }}>
                                                Placed on {order.created_at}
                                            </div>
                                        </div>

                                        <div style={{ textAlign: 'right' }}>
                                            <div style={{ fontSize: '1.125rem', fontWeight: 900, color: 'var(--color-ink)' }}>
                                                ₦{order.total_naira}
                                            </div>
                                            <div style={{ display: 'flex', gap: '6px', justifyContent: 'flex-end', marginTop: '4px' }}>
                                                {formatStatusBadge(order.payment_status)}
                                                {formatStatusBadge(order.fulfilment_status)}
                                            </div>
                                        </div>
                                    </div>

                                    {/* Order Line Items */}
                                    <div style={{ marginBottom: '1rem' }}>
                                        {order.items.map((item, idx) => (
                                            <div key={idx} style={{ display: 'flex', justifyContent: 'space-between', fontSize: '13px', padding: '3px 0' }}>
                                                <span style={{ color: 'var(--color-ink)', fontWeight: 600 }}>
                                                    {item.quantity}× {item.product_name}
                                                </span>
                                                <span style={{ color: 'var(--color-muted)' }}>
                                                    ₦{item.unit_price_naira} each
                                                </span>
                                            </div>
                                        ))}
                                    </div>

                                    {/* Actions */}
                                    <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '8px' }}>
                                        <Link
                                            href={`/orders/${order.reference}`}
                                            className="btn btn-secondary"
                                            style={{ padding: '6px 14px', fontSize: '13px', minHeight: '34px' }}
                                        >
                                            View Order Details &amp; Tracking →
                                        </Link>
                                    </div>
                                </div>
                            ))}

                            {/* Pagination Controls */}
                            {orders.links.length > 3 && (
                                <div style={{ display: 'flex', justifyContent: 'center', gap: '4px', marginTop: '1.5rem', flexWrap: 'wrap' }}>
                                    {orders.links.map((link, i) => (
                                        link.url ? (
                                            <Link
                                                key={i}
                                                href={link.url}
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                                className="btn"
                                                style={{
                                                    padding: '6px 12px',
                                                    fontSize: '12px',
                                                    minHeight: '32px',
                                                    backgroundColor: link.active ? 'var(--color-navy)' : 'var(--color-surface)',
                                                    color: link.active ? '#fff' : 'var(--color-ink)',
                                                    borderColor: link.active ? 'var(--color-navy)' : 'var(--color-border)',
                                                    textDecoration: 'none',
                                                }}
                                            />
                                        ) : (
                                            <span
                                                key={i}
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                                style={{
                                                    padding: '6px 12px',
                                                    fontSize: '12px',
                                                    color: 'var(--color-muted)',
                                                    display: 'inline-flex',
                                                    alignItems: 'center',
                                                }}
                                            />
                                        )
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </StorefrontLayout>
    );
}
