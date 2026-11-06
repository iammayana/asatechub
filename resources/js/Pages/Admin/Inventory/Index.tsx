import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import DataTable, { Column } from '@/Components/DataTable';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';
import InventoryNavigation from '@/Components/Inventory/InventoryNavigation';
import ReceiveStockModal from '@/Components/Inventory/ReceiveStockModal';
import RecordDamageModal from '@/Components/Inventory/RecordDamageModal';

interface CategoryItem {
    id: number;
    name: string;
    slug: string;
}

interface InventoryItem {
    id: number;
    name: string;
    slug: string;
    sku: string;
    category_name: string;
    has_inventory: boolean;
    on_hand: number | null;
    reserved: number | null;
    available: number | null;
    threshold: number;
    stock_health: 'healthy' | 'low_stock' | 'out_of_stock';
    has_reconciliation_warning: boolean;
    reconciliation_note: string | null;
    is_published: boolean;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

interface InventoryIndexProps {
    inventory: PaginatedData<InventoryItem>;
    categories: CategoryItem[];
    summary: {
        total_items: number;
        healthy_items: number;
        low_stock_items: number;
        out_of_stock_items: number;
    };
    filters: {
        search?: string;
        category?: string;
        stock_health?: string;
        sort?: string;
        order?: string;
        per_page?: number;
    };
}

export default function Index({
    inventory,
    categories,
    summary,
    filters,
}: InventoryIndexProps) {
    const { auth } = usePage<{ auth: { is_owner: boolean; is_sales: boolean } }>().props;
    const isOwner = auth?.is_owner ?? false;
    const isSales = auth?.is_sales ?? false;

    const [isReceiveOpen, setIsReceiveOpen] = useState(false);
    const [isDamageOpen, setIsDamageOpen] = useState(false);
    const [selectedModalProductId, setSelectedModalProductId] = useState<number | undefined>(undefined);

    const [search, setSearch] = useState(filters.search || '');
    const [category, setCategory] = useState(filters.category || 'all');
    const [stockHealth, setStockHealth] = useState(filters.stock_health || 'all');
    const [sort, setSort] = useState(filters.sort || 'name');
    const [order, setOrder] = useState(filters.order || 'asc');

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({
            search,
            category: category !== 'all' ? category : undefined,
            stock_health: stockHealth !== 'all' ? stockHealth : undefined,
            sort,
            order,
        });
    };

