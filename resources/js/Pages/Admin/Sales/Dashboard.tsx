import React, { useState, useMemo } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';

interface DashboardMetrics {
    orders_awaiting_verification: number;
    open_alerts: number;
    pending_restocks: number;
    draft_counts: number;
    submitted_counts: number;
}

interface ActiveDraftSession {
    id: number;
    count_reference: string;
    status: string;
    total_items: number;
    counted_items: number;
    discrepancies_count: number;
    created_by: string;
    created_at: string | null;
    url: string;
}

interface CatalogProduct {
    id: number;
    name: string;
    slug: string;
    sku: string;
    category_name: string;
    base_price_kobo: number;
    base_price_formatted: string;
    on_hand: number;
    reserved: number;
    available: number;
    low_stock_threshold: number;
    status_badge: 'in_stock' | 'low_stock' | 'out_of_stock';
    is_published: boolean;
    edit_url: string;
}

interface ActivityItem {
    id: number | null;
    created_at: string | null;
    actor_name: string;
    action: string;
    auditable_type: string | null;
    auditable_id: string | number | null;
}

interface DashboardRoutes {
    products: string;
    inventory_alerts: string;
    restock_queue: string;
    counts_index: string;
    counts_create: string;
    reports: string;
    audit: string;
    orders_track: string;
}

interface SalesDashboardProps {
    metrics: DashboardMetrics;
    active_draft_session: ActiveDraftSession | null;
    catalog_products: CatalogProduct[];
    recent_activity: ActivityItem[];
    filters: {
        search: string;
    };
    routes: DashboardRoutes;
}

