import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import DataTable, { Column } from '@/Components/DataTable';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';
import InventoryNavigation from '@/Components/Inventory/InventoryNavigation';

interface MovementItem {
    id: number;
    product_id: number;
    product_name: string;
    product_sku: string;
    movement_type: 'physical' | 'reservation' | 'reconciliation';
    inventory_version: number;
    delta_on_hand: number;
    delta_reserved: number;
    before_on_hand: number;
    after_on_hand: number;
    before_reserved: number;
    after_reserved: number;
    reason: string;
    reference_id: string;
    staff_name: string;
    notes: string | null;
    created_at: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedMovements {
    data: MovementItem[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

interface MovementsProps {
    movements: PaginatedMovements;
    summary: {
        total: number;
        physical: number;
        reservation: number;
        reconciliation: number;
    };
    filters: {
        type?: string;
        reason?: string;
        search?: string;
        product_id?: string | number | null;
    };
}

export default function Movements({
    movements,
    summary,
    filters,
}: MovementsProps) {
    const [search, setSearch] = useState(filters.search || '');
    const [movementType, setMovementType] = useState(filters.type || 'all');
    const [reason, setReason] = useState(filters.reason || 'all');

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({
            type: movementType !== 'all' ? movementType : undefined,
            reason: reason !== 'all' ? reason : undefined,
            search: search.trim() || undefined,
            product_id: filters.product_id || undefined,
        });
    };

    const applyFilters = (newFilters: Record<string, any>) => {
        router.get('/admin/inventory/movements', newFilters, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleReset = () => {
        setSearch('');
        setMovementType('all');
        setReason('all');
        router.get('/admin/inventory/movements', {}, { preserveState: false });
    };

    const columns: Column<MovementItem>[] = [
        {
            key: 'created_at',
            header: 'Timestamp',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-xs)' }}>
                    <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>
                        {item.created_at ? new Date(item.created_at).toLocaleDateString() : '—'}
                    </div>
                    <div style={{ color: 'var(--color-muted)', fontFamily: 'monospace' }}>
                        {item.created_at ? new Date(item.created_at).toLocaleTimeString() : ''}
                    </div>
                </div>
            ),
        },
        {
            key: 'product',
            header: 'Product / SKU',
            render: (item) => (
                <div>
                    <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{item.product_name}</div>
                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', fontFamily: 'monospace' }}>
                        SKU: {item.product_sku} (v{item.inventory_version})
                    </div>
                </div>
            ),
        },
        {
            key: 'type_reason',
            header: 'Type & Reason',
            render: (item) => (
                <div>
                    <div>
                        {item.movement_type === 'physical' && <StatusBadge status="info" label="Physical" variant="info" />}
                        {item.movement_type === 'reservation' && <StatusBadge status="warning" label="Reservation" variant="warning" />}
                        {item.movement_type === 'reconciliation' && <StatusBadge status="success" label="Reconciliation" variant="success" />}
                    </div>
                    <div style={{ fontSize: '11px', color: 'var(--color-muted)', marginTop: '2px', fontFamily: 'monospace' }}>
                        {item.reason.replace(/_/g, ' ')}
                    </div>
                </div>
            ),
        },
        {
            key: 'delta_on_hand',
            header: 'Δ On-Hand',
            align: 'right',
            render: (item) => {
                const delta = item.delta_on_hand;
                const isZero = delta === 0;
                const isPos = delta > 0;
                return (
                    <span
                        style={{
                            fontWeight: 700,
                            fontFamily: 'monospace',
                            fontSize: 'var(--font-size-sm)',
                            color: isZero ? 'var(--color-muted)' : isPos ? 'var(--color-success)' : 'var(--color-danger)',
                        }}
                    >
                        {isZero ? '0' : isPos ? `+${delta}` : `${delta}`}
                    </span>
                );
            },
        },
        {
            key: 'delta_reserved',
            header: 'Δ Reserved',
            align: 'right',
            render: (item) => {
                const delta = item.delta_reserved;
                const isZero = delta === 0;
                const isPos = delta > 0;
                return (
                    <span
                        style={{
                            fontWeight: 600,
                            fontFamily: 'monospace',
                            fontSize: 'var(--font-size-sm)',
                            color: isZero ? 'var(--color-muted)' : isPos ? 'var(--color-warning)' : 'var(--color-blue)',
                        }}
                    >
                        {isZero ? '0' : isPos ? `+${delta}` : `${delta}`}
                    </span>
                );
            },
        },
        {
            key: 'balances',
            header: 'On-Hand Before → After',
            align: 'right',
            render: (item) => (
                <div style={{ fontFamily: 'monospace', fontSize: 'var(--font-size-xs)' }}>
                    <span>{item.before_on_hand} → <strong style={{ color: 'var(--color-ink)' }}>{item.after_on_hand}</strong></span>
                    <div style={{ fontSize: '10px', color: 'var(--color-muted)' }}>
                        Res: {item.before_reserved} → {item.after_reserved}
                    </div>
                </div>
            ),
        },
        {
            key: 'reference',
            header: 'Reference ID',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-xs)' }}>
                    <span style={{ fontWeight: 600, fontFamily: 'monospace', color: 'var(--color-blue)' }}>
                        {item.reference_id}
                    </span>
                    <div style={{ color: 'var(--color-muted)', marginTop: '1px' }}>
                        By: {item.staff_name}
                    </div>
                </div>
            ),
        },
        {
            key: 'notes',
            header: 'Audit Notes',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', maxWidth: '280px', wordBreak: 'break-word' }}>
                    {item.notes || '—'}
                </div>
            ),
        },
    ];

    return (
        <AdminLayout title="Inventory Movement Ledger">
            <Head title="Inventory Movement Ledger" />

            <AdminPageHeader
                title="Inventory Movement Ledger"
                subtitle="Append-only immutable audit trail: physical stock deliveries, order reservations, dispatch debits, order expiries, cancellations, and physical count reconciliations."
                breadcrumbs={[
                    { label: 'Inventory Balances', href: '/admin/inventory' },
                    { label: 'Movement Ledger' },
                ]}
                actions={
                    filters.product_id ? (
                        <button
                            type="button"
                            onClick={handleReset}
                            className="btn btn-outline"
                            style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                        >
                            ✕ Clear Product Filter
                        </button>
                    ) : undefined
                }
            />

            <InventoryNavigation />

            {/* Metrics Grid */}
            <section aria-label="Movement Metrics" className="admin-metrics-grid" style={{ marginBottom: 'var(--space-4)' }}>
                <MetricCard
                    title="Total Ledger Entries"
                    value={summary.total}
                    description="All-time immutable inventory movements"
                />
                <MetricCard
                    title="Physical Stock In/Out"
                    value={summary.physical}
                    description="Deliveries, damage write-offs, physical shifts"
                />
                <MetricCard
                    title="Customer Reservations"
                    value={summary.reservation}
                    description="Order creation holds, cancellations, expiries"
                />
                <MetricCard
                    title="Discrepancy Reconciliations"
                    value={summary.reconciliation}
                    description="Approved physical stocktake adjustments"
                />
            </section>

            {/* Filter Toolbar */}
            <div
                style={{
                    backgroundColor: 'var(--color-surface)',
                    border: '1px solid var(--color-border)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-3)',
                    marginBottom: 'var(--space-4)',
                }}
            >
                <form
                    onSubmit={handleFilterSubmit}
                    style={{
                        display: 'grid',
                        gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))',
                        gap: 'var(--space-3)',
                        alignItems: 'end',
                    }}
                >
                    <div>
                        <label style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-muted)', marginBottom: '4px' }}>
                            Search Reference or Notes
                        </label>
                        <input
                            type="text"
                            placeholder="REC-, STK-, ASH-, product..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="form-input"
                            style={{ width: '100%', minHeight: '36px', fontSize: 'var(--font-size-xs)' }}
                        />
                    </div>

                    <div>
                        <label style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-muted)', marginBottom: '4px' }}>
                            Movement Type
                        </label>
                        <select
                            value={movementType}
                            onChange={(e) => setMovementType(e.target.value)}
                            className="form-input"
                            style={{ width: '100%', minHeight: '36px', fontSize: 'var(--font-size-xs)' }}
                        >
                            <option value="all">All Types</option>
                            <option value="physical">Physical Movement</option>
                            <option value="reservation">Customer Reservation</option>
                            <option value="reconciliation">Stocktake Reconciliation</option>
                        </select>
                    </div>

                    <div>
                        <label style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-muted)', marginBottom: '4px' }}>
                            Movement Reason
                        </label>
                        <select
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            className="form-input"
                            style={{ width: '100%', minHeight: '36px', fontSize: 'var(--font-size-xs)' }}
                        >
                            <option value="all">All Reasons</option>
                            <option value="restock">Physical Restock</option>
                            <option value="damaged">Damage Write-Off</option>
                            <option value="count_adjustment">Stocktake Adjustment</option>
                            <option value="order_reserved">Order Reserved</option>
                            <option value="order_expired">Order Expired (Stock Release)</option>
                            <option value="order_cancelled">Order Cancelled (Stock Release)</option>
                            <option value="order_fulfilled">Order Fulfilled (Dispatch)</option>
                        </select>
                    </div>

                    <div style={{ display: 'flex', gap: 'var(--space-2)' }}>
                        <button
                            type="submit"
                            className="btn btn-primary"
                            style={{ flex: 1, minHeight: '36px', fontSize: 'var(--font-size-xs)' }}
                        >
                            Filter
                        </button>
                        <button
                            type="button"
                            onClick={handleReset}
                            className="btn btn-outline"
                            style={{ minHeight: '36px', fontSize: 'var(--font-size-xs)' }}
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </div>

            {/* Table */}
            <DataTable
                columns={columns}
                data={movements.data}
                keyExtractor={(item) => item.id}
                emptyMessage="No inventory movements found."
            />

            {/* Pagination */}
            {movements.last_page > 1 && (
                <div style={{ display: 'flex', justifyContent: 'center', gap: '4px', marginTop: 'var(--space-4)' }}>
                    {movements.links.map((link, idx) => (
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
