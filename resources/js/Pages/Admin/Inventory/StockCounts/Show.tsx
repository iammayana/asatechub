import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import DataTable, { Column } from '@/Components/DataTable';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';
import InventoryNavigation from '@/Components/Inventory/InventoryNavigation';

interface CountItemData {
    id: number;
    product_id: number;
    product_name: string;
    sku: string;
    category_name: string;
    snapshot_on_hand: number;
    snapshot_reserved: number;
    snapshot_captured_at: string | null;
    counted_quantity: number;
    difference: number;
    reason_code: string | null;
    notes: string | null;
    current_on_hand: number;
    current_reserved: number;
    current_available: number;
    projected_on_hand: number;
    projected_available: number;
    reservation_warning: boolean;
    has_intervening_movement: boolean;
}

interface ReasonOption {
    value: string;
    label: string;
}

interface StockCountShowProps {
    stockCount: {
        id: number;
        count_reference: string;
        status: 'draft' | 'submitted' | 'approved' | 'rejected';
        created_by: string;
        created_at: string | null;
        submitted_at: string | null;
        reviewed_by?: string | null;
        reviewed_at?: string | null;
        review_notes?: string | null;
    };
    items: CountItemData[];
    summary: {
        total_items: number;
        perfect_balance_count: number;
        discrepancy_count: number;
        reservation_warning_count: number;
    };
    filters: {
        search?: string;
        filter?: string;
    };
    reasonOptions: ReasonOption[];
    canEdit: boolean;
    canSubmit: boolean;
    canApprove: boolean;
    canReject: boolean;
}

