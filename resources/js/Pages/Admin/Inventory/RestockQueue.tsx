import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import DataTable, { Column } from '@/Components/DataTable';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';
import InventoryNavigation from '@/Components/Inventory/InventoryNavigation';
import ReceiveStockModal from '@/Components/Inventory/ReceiveStockModal';

interface DeliveryItem {
    id: number;
    reference: string;
    product_id: number;
    product_name: string;
    product_sku: string;
    quantity_received: number;
    supplier_name: string;
    delivery_reference: string;
    status: 'pending_approval' | 'approved' | 'rejected';
    created_by: string;
    approved_by?: string | null;
    approved_at?: string | null;
    created_at?: string | null;
    notes?: string | null;
    supplier_cost_formatted?: string | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedDeliveries {
    data: DeliveryItem[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

interface RestockQueueProps {
    deliveries: PaginatedDeliveries;
    summary: {
        total: number;
        pending: number;
        approved: number;
        rejected: number;
    };
    filters: {
        status?: string;
        search?: string;
    };
    canApprove: boolean;
}

export default function RestockQueue({
    deliveries,
    summary,
    filters,
    canApprove,
}: RestockQueueProps) {
    const [search, setSearch] = useState(filters.search || '');
    const [isReceiveModalOpen, setIsReceiveModalOpen] = useState(false);

    // Approval / Rejection Dialog States
    const [actionDelivery, setActionDelivery] = useState<DeliveryItem | null>(null);
    const [actionType, setActionType] = useState<'approve' | 'reject' | null>(null);
    const [actionNotes, setActionNotes] = useState('');
    const [actionError, setActionError] = useState('');
    const [isSubmittingAction, setIsSubmittingAction] = useState(false);

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            '/admin/inventory/restock-queue',
            {
                search: search.trim() || undefined,
                status: filters.status !== 'all' ? filters.status : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const handleFilterStatus = (status: string) => {
        router.get(
            '/admin/inventory/restock-queue',
            {
                status: status !== 'all' ? status : undefined,
                search: search.trim() || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const handleConfirmAction = () => {
        if (!actionDelivery || !actionType) return;
        setActionError('');

        if (actionType === 'reject' && !actionNotes.trim()) {
            setActionError('A rejection reason is mandatory.');
            return;
        }

        setIsSubmittingAction(true);

        const url = actionType === 'approve'
            ? `/admin/inventory/restock/${actionDelivery.id}/approve`
            : `/admin/inventory/restock/${actionDelivery.id}/reject`;

        const payload = actionType === 'approve'
            ? { notes: actionNotes.trim() || undefined }
            : { reason: actionNotes.trim() };

        router.post(url, payload, {
            preserveScroll: true,
            onSuccess: () => {
                setIsSubmittingAction(false);
                setActionDelivery(null);
                setActionType(null);
                setActionNotes('');
            },
            onError: (errs) => {
                setIsSubmittingAction(false);
                setActionError(errs.reason || errs.delivery || 'Action failed.');
            },
        });
    };

    const columns: Column<DeliveryItem>[] = [
        {
            key: 'reference',
            header: 'Receipt Ref',
            render: (item) => (
                <div>
                    <span style={{ fontWeight: 600, fontFamily: 'monospace', color: 'var(--color-ink)' }}>
                        {item.reference}
                    </span>
                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                        {item.created_at ? new Date(item.created_at).toLocaleString() : '—'}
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
                        SKU: {item.product_sku}
                    </div>
                </div>
            ),
        },
        {
            key: 'quantity_received',
            header: 'Qty Received',
            align: 'right',
            render: (item) => (
                <span style={{ fontWeight: 700, fontFamily: 'monospace', fontSize: 'var(--font-size-sm)', color: 'var(--color-blue)' }}>
                    +{item.quantity_received}
                </span>
            ),
        },
        {
            key: 'supplier',
            header: 'Supplier / Delivery Ref',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-xs)' }}>
                    <div style={{ color: 'var(--color-ink)', fontWeight: 500 }}>{item.supplier_name}</div>
                    {item.delivery_reference !== '—' && (
                        <div style={{ color: 'var(--color-muted)' }}>Ref: {item.delivery_reference}</div>
                    )}
                </div>
            ),
        },
    ];

    if (canApprove) {
        columns.push({
            key: 'supplier_cost',
            header: 'Cost (₦)',
            align: 'right',
            render: (item) => (
                <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', fontFamily: 'monospace' }}>
                    {item.supplier_cost_formatted ?? '—'}
                </span>
            ),
        });
    }

    columns.push(
        {
            key: 'status',
            header: 'Status',
            render: (item) => {
                if (item.status === 'pending_approval') {
                    return <StatusBadge status="warning" label="Pending Review" variant="warning" />;
                }
                if (item.status === 'approved') {
                    return <StatusBadge status="success" label="Approved" variant="success" />;
                }
                return <StatusBadge status="danger" label="Rejected" variant="danger" />;
            },
        },
        {
            key: 'logged_by',
            header: 'Staff Actor',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-xs)' }}>
                    <div>Logged: <strong>{item.created_by}</strong></div>
                    {item.approved_by && (
                        <div style={{ color: 'var(--color-muted)', marginTop: '2px' }}>
                            {item.status === 'approved' ? 'Approved' : 'Rejected'}: {item.approved_by}
                        </div>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            header: 'Actions',
            align: 'right',
            render: (item) => {
                if (item.status !== 'pending_approval') {
                    return (
                        <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                            Completed
                        </span>
                    );
                }

                if (!canApprove) {
                    return (
                        <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-warning)' }}>
                            Awaiting Owner
                        </span>
                    );
                }

                return (
                    <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 'var(--space-2)' }}>
                        <button
                            type="button"
                            onClick={() => {
                                setActionDelivery(item);
                                setActionType('approve');
                                setActionNotes('');
                                setActionError('');
                            }}
                            className="btn btn-primary"
                            style={{ minHeight: '32px', padding: '0 10px', fontSize: 'var(--font-size-xs)' }}
                        >
                            Approve
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setActionDelivery(item);
                                setActionType('reject');
                                setActionNotes('');
                                setActionError('');
                            }}
                            className="btn btn-outline"
                            style={{ minHeight: '32px', padding: '0 8px', fontSize: 'var(--font-size-xs)', color: 'var(--color-danger)' }}
                        >
                            Reject
                        </button>
                    </div>
                );
            },
        }
    );

    // Prepare catalog options for modal
    const uniqueProducts = Array.from(
        new Map(deliveries.data.map((d) => [d.product_id, { id: d.product_id, name: d.product_name, sku: d.product_sku }])).values()
    );

    return (
        <AdminLayout title="Restock Deliveries Queue">
            <Head title="Restock Deliveries Queue" />

            <AdminPageHeader
                title="Restock Deliveries Queue"
                subtitle="PO-P2-02 Physical inventory receiving workflow: pending delivery triage, verification, and Owner approvals."
                breadcrumbs={[
                    { label: 'Inventory Balances', href: '/admin/inventory' },
                    { label: 'Restock Deliveries' },
                ]}
                actions={
                    <button
                        type="button"
                        onClick={() => setIsReceiveModalOpen(true)}
                        className="btn btn-primary"
                        style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                    >
                        {canApprove ? '⚡ Receive Stock' : '📥 Record Incoming Delivery'}
                    </button>
                }
            />

            <InventoryNavigation />

            {/* Metrics Grid */}
            <section aria-label="Restock Queue Metrics" className="admin-metrics-grid" style={{ marginBottom: 'var(--space-4)' }}>
                <MetricCard
                    title="Total Deliveries Logged"
                    value={summary.total}
                    description="All-time physical deliveries recorded"
                />
                <MetricCard
                    title="Pending Owner Review"
                    value={summary.pending}
                    description="Deliveries awaiting Owner verification"
                />
                <MetricCard
                    title="Approved & Credited"
                    value={summary.approved}
                    description="Physical stock added to on-hand inventory"
                />
                <MetricCard
                    title="Rejected Deliveries"
                    value={summary.rejected}
                    description="Deliveries returned or not credited"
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
                        { key: 'all', label: `All (${summary.total})` },
                        { key: 'pending_approval', label: `Pending (${summary.pending})` },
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

                <form onSubmit={handleSearchSubmit} style={{ display: 'flex', gap: 'var(--space-2)' }}>
                    <input
                        type="text"
                        placeholder="Search ref, supplier, product..."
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

            {/* Table */}
            <DataTable
                columns={columns}
                data={deliveries.data}
                keyExtractor={(item) => item.id}
                emptyMessage="No restock deliveries match the selected filters."
            />

            {/* Pagination */}
            {deliveries.last_page > 1 && (
                <div style={{ display: 'flex', justifyContent: 'center', gap: '4px', marginTop: 'var(--space-4)' }}>
                    {deliveries.links.map((link, idx) => (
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

            {/* Modals */}
            <ReceiveStockModal
                isOpen={isReceiveModalOpen}
                onClose={() => setIsReceiveModalOpen(false)}
                products={uniqueProducts}
                isOwner={canApprove}
            />

            {/* Approval / Rejection Confirmation Modal */}
            {actionDelivery && (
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
                            {actionType === 'approve' ? 'Approve Delivery Stock Credit' : 'Reject Restock Delivery'}
                        </h3>
                        <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', margin: 'var(--space-2) 0' }}>
                            {actionType === 'approve'
                                ? `Approving delivery ${actionDelivery.reference} will credit +${actionDelivery.quantity_received} units to ${actionDelivery.product_name}.`
                                : `Rejecting delivery ${actionDelivery.reference} will NOT touch inventory. A mandatory explanation is required.`}
                        </p>

                        <div style={{ margin: 'var(--space-4) 0' }}>
                            <label style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: '4px' }}>
                                {actionType === 'approve' ? 'Optional Review Note' : 'Rejection Reason (Required)'}
                            </label>
                            <textarea
                                rows={3}
                                value={actionNotes}
                                onChange={(e) => setActionNotes(e.target.value)}
                                placeholder={actionType === 'approve' ? 'e.g. Verified goods received in good order.' : 'e.g. Mismatched serial numbers or damaged outer cartons.'}
                                className="form-input"
                                style={{ width: '100%', resize: 'vertical' }}
                                required={actionType === 'reject'}
                            />
                            {actionError && (
                                <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>{actionError}</p>
                            )}
                        </div>

                        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 'var(--space-3)' }}>
                            <button
                                type="button"
                                onClick={() => {
                                    setActionDelivery(null);
                                    setActionType(null);
                                }}
                                className="btn btn-outline"
                                disabled={isSubmittingAction}
                                style={{ minHeight: 'var(--touch-target-min)' }}
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={handleConfirmAction}
                                className={`btn ${actionType === 'approve' ? 'btn-primary' : 'btn-danger'}`}
                                disabled={isSubmittingAction}
                                style={{
                                    minHeight: 'var(--touch-target-min)',
                                    backgroundColor: actionType === 'reject' ? 'var(--color-danger)' : undefined,
                                    color: '#FFF',
                                }}
                            >
                                {isSubmittingAction ? 'Processing...' : actionType === 'approve' ? 'Confirm Approval' : 'Confirm Rejection'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
