import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import DataTable, { Column } from '@/Components/DataTable';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';
import InventoryNavigation from '@/Components/Inventory/InventoryNavigation';

interface StockAlertItem {
    id: number;
    kind: string;
    threshold: number;
    metric_at_breach: number;
    status: 'new' | 'acknowledged' | 'resolved';
    created_at: string | null;
    acknowledged_at?: string | null;
    acknowledged_by?: string | null;
    resolved_at?: string | null;
    product_id?: number | null;
    product_name: string;
    product_sku: string;
    category_name: string;
    current_on_hand: number;
    current_reserved: number;
    current_available: number;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedAlerts {
    data: StockAlertItem[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

interface StockAlertsProps {
    alerts: PaginatedAlerts;
    summary: {
        total_open: number;
        new: number;
        acknowledged: number;
        resolved: number;
    };
    filters: {
        status?: string;
        search?: string;
    };
    canAcknowledge: boolean;
}

export default function StockAlerts({
    alerts,
    summary,
    filters,
    canAcknowledge,
}: StockAlertsProps) {
    const [search, setSearch] = useState(filters.search || '');
    const [acknowledgingId, setAcknowledgingId] = useState<number | null>(null);

    const handleFilterStatus = (status: string) => {
        router.get(
            '/admin/inventory/alerts',
            {
                status,
                search: search.trim() || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            '/admin/inventory/alerts',
            {
                search: search.trim() || undefined,
                status: filters.status || 'open',
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const handleAcknowledge = (alertId: number) => {
        setAcknowledgingId(alertId);
        router.post(
            `/admin/inventory/alerts/${alertId}/acknowledge`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setAcknowledgingId(null),
            }
        );
    };

    const columns: Column<StockAlertItem>[] = [
        {
            key: 'product',
            header: 'Product / SKU',
            render: (item) => (
                <div>
                    <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{item.product_name}</div>
                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                        SKU: <span style={{ fontFamily: 'monospace' }}>{item.product_sku}</span> • {item.category_name}
                    </div>
                </div>
            ),
        },
        {
            key: 'balances',
            header: 'Available / Threshold',
            align: 'right',
            render: (item) => (
                <div style={{ fontFamily: 'monospace', fontSize: 'var(--font-size-sm)' }}>
                    <span
                        style={{
                            fontWeight: 700,
                            color: item.current_available <= 0 ? 'var(--color-danger)' : 'var(--color-warning)',
                        }}
                    >
                        {item.current_available} units
                    </span>
                    <div style={{ fontSize: '11px', color: 'var(--color-muted)' }}>
                        Min Threshold: {item.threshold}
                    </div>
                </div>
            ),
        },
        {
            key: 'breach_metric',
            header: 'Breach Level',
            align: 'right',
            render: (item) => (
                <div style={{ fontFamily: 'monospace', fontSize: 'var(--font-size-xs)' }}>
                    <div>At Breach: <strong>{item.metric_at_breach}</strong></div>
                    <div style={{ fontSize: '10px', color: 'var(--color-muted)' }}>
                        {item.created_at ? new Date(item.created_at).toLocaleDateString() : '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (item) => {
                if (item.status === 'new') {
                    return <StatusBadge status="danger" label="New Alert" variant="danger" />;
                }
                if (item.status === 'acknowledged') {
                    return <StatusBadge status="warning" label="Acknowledged" variant="warning" />;
                }
                return <StatusBadge status="success" label="Auto-Resolved" variant="success" />;
            },
        },
        {
            key: 'audit',
            header: 'Staff / Resolution',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-xs)' }}>
                    {item.acknowledged_by ? (
                        <div>Ack: <strong>{item.acknowledged_by}</strong> ({item.acknowledged_at ? new Date(item.acknowledged_at).toLocaleDateString() : ''})</div>
                    ) : (
                        <div style={{ color: 'var(--color-danger)' }}>Unacknowledged</div>
                    )}
                    {item.resolved_at && (
                        <div style={{ color: 'var(--color-success)', marginTop: '2px' }}>
                            Resolved: {new Date(item.resolved_at).toLocaleDateString()}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'Action',
            align: 'right',
            render: (item) => {
                if (item.status === 'new' && canAcknowledge) {
                    const isAcking = acknowledgingId === item.id;
                    return (
                        <button
                            type="button"
                            onClick={() => handleAcknowledge(item.id)}
                            disabled={isAcking}
                            className="btn btn-outline"
                            style={{ minHeight: '32px', padding: '0 10px', fontSize: 'var(--font-size-xs)' }}
                        >
                            {isAcking ? 'Saving...' : 'Acknowledge'}
                        </button>
                    );
                }

                if (item.status === 'acknowledged') {
                    return (
                        <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                            Awaiting Restock
                        </span>
                    );
                }

                return (
                    <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-success)' }}>
                        ✓ Replenished
                    </span>
                );
            },
        },
    ];

    return (
        <AdminLayout title="Low-Stock Alerts">
            <Head title="Low-Stock Alerts" />

            <AdminPageHeader
                title="Low-Stock Alerts"
                subtitle="Automated inventory replenishment monitoring: single open alert lifecycle, staff acknowledgment, and automated restock resolution."
                breadcrumbs={[
                    { label: 'Inventory Balances', href: '/admin/inventory' },
                    { label: 'Low-Stock Alerts' },
                ]}
                actions={
                    <Link
                        href="/admin/inventory/restock-queue"
                        className="btn btn-primary"
                        style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                    >
                        🚚 Restock Queue
                    </Link>
                }
            />

            <InventoryNavigation />

            {/* Informational Lifecycle Notice */}
            <div
                style={{
                    backgroundColor: 'rgba(7, 55, 166, 0.05)',
                    border: '1px solid rgba(7, 55, 166, 0.2)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-3) var(--space-4)',
                    marginBottom: 'var(--space-4)',
                    fontSize: 'var(--font-size-xs)',
                    color: 'var(--color-ink)',
                }}
            >
                <strong>Alert Lifecycle:</strong> Alerts fire whenever available stock ($Available = On-Hand - Reserved$) falls to or below threshold. Staff acknowledgment records operational awareness; resolution occurs automatically when stock replenishment restores balances above threshold.
            </div>

            {/* Metrics */}
            <section aria-label="Stock Alert Metrics" className="admin-metrics-grid" style={{ marginBottom: 'var(--space-4)' }}>
                <MetricCard
                    title="Open Stock Alerts"
                    value={summary.total_open}
                    description="Items currently breached below minimum threshold"
                />
                <MetricCard
                    title="New Alerts"
                    value={summary.new}
                    description="Unacknowledged low-stock alerts requiring staff review"
                />
                <MetricCard
                    title="Acknowledged Alerts"
                    value={summary.acknowledged}
                    description="Alerts verified by staff awaiting physical restock"
                />
                <MetricCard
                    title="Auto-Resolved History"
                    value={summary.resolved}
                    description="Historical alerts resolved by stock replenishment"
                />
            </section>

            {/* Filter Tabs & Search */}
            <div
                style={{
                    backgroundColor: 'var(--color-surface)',
                    border: '1px solid var(--color-border)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-3)',
                    marginBottom: 'var(--space-4)',
                    display: 'flex',
                    flexWrap: 'wrap',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 'var(--space-3)',
                }}
            >
                <div style={{ display: 'flex', gap: 'var(--space-1)', flexWrap: 'wrap' }}>
                    {[
                        { key: 'open', label: `Open Alerts (${summary.total_open})` },
                        { key: 'new', label: `New (${summary.new})` },
                        { key: 'acknowledged', label: `Acknowledged (${summary.acknowledged})` },
                        { key: 'resolved', label: `Resolved (${summary.resolved})` },
                    ].map((tab) => {
                        const active = (filters.status || 'open') === tab.key;
                        return (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => handleFilterStatus(tab.key)}
                                className={`btn ${active ? 'btn-primary' : 'btn-outline'}`}
                                style={{ minHeight: '36px', padding: '0 12px', fontSize: 'var(--font-size-xs)' }}
                            >
                                {tab.label}
                            </button>
                        );
                    })}
                </div>

                <form onSubmit={handleSearchSubmit} style={{ display: 'flex', gap: 'var(--space-2)' }}>
                    <input
                        type="text"
                        placeholder="Search product or SKU..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="form-input"
                        style={{ minHeight: '36px', fontSize: 'var(--font-size-xs)', minWidth: '220px' }}
                    />
                    <button
                        type="submit"
                        className="btn btn-outline"
                        style={{ minHeight: '36px', fontSize: 'var(--font-size-xs)' }}
                    >
                        Search
                    </button>
                </form>
            </div>

            {/* Alerts Table */}
            <DataTable
                columns={columns}
                data={alerts.data}
                keyExtractor={(item) => item.id}
                emptyMessage="No stock alerts match the selected filter."
            />

            {/* Pagination */}
            {alerts.last_page > 1 && (
                <div style={{ display: 'flex', justifyContent: 'center', gap: '4px', marginTop: 'var(--space-4)' }}>
                    {alerts.links.map((link, idx) => (
                        <Link
                            key={idx}
                            href={link.url || '#'}
                            preserveState
                            preserveScroll
                            style={{
                                padding: '6px 12px',
                                fontSize: 'var(--font-size-xs)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                backgroundColor: link.active ? 'var(--color-blue)' : 'var(--color-surface)',
                                color: link.active ? '#FFF' : 'var(--color-ink)',
                                textDecoration: 'none',
                                pointerEvents: !link.url ? 'none' : 'auto',
                                opacity: !link.url ? 0.5 : 1,
                            }}
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    ))}
                </div>
            )}
        </AdminLayout>
    );
}