    const applyFilters = (newFilters: Record<string, any>) => {
        router.get('/admin/inventory', newFilters, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleResetFilters = () => {
        setSearch('');
        setCategory('all');
        setStockHealth('all');
        setSort('name');
        setOrder('asc');
        router.get('/admin/inventory', {}, { preserveState: false });
    };

    const columns: Column<InventoryItem>[] = [
        {
            key: 'product',
            header: 'Product / SKU',
            render: (item) => (
                <div>
                    <div style={{ fontWeight: 'var(--font-weight-semibold)', color: 'var(--color-ink)' }}>
                        {item.name}
                    </div>
                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                        SKU: <span style={{ fontFamily: 'monospace' }}>{item.sku}</span>
                    </div>
                </div>
            ),
        },
        {
            key: 'category',
            header: 'Category',
            render: (item) => (
                <span
                    style={{
                        display: 'inline-block',
                        padding: '2px 8px',
                        fontSize: 'var(--font-size-xs)',
                        borderRadius: 'var(--radius-sm)',
                        backgroundColor: 'var(--color-surface-alt)',
                        border: '1px solid var(--color-border)',
                        color: 'var(--color-ink)',
                    }}
                >
                    {item.category_name}
                </span>
            ),
        },
        {
            key: 'on_hand',
            header: 'On Hand',
            align: 'right',
            render: (item) => (
                <span style={{ fontWeight: 'var(--font-weight-medium)', fontFamily: 'monospace' }}>
                    {item.on_hand !== null ? item.on_hand : '—'}
                </span>
            ),
        },
        {
            key: 'reserved',
            header: 'Reserved',
            align: 'right',
            render: (item) => (
                <span style={{ color: (item.reserved !== null && item.reserved > 0) ? 'var(--color-warning)' : 'var(--color-muted)', fontFamily: 'monospace' }}>
                    {item.reserved !== null ? item.reserved : '—'}
                </span>
            ),
        },
        {
            key: 'available',
            header: 'Available (On Hand - Reserved)',
            align: 'right',
            render: (item) => {
                if (item.available === null) {
                    return <span style={{ color: 'var(--color-muted)' }}>—</span>;
                }
                const isBreached = item.has_reconciliation_warning && item.on_hand !== null && item.reserved !== null && item.on_hand < item.reserved;
                return (
                    <span
                        style={{
                            fontWeight: 'var(--font-weight-bold)',
                            fontFamily: 'monospace',
                            color: item.available <= 0 || isBreached ? 'var(--color-danger)' : item.available <= item.threshold ? 'var(--color-warning)' : 'var(--color-success)',
                        }}
                    >
                        {item.available}
                    </span>
                );
            },
        },
        {
            key: 'threshold',
            header: 'Min Threshold',
            align: 'right',
            render: (item) => (
                <span style={{ color: 'var(--color-muted)', fontFamily: 'monospace' }}>
                    {item.threshold}
                </span>
            ),
        },
        {
            key: 'stock_health',
            header: 'Stock Status',
            render: (item) => {
                if (item.has_reconciliation_warning) {
                    return (
                        <div>
                            <StatusBadge status="out_of_stock" label="Reconciliation Alert" variant="danger" />
                            <div style={{ fontSize: '11px', color: 'var(--color-danger)', marginTop: '2px' }} title={item.reconciliation_note || ''}>
                                {item.reconciliation_note}
                            </div>
                        </div>
                    );
                }
                if (item.stock_health === 'out_of_stock') {
                    return <StatusBadge status="out_of_stock" label="Out of Stock" variant="danger" />;
                }
                if (item.stock_health === 'low_stock') {
                    return <StatusBadge status="low_stock" label="Low Stock Alert" variant="warning" />;
                }
                return <StatusBadge status="healthy" label="Healthy" variant="success" />;
            },
        },
        {
            key: 'actions',
            header: 'Actions',
            align: 'right',
            render: (item) => (
                <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 'var(--space-2)' }}>
                    <button
                        type="button"
                        onClick={() => {
                            setSelectedModalProductId(item.id);
                            setIsReceiveOpen(true);
                        }}
                        className="btn btn-outline"
                        style={{ minHeight: '32px', padding: '0 8px', fontSize: 'var(--font-size-xs)' }}
                    >
                        {isOwner ? '⚡ Stock-In' : '📥 Restock'}
                    </button>
                    {isOwner && (
                        <button
                            type="button"
                            onClick={() => {
                                setSelectedModalProductId(item.id);
                                setIsDamageOpen(true);
                            }}
                            className="btn btn-outline"
                            style={{ minHeight: '32px', padding: '0 8px', fontSize: 'var(--font-size-xs)', color: 'var(--color-danger)' }}
                            title="Record physical damage write-off"
                        >
                            Write-Off
                        </button>
                    )}
                    <Link
                        href={`/admin/inventory/movements?product_id=${item.id}`}
                        className="btn btn-outline"
                        style={{ minHeight: '32px', padding: '0 8px', fontSize: 'var(--font-size-xs)' }}
                        title="View product movements"
                    >
                        Ledger
                    </Link>
                </div>
            ),
        },
    ];

