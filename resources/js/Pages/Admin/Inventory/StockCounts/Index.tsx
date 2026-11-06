import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import DataTable, { Column } from '@/Components/DataTable';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';
import InventoryNavigation from '@/Components/Inventory/InventoryNavigation';

interface StockCountSession {
    id: number;
    count_reference: string;
    status: 'draft' | 'submitted' | 'approved' | 'rejected';
    items_count: number;
    discrepancies_count: number;
    created_by: string;
    created_at: string | null;
    submitted_at: string | null;
    reviewed_by?: string | null;
    reviewed_at?: string | null;
    review_notes?: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedSessions {
    data: StockCountSession[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

interface StockCountIndexProps {
    sessions: PaginatedSessions;
    summary: {
        total: number;
        draft: number;
        submitted: number;
        approved: number;
        rejected: number;
    };
    filters: {
        status?: string;
    };
    canCreate: boolean;
}

export default function StockCountIndex({
    sessions,
    summary,
    filters,
    canCreate,
}: StockCountIndexProps) {
    const [isCreating, setIsCreating] = useState(false);

    const handleCreateCount = () => {
        setIsCreating(true);
        router.post('/admin/inventory/counts', {}, {
            onFinish: () => setIsCreating(false),
        });
    };

    const handleFilterStatus = (status: string) => {
        router.get(
            '/admin/inventory/counts',
            { status: status !== 'all' ? status : undefined },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const columns: Column<StockCountSession>[] = [
        {
            key: 'count_reference',
            header: 'Session Ref',
            render: (item) => (
                <div>
                    <Link
                        href={`/admin/inventory/counts/${item.count_reference}`}
                        style={{ fontWeight: 700, fontFamily: 'monospace', color: 'var(--color-blue)', textDecoration: 'none' }}
                    >
                        {item.count_reference}
                    </Link>
                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                        {item.created_at ? new Date(item.created_at).toLocaleDateString() : '—'}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            header: 'Status',
            render: (item) => {
                if (item.status === 'draft') {
                    return <StatusBadge status="warning" label="Draft Counting" variant="warning" />;
                }
                if (item.status === 'submitted') {
                    return <StatusBadge status="info" label="Submitted for Review" variant="warning" />;
                }
                if (item.status === 'approved') {
                    return <StatusBadge status="success" label="Approved & Reconciled" variant="success" />;
                }
                return <StatusBadge status="danger" label="Rejected" variant="danger" />;
            },
        },
        {
            key: 'items_count',
            header: 'Products in Session',
            align: 'right',
            render: (item) => (
                <span style={{ fontWeight: 600, fontFamily: 'monospace' }}>
                    {item.items_count} items
                </span>
            ),
        },
        {
            key: 'discrepancies_count',
            header: 'Discrepancies',
            align: 'right',
            render: (item) => (
                <span
                    style={{
                        fontWeight: item.discrepancies_count > 0 ? 700 : 500,
                        fontFamily: 'monospace',
                        color: item.discrepancies_count > 0 ? 'var(--color-danger)' : 'var(--color-muted)',
                    }}
                >
                    {item.discrepancies_count > 0 ? `⚠️ ${item.discrepancies_count} variance(s)` : '0 in variance'}
                </span>
            ),
        },
        {
            key: 'staff',
            header: 'Staff Actor',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-xs)' }}>
                    <div>Created: <strong>{item.created_by}</strong></div>
                    {item.reviewed_by && (
                        <div style={{ color: 'var(--color-muted)', marginTop: '2px' }}>
                            {item.status === 'approved' ? 'Approved' : 'Rejected'}: {item.reviewed_by}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'Actions',
            align: 'right',
            render: (item) => (
                <Link
                    href={`/admin/inventory/counts/${item.count_reference}`}
                    className="btn btn-outline"
                    style={{ minHeight: '32px', padding: '0 10px', fontSize: 'var(--font-size-xs)' }}
                >
                    {item.status === 'draft' ? 'Enter Counts' : 'View Session'}
                </Link>
            ),
        },
    ];

    return (
        <AdminLayout title="Physical Stock Counts">
            <Head title="Physical Stock Counts" />

            <AdminPageHeader
                title="Physical Stock Counts"
                subtitle="Scheduled and ad-hoc physical stocktake sessions: snapshot capture, physical count entry, variance reasons, and Owner discrepancy reconciliation."
                breadcrumbs={[
                    { label: 'Inventory Balances', href: '/admin/inventory' },
                    { label: 'Stock Counts' },
                ]}
                actions={
                    canCreate ? (
                        <button
                            type="button"
                            onClick={handleCreateCount}
                            disabled={isCreating}
                            className="btn btn-primary"
                            style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                        >
                            {isCreating ? 'Initializing Session...' : '📋 Start New Stock Count'}
                        </button>
                    ) : undefined
                }
            />

            <InventoryNavigation />

            {/* Metrics */}
            <section aria-label="Stock Count Metrics" className="admin-metrics-grid" style={{ marginBottom: 'var(--space-4)' }}>
                <MetricCard
                    title="Total Stocktake Sessions"
                    value={summary.total}
                    description="All historical stock count sessions"
                />
                <MetricCard
                    title="Active Drafts"
                    value={summary.draft}
                    description="Sessions currently being counted"
                />
                <MetricCard
                    title="Awaiting Owner Approval"
                    value={summary.submitted}
                    description="Submitted sessions pending reconciliation"
                />
                <MetricCard
                    title="Approved & Reconciled"
                    value={summary.approved}
                    description="Sessions with approved variance adjustments"
                />
            </section>

            {/* Filter Tabs */}
            <div
                style={{
                    backgroundColor: 'var(--color-surface)',
                    border: '1px solid var(--color-border)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-3)',
                    marginBottom: 'var(--space-4)',
                    display: 'flex',
                    gap: 'var(--space-2)',
                    flexWrap: 'wrap',
                }}
            >
                {[
                    { key: 'all', label: `All (${summary.total})` },
                    { key: 'draft', label: `Drafts (${summary.draft})` },
                    { key: 'submitted', label: `Submitted (${summary.submitted})` },
                    { key: 'approved', label: `Approved (${summary.approved})` },
                    { key: 'rejected', label: `Rejected (${summary.rejected})` },
                ].map((tab) => {
                    const active = (filters.status || 'all') === tab.key;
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

            {/* Table */}
            <DataTable
                columns={columns}
                data={sessions.data}
                keyExtractor={(item) => item.id}
                emptyMessage="No stock count sessions found."
            />

            {/* Pagination */}
            {sessions.last_page > 1 && (
                <div style={{ display: 'flex', justifyContent: 'center', gap: '4px', marginTop: 'var(--space-4)' }}>
                    {sessions.links.map((link, idx) => (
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