export default function SalesDashboard({
    metrics,
    active_draft_session,
    catalog_products,
    recent_activity,
    filters,
    routes,
}: SalesDashboardProps) {
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [isRefreshing, setIsRefreshing] = useState(false);
    const [isStartingCount, setIsStartingCount] = useState(false);

    // Live filtering of catalog products on the client
    const filteredProducts = useMemo(() => {
        if (!searchTerm.trim()) {
            return catalog_products;
        }
        const term = searchTerm.toLowerCase();
        return catalog_products.filter(
            (p) =>
                p.name.toLowerCase().includes(term) ||
                p.sku.toLowerCase().includes(term) ||
                p.category_name.toLowerCase().includes(term)
        );
    }, [catalog_products, searchTerm]);

    const handleRefresh = () => {
        setIsRefreshing(true);
        router.reload({
            only: ['metrics', 'active_draft_session', 'catalog_products', 'recent_activity'],
            onFinish: () => setIsRefreshing(false),
        });
    };

    const handleStartCountSession = (e: React.FormEvent) => {
        e.preventDefault();
        if (isStartingCount) return;

        setIsStartingCount(true);
        router.post(
            routes.counts_create,
            {},
            {
                onFinish: () => setIsStartingCount(false),
            }
        );
    };

    return (
        <AdminLayout title="Sales Dashboard">
            <Head title="Sales Dashboard" />

            <AdminPageHeader
                title="Sales Operations Workbench"
                subtitle="Real-time order verification status, catalog availability, and physical inventory workflows"
                actions={
                    <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem' }}>
                        <button
                            type="button"
                            className="btn btn-secondary"
                            onClick={handleRefresh}
                            disabled={isRefreshing}
                            aria-label="Refresh operational metrics"
                            style={{
                                display: 'inline-flex',
                                alignItems: 'center',
                                gap: '0.35rem',
                                fontSize: 'var(--font-size-xs)',
                                minHeight: 'var(--touch-target-min)',
                            }}
                        >
                            <svg
                                width="14"
                                height="14"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="2"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                style={{
                                    transform: isRefreshing ? 'rotate(180deg)' : 'none',
                                    transition: 'transform 0.4s ease',
                                }}
                            >
                                <polyline points="23 4 23 10 17 10"></polyline>
                                <polyline points="1 20 1 14 7 14"></polyline>
                                <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                            </svg>
                            {isRefreshing ? 'Refreshing...' : 'Refresh Feed'}
                        </button>

                        <span
                            className="admin-dashboard-status-tag"
                            style={{
                                fontSize: 'var(--font-size-xs)',
                                color: 'var(--color-muted)',
                                display: 'inline-flex',
                                alignItems: 'center',
                                gap: '0.35rem',
                            }}
                        >
                            <span
                                style={{
                                    width: '8px',
                                    height: '8px',
                                    borderRadius: '50%',
                                    backgroundColor: 'var(--color-cyan)',
                                }}
                            />
                            Sales Active
                        </span>
                    </div>
                }
            />

            {/* Quick Actions Bar */}
            <nav aria-label="Sales Quick Navigation" className="sales-quick-actions-bar">
                <span style={{ fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-muted)', marginRight: 'var(--space-2)' }}>
                    Quick Access:
                </span>
                <Link href={routes.products} className="sales-quick-action-pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                        <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                    </svg>
                    Manage Products
                </Link>
                <Link href={routes.inventory_alerts} className="sales-quick-action-pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                        <polygon points="12 2 2 22 22 22 12 2"></polygon>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    Low-Stock Alerts
                </Link>
                <Link href={routes.restock_queue} className="sales-quick-action-pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                        <rect x="1" y="3" width="15" height="13"></rect>
                        <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                        <circle cx="5.5" cy="18.5" r="2.5"></circle>
                        <circle cx="18.5" cy="18.5" r="2.5"></circle>
                    </svg>
                    Restock Queue
                </Link>
                <Link href={routes.counts_index} className="sales-quick-action-pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                        <polyline points="9 11 12 14 22 4"></polyline>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    Stock Counts
                </Link>
                <Link href={routes.reports} className="sales-quick-action-pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                        <line x1="18" y1="20" x2="18" y2="10"></line>
                        <line x1="12" y1="20" x2="12" y2="4"></line>
                        <line x1="6" y1="20" x2="6" y2="14"></line>
                    </svg>
                    Operational Reports
                </Link>
                <Link href={routes.audit} className="sales-quick-action-pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                    Audit Trail
                </Link>
                <Link href={routes.orders_track} className="sales-quick-action-pill" style={{ marginLeft: 'auto' }}>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    Track Order Reference
                </Link>
            </nav>

            {/* Top 4 Real KPI Cards */}
            <section aria-label="Sales Operational Metrics" className="admin-metrics-grid">
                {/* 1. Orders Awaiting Verification */}
                <MetricCard
                    title="Orders Awaiting Verification"
                    value={metrics.orders_awaiting_verification}
                    accent={metrics.orders_awaiting_verification > 0 ? 'warning' : 'blue'}
                    badge={
                        metrics.orders_awaiting_verification > 0 ? (
                            <StatusBadge status="warning" label="Review Needed" variant="warning" />
                        ) : (
                            <StatusBadge status="draft" label="Clear" variant="muted" />
                        )
                    }
                    description={
                        metrics.orders_awaiting_verification > 0
                            ? `${metrics.orders_awaiting_verification} transfer evidence submissions pending`
                            : 'No customer orders pending transfer check'
                    }
                    icon={
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                            <line x1="1" y1="10" x2="23" y2="10"></line>
                        </svg>
                    }
                />

                {/* 2. Low-Stock Alerts */}
                <MetricCard
                    title="Low-Stock Alerts"
                    value={metrics.open_alerts}
                    accent={metrics.open_alerts > 0 ? 'warning' : 'cyan'}
                    badge={
                        metrics.open_alerts > 0 ? (
                            <StatusBadge status="warning" label="Attention" variant="warning" />
                        ) : (
                            <StatusBadge status="approved" label="Healthy" variant="success" />
                        )
                    }
                    description={
                        metrics.open_alerts > 0
                            ? `${metrics.open_alerts} products at or below threshold`
                            : 'All product stock levels healthy'
                    }
                    icon={
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                            <line x1="12" y1="9" x2="12" y2="13"></line>
                            <line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                    }
                />

                {/* 3. Restock Deliveries Queue */}
                <MetricCard
                    title="Restock Deliveries Queue"
                    value={metrics.pending_restocks}
                    accent={metrics.pending_restocks > 0 ? 'warning' : 'blue'}
                    badge={
                        metrics.pending_restocks > 0 ? (
                            <StatusBadge status="pending" label="Pending Review" variant="warning" />
                        ) : (
                            <StatusBadge status="draft" label="Up to Date" variant="muted" />
                        )
                    }
                    description={
                        metrics.pending_restocks > 0
                            ? `${metrics.pending_restocks} deliveries logged awaiting Owner review`
                            : 'All received stock reviewed'
                    }
                    icon={
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <rect x="1" y="3" width="15" height="13"></rect>
                            <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                            <circle cx="5.5" cy="18.5" r="2.5"></circle>
                            <circle cx="18.5" cy="18.5" r="2.5"></circle>
                        </svg>
                    }
                />

                {/* 4. Active Stock-Count Sessions */}
                <MetricCard
                    title="Physical Stock Counts"
                    value={metrics.draft_counts + metrics.submitted_counts}
                    accent={metrics.draft_counts > 0 ? 'warning' : 'blue'}
                    badge={
                        metrics.draft_counts > 0 ? (
                            <StatusBadge status="in_progress" label="In Progress" variant="warning" />
                        ) : metrics.submitted_counts > 0 ? (
                            <StatusBadge status="submitted" label="Awaiting Approval" variant="info" />
                        ) : (
                            <StatusBadge status="approved" label="Balanced" variant="success" />
                        )
                    }
                    description={`${metrics.draft_counts} draft · ${metrics.submitted_counts} submitted for review`}
                    icon={
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                    }
                />
            </section>

            {/* Dual Interactive Workbenches */}
            <div className="sales-workbench-grid">
                {/* COLUMN 1: Physical Stock Count Operations Workbench */}
                <section aria-labelledby="stock-count-workbench-title" className="card">
                    <div className="card-header">
                        <div>
                            <h2 id="stock-count-workbench-title" className="card-title">Physical Stocktake Workbench</h2>
                            <p className="card-subtitle">
                                Enter physical inventory counts. Submissions record variances for Owner sign-off.
                            </p>
                        </div>
                        <span className="badge badge-info">Stage 4.3 Lifecycle</span>
                    </div>

                    <div className="card-body">
                        {active_draft_session ? (
                            <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-3)' }}>
                                <div
                                    style={{
                                        padding: 'var(--space-4)',
                                        background: 'var(--color-surface-alt)',
                                        border: '1px solid var(--color-border)',
                                        borderRadius: 'var(--radius-md)',
                                    }}
                                >
                                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 'var(--space-2)' }}>
                                        <span style={{ fontWeight: 700, color: 'var(--color-navy)', fontSize: 'var(--font-size-sm)' }}>
                                            Active Session: {active_draft_session.count_reference}
                                        </span>
                                        <StatusBadge status="draft" label="In Progress" variant="warning" />
                                    </div>

                                    <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', margin: '0 0 var(--space-3) 0' }}>
                                        Initialized by <strong>{active_draft_session.created_by}</strong>. Enter counts on the physical worksheet.
                                    </p>

                                    <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 'var(--space-2)', marginBottom: 'var(--space-3)' }}>
                                        <div style={{ background: 'var(--color-surface)', padding: 'var(--space-2) var(--space-3)', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}>
                                            <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', display: 'block' }}>Progress</span>
                                            <strong style={{ fontSize: 'var(--font-size-sm)', color: 'var(--color-ink)' }}>
                                                {active_draft_session.counted_items} / {active_draft_session.total_items} items
                                            </strong>
                                        </div>
                                        <div style={{ background: 'var(--color-surface)', padding: 'var(--space-2) var(--space-3)', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}>
                                            <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', display: 'block' }}>Discrepancies</span>
                                            <strong style={{ fontSize: 'var(--font-size-sm)', color: active_draft_session.discrepancies_count > 0 ? 'var(--color-warning)' : 'var(--color-success)' }}>
                                                {active_draft_session.discrepancies_count} variance(s)
                                            </strong>
                                        </div>
                                    </div>

                                    <Link
                                        href={active_draft_session.url}
                                        className="btn btn-primary"
                                        style={{ width: '100%', justifyContent: 'center', minHeight: 'var(--touch-target-min)' }}
                                    >
                                        Continue Stock Count Worksheet →
                                    </Link>
                                </div>
                            </div>
                        ) : (
                            <div style={{ textAlign: 'center', padding: 'var(--space-6) var(--space-4)', background: 'var(--color-surface-alt)', borderRadius: 'var(--radius-md)', border: '1px dashed var(--color-border)' }}>
                                <div style={{ width: '48px', height: '48px', margin: '0 auto var(--space-3) auto', color: 'var(--color-muted)' }}>
                                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round">
                                        <polyline points="9 11 12 14 22 4"></polyline>
                                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                                    </svg>
                                </div>
                                <h3 style={{ fontSize: 'var(--font-size-base)', fontWeight: 600, color: 'var(--color-ink)', margin: '0 0 var(--space-1) 0' }}>
                                    No Active Stock-Taking Session
                                </h3>
                                <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', maxWidth: '340px', margin: '0 auto var(--space-4) auto' }}>
                                    Physical stock counts snapshot all catalog items. Submitting a count records variances for Owner review and changes zero stock until approved.
                                </p>
                                <form onSubmit={handleStartCountSession}>
                                    <button
                                        type="submit"
                                        className="btn btn-primary"
                                        disabled={isStartingCount}
                                        style={{ minHeight: 'var(--touch-target-min)' }}
                                    >
                                        {isStartingCount ? 'Initializing Session...' : 'Start New Stock-Count Session'}
                                    </button>
                                </form>
                            </div>
                        )}

                        <div className="sales-redacted-box">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="8" x2="12" y2="12"></line>
                                <line x1="12" y1="16" x2="12.01" y2="16"></line>
                            </svg>
                            <span>
                                <strong>Audit Rule:</strong> Stock counts cannot adjust inventory directly. Submitting records discrepancies for Owner approval.
                            </span>
                        </div>
                    </div>
                </section>

                {/* COLUMN 2: Live Catalog Availability & Selling Price Lookup */}
                <section aria-labelledby="catalog-lookup-title" className="card">
                    <div className="card-header">
                        <div>
                            <h2 id="catalog-lookup-title" className="card-title">Live Catalog Availability & Selling Prices</h2>
                            <p className="card-subtitle">
                                Instant customer selling price (₦) and available stock check (`on_hand - reserved`).
                            </p>
                        </div>
                        <span className="badge badge-success">Selling Prices</span>
                    </div>

                    <div className="card-body">
                        {/* Search Input */}
                        <div className="sales-catalog-search-wrap">
                            <label htmlFor="sales-product-search" className="form-label" style={{ display: 'none' }}>
                                Search Product or SKU
                            </label>
                            <div style={{ position: 'relative' }}>
                                <input
                                    id="sales-product-search"
                                    type="text"
                                    className="form-input"
                                    placeholder="Filter by product name, SKU, or category..."
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    style={{
                                        width: '100%',
                                        paddingLeft: '2.25rem',
                                        minHeight: 'var(--touch-target-min)',
                                    }}
                                />
                                <svg
                                    width="16"
                                    height="16"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    style={{
                                        position: 'absolute',
                                        left: '0.75rem',
                                        top: '50%',
                                        transform: 'translateY(-50%)',
                                        color: 'var(--color-muted)',
                                        pointerEvents: 'none',
                                    }}
                                >
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                </svg>
                            </div>
                        </div>

                        {/* Product Table / Cards */}
                        <div className="sales-catalog-table-wrap" style={{ maxHeight: '280px', overflowY: 'auto' }}>
                            {filteredProducts.length === 0 ? (
                                <p style={{ textAlign: 'center', color: 'var(--color-muted)', padding: 'var(--space-6) 0' }}>
                                    No products matching &ldquo;{searchTerm}&rdquo;
                                </p>
                            ) : (
                                <table className="table" style={{ width: '100%', fontSize: 'var(--font-size-xs)' }}>
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th>Selling Price</th>
                                            <th>Availability</th>
                                            <th style={{ textAlign: 'right' }}>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {filteredProducts.map((prod) => (
                                            <tr key={prod.id}>
                                                <td>
                                                    <strong style={{ color: 'var(--color-ink)', display: 'block' }}>{prod.name}</strong>
                                                    <span style={{ color: 'var(--color-muted)', fontSize: '11px' }}>
                                                        {prod.sku} · {prod.category_name}
                                                    </span>
                                                </td>
                                                <td>
                                                    <span style={{ fontWeight: 700, color: 'var(--color-navy)' }}>
                                                        {prod.base_price_formatted}
                                                    </span>
                                                </td>
                                                <td>
                                                    <div style={{ display: 'flex', alignItems: 'center', gap: '0.35rem' }}>
                                                        <StatusBadge
                                                            status={prod.status_badge}
                                                            label={
                                                                prod.status_badge === 'in_stock'
                                                                    ? `In Stock (${prod.available})`
                                                                    : prod.status_badge === 'low_stock'
                                                                    ? `Low Stock (${prod.available})`
                                                                    : 'Out of Stock'
                                                            }
                                                            variant={
                                                                prod.status_badge === 'in_stock'
                                                                    ? 'success'
                                                                    : prod.status_badge === 'low_stock'
                                                                    ? 'warning'
                                                                    : 'danger'
                                                            }
                                                        />
                                                    </div>
                                                </td>
                                                <td style={{ textAlign: 'right' }}>
                                                    <Link
                                                        href={prod.edit_url}
                                                        className="btn btn-outline"
                                                        style={{
                                                            fontSize: '11px',
                                                            padding: '2px 8px',
                                                            minHeight: '32px',
                                                        }}
                                                    >
                                                        Details
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>

                        {/* Confidentiality Boundary Redaction Notice */}
                        <div className="sales-redacted-box">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                            <span>
                                <strong>Confidentiality Boundary:</strong> Cost price (`cost_price_kobo`), margins, and supplier valuations are strictly Owner-only and redacted from Sales view.
                            </span>
                        </div>
                    </div>
                </section>
            </div>

            {/* Scoped Operational Activity Stream */}
            <section aria-labelledby="activity-stream-title" className="card">
                <div className="card-header">
                    <div>
                        <h2 id="activity-stream-title" className="card-title">Recent Operational Activity</h2>
                        <p className="card-subtitle">
                            Scoped operational audit events across products, physical inventory, and order status
                        </p>
                    </div>
                    <Link
                        href={routes.audit}
                        className="btn btn-outline"
                        style={{ fontSize: 'var(--font-size-xs)', minHeight: 'var(--touch-target-min)' }}
                    >
                        View Full Audit Trail →
                    </Link>
                </div>

                <div className="card-body">
                    {recent_activity.length === 0 ? (
                        <p style={{ textAlign: 'center', color: 'var(--color-muted)', margin: '2rem 0' }}>
                            No recent operational activity recorded.
                        </p>
                    ) : (
                        <div className="activity-list">
                            {recent_activity.map((item, idx) => (
                                <article key={item.id ?? idx} className="activity-item">
                                    <div className="activity-icon-box" aria-hidden="true">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                            <polyline points="20 6 9 17 4 12"></polyline>
                                        </svg>
                                    </div>
                                    <div className="activity-body">
                                        <div className="activity-text">
                                            <strong>{item.actor_name}</strong> performed{' '}
                                            <code style={{ fontSize: 'var(--font-size-xs)', backgroundColor: 'var(--color-surface)', padding: '2px 4px', borderRadius: '4px' }}>
                                                {item.action}
                                            </code>
                                            {item.auditable_type && item.auditable_id && (
                                                <span style={{ color: 'var(--color-muted)' }}>
                                                    {' '}on {item.auditable_type} #{item.auditable_id}
                                                </span>
                                            )}
                                        </div>
                                        <div className="activity-meta">
                                            <time dateTime={item.created_at ?? undefined}>
                                                {item.created_at ? new Date(item.created_at).toLocaleString() : 'Recent'}
                                            </time>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </div>
            </section>
        </AdminLayout>
    );
}