    return (
        <AdminLayout title="Inventory Balances">
            <Head title="Inventory Balances" />

            <AdminPageHeader
                title="Inventory Balances"
                subtitle="Authoritative stock ledger: Available = On Hand - Reserved. Real-time availability tracking."
                breadcrumbs={[{ label: 'Inventory Balances' }]}
                actions={
                    <div style={{ display: 'flex', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                        <button
                            type="button"
                            onClick={() => {
                                setSelectedModalProductId(undefined);
                                setIsReceiveOpen(true);
                            }}
                            className="btn btn-primary"
                            style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                        >
                            {isOwner ? '⚡ Receive Stock' : '📥 Record Incoming Delivery'}
                        </button>
                        {isOwner && (
                            <button
                                type="button"
                                onClick={() => {
                                    setSelectedModalProductId(undefined);
                                    setIsDamageOpen(true);
                                }}
                                className="btn btn-outline"
                                style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)', color: 'var(--color-danger)' }}
                            >
                                ⚠️ Record Damage
                            </button>
                        )}
                        <Link
                            href="/admin/inventory/counts"
                            className="btn btn-outline"
                            style={{ minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                        >
                            📋 Physical Counts
                        </Link>
                    </div>
                }
            />

            <InventoryNavigation />

            {/* Read-Only Informational Notice */}
            <div
                style={{
                    backgroundColor: 'rgba(7, 55, 166, 0.05)',
                    border: '1px solid rgba(7, 55, 166, 0.2)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-3) var(--space-4)',
                    marginBottom: 'var(--space-4)',
                    fontSize: 'var(--font-size-xs)',
                    color: 'var(--color-ink)',
                    display: 'flex',
                    alignItems: 'center',
                    gap: '0.5rem',
                }}
            >
                <span style={{ fontWeight: 'var(--font-weight-bold)', color: 'var(--color-blue)' }}>Notice:</span>
                <span>
                    This ledger displays current live stock balances computed strictly as <code>Available = On Hand − Reserved</code>.
                    Physical stock-in deliveries, receiving inspections, and discrepancy reconciliations are managed under Stage 4.3.
                </span>
            </div>

            {/* Summary Metrics Cards */}
            <section aria-label="Inventory Metrics" className="admin-metrics-grid" style={{ marginBottom: 'var(--space-4)' }}>
                <MetricCard
                    title="Active Products Tracked"
                    value={summary.total_items}
                    description="Total unarchived product catalogue items"
                />
                <MetricCard
                    title="Healthy Stock Items"
                    value={summary.healthy_items}
                    description="Available units exceed minimum threshold"
                />
                <MetricCard
                    title="Low Stock Alerts"
                    value={summary.low_stock_items}
                    description="Available stock at or below minimum threshold"
                />
                <MetricCard
                    title="Out of Stock Items"
                    value={summary.out_of_stock_items}
                    description="Zero units available for customer checkout"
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
                        gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))',
                        gap: 'var(--space-3)',
                        alignItems: 'end',
                    }}
                >
                    {/* Search Field */}
                    <div>
                        <label
                            htmlFor="inv-search"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 'var(--font-weight-medium)',
                                color: 'var(--color-muted)',
                                marginBottom: '4px',
                            }}
                        >
                            Search by Product or SKU
                        </label>
                        <input
                            id="inv-search"
                            type="text"
                            placeholder="Name, SKU, brand..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            style={{
                                width: '100%',
                                padding: '6px 10px',
                                fontSize: 'var(--font-size-sm)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                            }}
                        />
                    </div>

                    {/* Category Filter */}
                    <div>
                        <label
                            htmlFor="inv-category"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 'var(--font-weight-medium)',
                                color: 'var(--color-muted)',
                                marginBottom: '4px',
                            }}
                        >
                            Category
                        </label>
                        <select
                            id="inv-category"
                            value={category}
                            onChange={(e) => setCategory(e.target.value)}
                            style={{
                                width: '100%',
                                padding: '6px 10px',
                                fontSize: 'var(--font-size-sm)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                backgroundColor: 'var(--color-surface)',
                            }}
                        >
                            <option value="all">All Categories</option>
                            {categories.map((cat) => (
                                <option key={cat.id} value={cat.slug}>
                                    {cat.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    {/* Stock Health Filter */}
                    <div>
                        <label
                            htmlFor="inv-health"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 'var(--font-weight-medium)',
                                color: 'var(--color-muted)',
                                marginBottom: '4px',
                            }}
                        >
                            Stock Health
                        </label>
                        <select
                            id="inv-health"
                            value={stockHealth}
                            onChange={(e) => setStockHealth(e.target.value)}
                            style={{
                                width: '100%',
                                padding: '6px 10px',
                                fontSize: 'var(--font-size-sm)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                backgroundColor: 'var(--color-surface)',
                            }}
                        >
                            <option value="all">All Levels</option>
                            <option value="healthy">Healthy Stock</option>
                            <option value="low_stock">Low Stock Alerts</option>
                            <option value="out_of_stock">Out of Stock</option>
                        </select>
                    </div>

                    {/* Sort */}
                    <div>
                        <label
                            htmlFor="inv-sort"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 'var(--font-weight-medium)',
                                color: 'var(--color-muted)',
                                marginBottom: '4px',
                            }}
                        >
                            Sort By
                        </label>
                        <select
                            id="inv-sort"
                            value={`${sort}:${order}`}
                            onChange={(e) => {
                                const [newSort, newOrder] = e.target.value.split(':');
                                setSort(newSort);
                                setOrder(newOrder);
                            }}
                            style={{
                                width: '100%',
                                padding: '6px 10px',
                                fontSize: 'var(--font-size-sm)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                backgroundColor: 'var(--color-surface)',
                            }}
                        >
                            <option value="name:asc">Product Name (A–Z)</option>
                            <option value="name:desc">Product Name (Z–A)</option>
                            <option value="available:asc">Available (Lowest First)</option>
                            <option value="available:desc">Available (Highest First)</option>
                            <option value="on_hand:desc">On Hand (Highest First)</option>
                            <option value="sku:asc">SKU (A–Z)</option>
                        </select>
                    </div>

                    {/* Action Buttons */}
                    <div style={{ display: 'flex', gap: '0.5rem' }}>
                        <button
                            type="submit"
                            style={{
                                padding: '6px 14px',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 'var(--font-weight-semibold)',
                                borderRadius: 'var(--radius-sm)',
                                backgroundColor: 'var(--color-blue)',
                                color: '#FFFFFF',
                                border: 'none',
                                cursor: 'pointer',
                                minHeight: '34px',
                            }}
                        >
                            Filter
                        </button>
                        <button
                            type="button"
                            onClick={handleResetFilters}
                            style={{
                                padding: '6px 12px',
                                fontSize: 'var(--font-size-sm)',
                                borderRadius: 'var(--radius-sm)',
                                backgroundColor: 'transparent',
                                border: '1px solid var(--color-border)',
                                color: 'var(--color-muted)',
                                cursor: 'pointer',
                                minHeight: '34px',
                            }}
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </div>

            {/* Inventory Data Table */}
            <DataTable
                columns={columns}
                data={inventory.data}
                keyExtractor={(item) => item.id}
                caption="Current Inventory Balances"
                emptyMessage="No inventory records match the current filters."
            />

            {/* Pagination */}
            {inventory.last_page > 1 && (
                <div
                    style={{
                        display: 'flex',
                        justifyContent: 'center',
                        alignItems: 'center',
                        gap: '0.25rem',
                        marginTop: 'var(--space-4)',
                    }}
                >
                    {inventory.links.map((link, idx) => {
                        if (!link.url) {
                            return (
                                <span
                                    key={idx}
                                    style={{
                                        padding: '6px 12px',
                                        fontSize: 'var(--font-size-xs)',
                                        color: 'var(--color-muted)',
                                        opacity: 0.5,
                                    }}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            );
                        }

                        return (
                            <Link
                                key={idx}
                                href={link.url}
                                preserveState
                                preserveScroll
                                style={{
                                    padding: '6px 12px',
                                    fontSize: 'var(--font-size-xs)',
                                    borderRadius: 'var(--radius-sm)',
                                    border: '1px solid var(--color-border)',
                                    backgroundColor: link.active ? 'var(--color-blue)' : 'var(--color-surface)',
                                    color: link.active ? '#FFFFFF' : 'var(--color-ink)',
                                    textDecoration: 'none',
                                }}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        );
                    })}
                </div>
            )}

            <ReceiveStockModal
                isOpen={isReceiveOpen}
                onClose={() => {
                    setIsReceiveOpen(false);
                    setSelectedModalProductId(undefined);
                }}
                products={inventory.data}
                selectedProductId={selectedModalProductId}
                isOwner={isOwner}
            />

            {isOwner && (
                <RecordDamageModal
                    isOpen={isDamageOpen}
                    onClose={() => {
                        setIsDamageOpen(false);
                        setSelectedModalProductId(undefined);
                    }}
                    products={inventory.data}
                    selectedProductId={selectedModalProductId}
                />
            )}
        </AdminLayout>
    );
}