export default function StockCountShow({
    stockCount,
    items,
    summary,
    filters,
    reasonOptions,
    canEdit,
    canSubmit,
    canApprove,
    canReject,
}: StockCountShowProps) {
    const [search, setSearch] = useState(filters.search || '');
    const [rowState, setRowState] = useState<Record<number, { counted: string; reason: string; notes: string }>>(() => {
        const initial: Record<number, { counted: string; reason: string; notes: string }> = {};
        items.forEach((item) => {
            initial[item.product_id] = {
                counted: String(item.counted_quantity),
                reason: item.reason_code || '',
                notes: item.notes || '',
            };
        });
        return initial;
    });

    const [savingRowId, setSavingRowId] = useState<number | null>(null);
    const [saveSuccessId, setSaveSuccessId] = useState<number | null>(null);

    // Modal dialog states
    const [actionModalType, setActionModalType] = useState<'submit' | 'approve' | 'reject' | null>(null);
    const [actionNotes, setActionNotes] = useState('');
    const [actionError, setActionError] = useState('');
    const [isSubmittingAction, setIsSubmittingAction] = useState(false);

    const handleFilterChange = (filterKey: string) => {
        router.get(
            `/admin/inventory/counts/${stockCount.count_reference}`,
            {
                filter: filterKey !== 'all' ? filterKey : undefined,
                search: search.trim() || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            `/admin/inventory/counts/${stockCount.count_reference}`,
            {
                search: search.trim() || undefined,
                filter: filters.filter !== 'all' ? filters.filter : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const handleSaveItem = (productId: number) => {
        const row = rowState[productId];
        if (!row) return;

        const countedNum = parseInt(row.counted, 10);
        if (isNaN(countedNum) || countedNum < 0) {
            alert('Physical count cannot be negative.');
            return;
        }

        setSavingRowId(productId);

        router.post(
            `/admin/inventory/counts/${stockCount.count_reference}/items`,
            {
                product_id: productId,
                counted_quantity: countedNum,
                reason_code: row.reason || undefined,
                notes: row.notes.trim() || undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSavingRowId(null);
                    setSaveSuccessId(productId);
                    setTimeout(() => setSaveSuccessId(null), 2500);
                },
                onError: (errs) => {
                    setSavingRowId(null);
                    alert(errs.counted_quantity || errs.reason_code || 'Failed to save item count.');
                },
            }
        );
    };

    const handleConfirmModalAction = () => {
        if (!actionModalType) return;
        setActionError('');

        if (actionModalType === 'reject' && !actionNotes.trim()) {
            setActionError('A rejection reason is mandatory.');
            return;
        }

        setIsSubmittingAction(true);

        const url = actionModalType === 'submit'
            ? `/admin/inventory/counts/${stockCount.count_reference}/submit`
            : actionModalType === 'approve'
            ? `/admin/inventory/counts/${stockCount.count_reference}/approve`
            : `/admin/inventory/counts/${stockCount.count_reference}/reject`;

        const payload = actionModalType === 'reject'
            ? { reason: actionNotes.trim() }
            : actionModalType === 'approve'
            ? { review_notes: actionNotes.trim() || undefined }
            : {};

        router.post(url, payload, {
            preserveScroll: true,
            onSuccess: () => {
                setIsSubmittingAction(false);
                setActionModalType(null);
                setActionNotes('');
            },
            onError: (errs) => {
                setIsSubmittingAction(false);
                setActionError(errs.reason || errs.approval || errs.rejection || errs.status || 'Operation failed.');
            },
        });
    };

    const columns: Column<CountItemData>[] = [
        {
            key: 'product',
            header: 'Product / SKU',
            render: (item) => (
                <div>
                    <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{item.product_name}</div>
                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                        SKU: <span style={{ fontFamily: 'monospace' }}>{item.sku}</span> • {item.category_name}
                    </div>
                    {item.has_intervening_movement && (
                        <div style={{ fontSize: '11px', color: 'var(--color-warning)', marginTop: '2px' }}>
                            ℹ️ Activity logged since snapshot
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'snapshot_on_hand',
            header: 'Snapshot',
            align: 'right',
            render: (item) => (
                <div style={{ fontFamily: 'monospace', fontSize: 'var(--font-size-sm)' }}>
                    <span style={{ fontWeight: 600 }}>{item.snapshot_on_hand}</span>
                    <div style={{ fontSize: '10px', color: 'var(--color-muted)' }}>
                        Res: {item.snapshot_reserved}
                    </div>
                </div>
            ),
        },
        {
            key: 'counted_quantity',
            header: 'Physical Count',
            align: 'center',
            render: (item) => {
                if (!canEdit) {
                    return (
                        <span style={{ fontWeight: 700, fontFamily: 'monospace', fontSize: 'var(--font-size-md)', color: 'var(--color-ink)' }}>
                            {item.counted_quantity}
                        </span>
                    );
                }

                const row = rowState[item.product_id] || { counted: String(item.counted_quantity), reason: '', notes: '' };
                const currentCounted = parseInt(row.counted, 10);
                const currentDiff = isNaN(currentCounted) ? 0 : currentCounted - item.snapshot_on_hand;

                return (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '4px', maxWidth: '160px', margin: '0 auto' }}>
                        <input
                            type="number"
                            min="0"
                            max="1000000"
                            value={row.counted}
                            onChange={(e) => {
                                const val = e.target.value;
                                setRowState((prev) => ({
                                    ...prev,
                                    [item.product_id]: { ...prev[item.product_id], counted: val },
                                }));
                            }}
                            className="form-input"
                            style={{
                                width: '100%',
                                textAlign: 'center',
                                fontWeight: 700,
                                fontFamily: 'monospace',
                                minHeight: '36px',
                                borderColor: currentDiff !== 0 ? 'var(--color-warning)' : 'var(--color-border)',
                            }}
                            aria-label={`Count for ${item.product_name}`}
                        />
                        {currentDiff !== 0 && (
                            <select
                                value={row.reason}
                                onChange={(e) => {
                                    const val = e.target.value;
                                    setRowState((prev) => ({
                                        ...prev,
                                        [item.product_id]: { ...prev[item.product_id], reason: val },
                                    }));
                                }}
                                className="form-input"
                                style={{ width: '100%', fontSize: '11px', minHeight: '28px', padding: '2px 4px' }}
                            >
                                <option value="">— Variance Reason —</option>
                                {reasonOptions.map((opt) => (
                                    <option key={opt.value} value={opt.value}>{opt.label}</option>
                                ))}
                            </select>
                        )}
                    </div>
                );
            },
        },
        {
            key: 'variance',
            header: 'Variance',
            align: 'right',
            render: (item) => {
                const diff = item.difference;
                const isZero = diff === 0;
                const isPositive = diff > 0;

                return (
                    <div>
                        <span
                            style={{
                                fontWeight: 700,
                                fontFamily: 'monospace',
                                fontSize: 'var(--font-size-sm)',
                                color: isZero ? 'var(--color-muted)' : isPositive ? 'var(--color-blue)' : 'var(--color-danger)',
                            }}
                        >
                            {isZero ? '0' : isPositive ? `+${diff}` : `${diff}`}
                        </span>
                        {item.reason_code && (
                            <div style={{ fontSize: '10px', color: 'var(--color-muted)', marginTop: '2px' }}>
                                {item.reason_code.replace(/_/g, ' ')}
                            </div>
                        )}
                    </div>
                );
            },
        },
        {
            key: 'current_balances',
            header: 'Live / Projected',
            align: 'right',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-xs)', fontFamily: 'monospace' }}>
                    <div>Live On-Hand: <strong>{item.current_on_hand}</strong> (Res: {item.current_reserved})</div>
                    <div style={{ marginTop: '2px', color: item.reservation_warning ? 'var(--color-danger)' : 'var(--color-muted)' }}>
                        Projected: <strong>{item.projected_on_hand}</strong> (Avail: {item.projected_available})
                    </div>
                    {item.reservation_warning && (
                        <div style={{ fontSize: '11px', color: 'var(--color-danger)', fontWeight: 700, marginTop: '2px' }}>
                            ⚠️ Breaches active order reservations!
                        </div>
                    )}
                </div>
            ),
        },
    ];

    if (canEdit) {
        columns.push({
            key: 'actions',
            header: 'Save',
            align: 'right',
            render: (item) => {
                const isSaving = savingRowId === item.product_id;
                const isSaved = saveSuccessId === item.product_id;

                return (
                    <button
                        type="button"
                        onClick={() => handleSaveItem(item.product_id)}
                        disabled={isSaving}
                        className={`btn ${isSaved ? 'btn-primary' : 'btn-outline'}`}
                        style={{
                            minHeight: '32px',
                            padding: '0 10px',
                            fontSize: 'var(--font-size-xs)',
                            backgroundColor: isSaved ? 'var(--color-success)' : undefined,
                            borderColor: isSaved ? 'var(--color-success)' : undefined,
                            color: isSaved ? '#FFF' : undefined,
                        }}
                    >
                        {isSaving ? '...' : isSaved ? '✓ Saved' : 'Save'}
                    </button>
                );
            },
        });
    }

    return (
        <AdminLayout title={`Stock Count ${stockCount.count_reference}`}>
            <Head title={`Stock Count ${stockCount.count_reference}`} />

            <AdminPageHeader
                title={`Stock Count: ${stockCount.count_reference}`}
                subtitle={`Initiated by ${stockCount.created_by} on ${stockCount.created_at ? new Date(stockCount.created_at).toLocaleDateString() : '—'}.`}
                breadcrumbs={[
                    { label: 'Inventory Balances', href: '/admin/inventory' },
                    { label: 'Stock Counts', href: '/admin/inventory/counts' },
                    { label: stockCount.count_reference },
                ]}
                actions={
                    <div style={{ display: 'flex', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                        {canSubmit && (
                            <button
                                type="button"
                                onClick={() => setActionModalType('submit')}
                                className="btn btn-primary"
                                style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                            >
                                Submit for Owner Review
                            </button>
                        )}
                        {canApprove && (
                            <button
                                type="button"
                                onClick={() => setActionModalType('approve')}
                                className="btn btn-primary"
                                style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                            >
                                Approve Discrepancies
                            </button>
                        )}
                        {canReject && (
                            <button
                                type="button"
                                onClick={() => setActionModalType('reject')}
                                className="btn btn-outline"
                                style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)', color: 'var(--color-danger)' }}
                            >
                                Reject Count
                            </button>
                        )}
                    </div>
                }
            />

            <InventoryNavigation />

            {/* Session Status Banner */}
            <div
                style={{
                    backgroundColor: 'var(--color-surface)',
                    border: '1px solid var(--color-border)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-4)',
                    marginBottom: 'var(--space-4)',
                    display: 'flex',
                    flexWrap: 'wrap',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 'var(--space-3)',
                }}
            >
                <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-3)' }}>
                    <span style={{ fontSize: 'var(--font-size-sm)', fontWeight: 600, color: 'var(--color-muted)' }}>Status:</span>
                    {stockCount.status === 'draft' && <StatusBadge status="warning" label="Draft Counting" variant="warning" />}
                    {stockCount.status === 'submitted' && <StatusBadge status="info" label="Submitted for Review" variant="warning" />}
                    {stockCount.status === 'approved' && <StatusBadge status="success" label="Approved & Reconciled" variant="success" />}
                    {stockCount.status === 'rejected' && <StatusBadge status="danger" label="Rejected" variant="danger" />}
                </div>

                {stockCount.reviewed_by && (
                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                        Reviewed by: <strong>{stockCount.reviewed_by}</strong> on {stockCount.reviewed_at ? new Date(stockCount.reviewed_at).toLocaleString() : '—'}
                        {stockCount.review_notes && <div style={{ color: 'var(--color-ink)', marginTop: '2px' }}>Notes: {stockCount.review_notes}</div>}
                    </div>
                )}
            </div>

            {/* Summary Metrics Cards */}
            <section aria-label="Stock Count Summary" className="admin-metrics-grid" style={{ marginBottom: 'var(--space-4)' }}>
                <MetricCard
                    title="Total Catalog Items"
                    value={summary.total_items}
                    description="Products captured in this count snapshot"
                />
                <MetricCard
                    title="In Perfect Balance"
                    value={summary.perfect_balance_count}
                    description="Physical count matches snapshot balance"
                />
                <MetricCard
                    title="Variance Discrepancies"
                    value={summary.discrepancy_count}
                    description="Physical items differing from snapshot balance"
                />
                <MetricCard
                    title="Reservation Warnings"
                    value={summary.reservation_warning_count}
                    description="Items where negative variance breaches orders"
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
                    display: 'flex',
                    flexWrap: 'wrap',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 'var(--space-3)',
                }}
            >
                <div style={{ display: 'flex', gap: 'var(--space-1)', flexWrap: 'wrap' }}>
                    {[
                        { key: 'all', label: `All Items (${summary.total_items})` },
                        { key: 'discrepancies', label: `Discrepancies (${summary.discrepancy_count})` },
                        { key: 'balanced', label: `In Balance (${summary.perfect_balance_count})` },
                        { key: 'warnings', label: `Warnings (${summary.reservation_warning_count})` },
                    ].map((tab) => {
                        const active = (filters.filter || 'all') === tab.key;
                        return (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => handleFilterChange(tab.key)}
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

            {/* Grid Table */}
            <DataTable
                columns={columns}
                data={items}
                keyExtractor={(item) => item.id}
                emptyMessage="No count items match the selected filter."
            />

            {/* Action Confirmation Modal (Submit, Approve, Reject) */}
            {actionModalType && (
                <div
                    className="modal-overlay"
                    role="dialog"
                    aria-modal="true"
                    style={{
                        position: 'fixed',
                        inset: 0,
                        backgroundColor: 'rgba(5, 11, 80, 0.65)',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'center',
                        zIndex: 1000,
                        padding: 'var(--space-4)',
                    }}
                >
                    <div
                        style={{
                            backgroundColor: 'var(--color-surface)',
                            borderRadius: 'var(--radius-md)',
                            border: '1px solid var(--color-border)',
                            width: '100%',
                            maxWidth: '480px',
                            padding: 'var(--space-6)',
                            boxShadow: 'var(--shadow-xl)',
                        }}
                    >
                        <h3 style={{ fontSize: 'var(--font-size-lg)', fontWeight: 700, color: 'var(--color-ink)', margin: 0 }}>
                            {actionModalType === 'submit' && 'Submit Stock Count for Owner Review'}
                            {actionModalType === 'approve' && 'Approve Discrepancies & Reconcile Stock'}
                            {actionModalType === 'reject' && 'Reject Stock Count Session'}
                        </h3>
                        <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', margin: 'var(--space-2) 0' }}>
                            {actionModalType === 'submit' && 'Lock this session and forward to the Business Owner for discrepancy review and stock adjustment.'}
                            {actionModalType === 'approve' && 'Atomic Reconciliation: Differences will be posted to the immutable movement ledger, updating on-hand balances.'}
                            {actionModalType === 'reject' && 'Stock balances will NOT be altered. A mandatory explanation is required.'}
                        </p>

                        {(actionModalType === 'approve' || actionModalType === 'reject') && (
                            <div style={{ margin: 'var(--space-4) 0' }}>
                                <label style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: '4px' }}>
                                    {actionModalType === 'approve' ? 'Optional Reconciliation Note' : 'Rejection Reason (Required)'}
                                </label>
                                <textarea
                                    rows={3}
                                    value={actionNotes}
                                    onChange={(e) => setActionNotes(e.target.value)}
                                    placeholder={actionModalType === 'approve' ? 'e.g. Discrepancies verified and accepted after stocktake.' : 'e.g. Recount required on laptops shelf due to unrecorded boxes.'}
                                    className="form-input"
                                    style={{ width: '100%', resize: 'vertical' }}
                                    required={actionModalType === 'reject'}
                                />
                            </div>
                        )}

                        {actionError && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginBottom: 'var(--space-3)' }}>{actionError}</p>
                        )}

                        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 'var(--space-3)', marginTop: 'var(--space-4)' }}>
                            <button
                                type="button"
                                onClick={() => {
                                    setActionModalType(null);
                                    setActionNotes('');
                                    setActionError('');
                                }}
                                className="btn btn-outline"
                                disabled={isSubmittingAction}
                                style={{ minHeight: 'var(--touch-target-min)' }}
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={handleConfirmModalAction}
                                className={`btn ${actionModalType === 'reject' ? 'btn-danger' : 'btn-primary'}`}
                                disabled={isSubmittingAction}
                                style={{
                                    minHeight: 'var(--touch-target-min)',
                                    backgroundColor: actionModalType === 'reject' ? 'var(--color-danger)' : undefined,
                                    color: '#FFF',
                                }}
                            >
                                {isSubmittingAction ? 'Processing...' : actionModalType === 'submit' ? 'Confirm Submission' : actionModalType === 'approve' ? 'Confirm Approval' : 'Confirm Rejection'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
