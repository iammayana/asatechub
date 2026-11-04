import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import DataTable, { Column } from '@/Components/DataTable';
import StatusBadge from '@/Components/StatusBadge';

interface CategoryItem {
    id: number;
    name: string;
    slug: string;
}

interface ProductItem {
    id: number;
    name: string;
    slug: string;
    sku: string;
    brand: string;
    model: string;
    condition: string;
    category: {
        id: number;
        name: string;
        slug: string;
    } | null;
    primary_image: {
        id: number;
        image_path: string;
        url?: string;
        alt_text: string;
    } | null;
    is_published: boolean;
    is_draft: boolean;
    is_archived: boolean;
    base_price_kobo: number;
    base_price_formatted: string;
    cost_price_kobo?: number | null;
    cost_price_formatted?: string | null;
    margin_percent?: number | null;
    margin_basis_note?: string;
    stock: {
        has_inventory: boolean;
        on_hand: number | null;
        reserved: number | null;
        available: number | null;
        threshold: number;
        status: 'in_stock' | 'low_stock' | 'out_of_stock';
        has_reconciliation_warning: boolean;
        reconciliation_note: string | null;
    };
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

interface ProductIndexProps {
    products: PaginatedData<ProductItem>;
    categories: CategoryItem[];
    counts: {
        total: number;
        published: number;
        draft: number;
        archived: number;
        low_stock: number;
        out_of_stock: number;
    };
    filters: {
        search?: string;
        category?: string;
        status?: string;
        stock?: string;
        sort?: string;
        order?: string;
        per_page?: number;
    };
    canManageCosts: boolean;
}

export default function Index({
    products,
    categories,
    counts,
    filters,
    canManageCosts,
}: ProductIndexProps) {
    const [search, setSearch] = useState(filters.search || '');
    const [category, setCategory] = useState(filters.category || 'all');
    const [status, setStatus] = useState(filters.status || 'all');
    const [stock, setStock] = useState(filters.stock || 'all');
    const [sort, setSort] = useState(filters.sort || 'created_at');
    const [order, setOrder] = useState(filters.order || 'desc');

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({
            search,
            category: category !== 'all' ? category : undefined,
            status: status !== 'all' ? status : undefined,
            stock: stock !== 'all' ? stock : undefined,
            sort,
            order,
        });
    };

    const applyFilters = (newFilters: Record<string, any>) => {
        router.get('/admin/products', newFilters, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleResetFilters = () => {
        setSearch('');
        setCategory('all');
        setStatus('all');
        setStock('all');
        setSort('created_at');
        setOrder('desc');
        router.get('/admin/products', {}, { preserveState: false });
    };

    // Construct table columns
    const columns: Column<ProductItem>[] = [
        {
            key: 'product',
            header: 'Product Details',
            render: (item) => (
                <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem' }}>
                    <div
                        style={{
                            width: '44px',
                            height: '44px',
                            borderRadius: 'var(--radius-sm)',
                            backgroundColor: 'var(--color-surface-alt)',
                            border: '1px solid var(--color-border)',
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'center',
                            overflow: 'hidden',
                            flexShrink: 0,
                        }}
                    >
                        {item.primary_image ? (
                            <img
                                src={item.primary_image.url || `/storage/${item.primary_image.image_path}`}
                                alt={item.primary_image.alt_text}
                                style={{ width: '100%', height: '100%', objectFit: 'cover' }}
                            />
                        ) : (
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" style={{ opacity: 0.4 }}>
                                <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                                <line x1="8" y1="21" x2="16" y2="21"></line>
                                <line x1="12" y1="17" x2="12" y2="21"></line>
                            </svg>
                        )}
                    </div>
                    <div>
                        <div style={{ fontWeight: 'var(--font-weight-semibold)', color: 'var(--color-ink)' }}>
                            {item.name}
                        </div>
                        <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                            SKU: <span style={{ fontFamily: 'monospace' }}>{item.sku}</span> • {item.brand} {item.model !== '—' ? `(${item.model})` : ''}
                        </div>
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
                    {item.category?.name || 'Uncategorized'}
                </span>
            ),
        },
        {
            key: 'lifecycle',
            header: 'Lifecycle Status',
            render: (item) => {
                if (item.is_archived) {
                    return <StatusBadge status="archived" label="Archived" variant="danger" />;
                }
                if (item.is_published) {
                    return <StatusBadge status="published" label="Published" variant="success" />;
                }
                return <StatusBadge status="draft" label="Draft" variant="muted" />;
            },
        },
        {
            key: 'stock',
            header: 'Inventory Status',
            render: (item) => {
                const stock = item.stock;

                if (stock.has_reconciliation_warning) {
                    return (
                        <div>
                            <StatusBadge status="out_of_stock" label="Reconciliation Alert" variant="danger" />
                            <div style={{ fontSize: '11px', color: 'var(--color-danger)', marginTop: '2px' }} title={stock.reconciliation_note || ''}>
                                {stock.reconciliation_note}
                            </div>
                        </div>
                    );
                }

                if (!stock.has_inventory) {
                    return (
                        <div>
                            <StatusBadge status="out_of_stock" label="Untracked" variant="muted" />
                            <div style={{ fontSize: '11px', color: 'var(--color-muted)', marginTop: '2px' }}>
                                No Inventory Record
                            </div>
                        </div>
                    );
                }

                let badgeVariant: 'success' | 'warning' | 'danger' = 'success';
                let badgeLabel = 'In Stock';

                if (stock.status === 'out_of_stock') {
                    badgeVariant = 'danger';
                    badgeLabel = 'Out of Stock';
                } else if (stock.status === 'low_stock') {
                    badgeVariant = 'warning';
                    badgeLabel = `Low Stock (${stock.available})`;
                } else {
                    badgeLabel = `In Stock (${stock.available})`;
                }

                return (
                    <div>
                        <StatusBadge status={stock.status} label={badgeLabel} variant={badgeVariant} />
                        <div style={{ fontSize: '11px', color: 'var(--color-muted)', marginTop: '2px' }}>
                            On Hand: {stock.on_hand} | Reserved: {stock.reserved}
                        </div>
                    </div>
                );
            },
        },
        {
            key: 'selling_price',
            header: 'Selling Price',
            align: 'right',
            render: (item) => (
                <div style={{ fontWeight: 'var(--font-weight-semibold)', color: 'var(--color-ink)' }}>
                    {item.base_price_formatted}
                </div>
            ),
        },
    ];

    // Conditionally append Cost / Margin column strictly for Owner
    if (canManageCosts) {
        columns.push({
            key: 'cost_price',
            header: 'Cost / Margin (Owner)',
            align: 'right',
            render: (item) => (
                <div style={{ fontSize: 'var(--font-size-sm)' }}>
                    {item.cost_price_formatted ? (
                        <>
                            <div style={{ color: 'var(--color-muted)' }}>{item.cost_price_formatted}</div>
                            {item.margin_percent !== null && (
                                <span
                                    title={item.margin_basis_note || 'Current estimated margin based on list price and unit cost. Not realized historical profit.'}
                                    style={{ fontSize: '11px', color: 'var(--color-success)', fontWeight: 'var(--font-weight-medium)', cursor: 'help' }}
                                >
                                    {item.margin_percent}% est. margin
                                </span>
                            )}
                        </>
                    ) : (
                        <span style={{ color: 'var(--color-muted)' }}>—</span>
                    )}
                </div>
            ),
        });
    }

    // Append Actions column
    columns.push({
        key: 'actions',
        header: 'Actions',
        align: 'right',
        render: (item) => (
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 'var(--space-2)' }}>
                <Link
                    href={`/admin/products/${item.slug}/edit`}
                    style={{
                        fontSize: 'var(--font-size-xs)',
                        padding: '4px 10px',
                        borderRadius: 'var(--radius-sm)',
                        border: '1px solid var(--color-border)',
                        backgroundColor: 'var(--color-surface)',
                        color: 'var(--color-blue)',
                        textDecoration: 'none',
                        fontWeight: 600,
                    }}
                >
                    Edit Wizard
                </Link>
            </div>
        ),
    });

    return (
        <AdminLayout title="Product Catalog">
            <Head title="Product Catalog" />

            <AdminPageHeader
                title="Product Catalog"
                subtitle="Search, filter, and inspect ASATECHUB computer products and ICT equipment."
                breadcrumbs={[{ label: 'Products' }]}
                actions={
                    <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem' }}>
                        <Link
                            href="/admin/products/create"
                            style={{
                                display: 'inline-flex',
                                alignItems: 'center',
                                gap: 'var(--space-1)',
                                padding: 'var(--space-2) var(--space-4)',
                                borderRadius: 'var(--radius-sm)',
                                backgroundColor: 'var(--color-blue)',
                                color: '#FFFFFF',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 700,
                                textDecoration: 'none',
                                minHeight: 'var(--touch-target-min)',
                                boxShadow: '0 1px 3px rgba(0,0,0,0.1)',
                            }}
                        >
                            + Add Product
                        </Link>
                    </div>
                }
            />

            {/* Quick Status Count Chips */}
            <div
                style={{
                    display: 'flex',
                    flexWrap: 'wrap',
                    gap: '0.5rem',
                    marginBottom: 'var(--space-4)',
                }}
            >
                <button
                    type="button"
                    onClick={() => { setStatus('all'); setStock('all'); applyFilters({ search, category, status: undefined, stock: undefined }); }}
                    style={{
                        padding: '4px 10px',
                        borderRadius: 'var(--radius-sm)',
                        border: '1px solid var(--color-border)',
                        background: status === 'all' && stock === 'all' ? 'var(--color-blue)' : 'var(--color-surface)',
                        color: status === 'all' && stock === 'all' ? '#FFFFFF' : 'var(--color-ink)',
                        fontSize: 'var(--font-size-xs)',
                        cursor: 'pointer',
                    }}
                >
                    All Products ({counts.total})
                </button>
                <button
                    type="button"
                    onClick={() => { setStatus('published'); applyFilters({ search, category, status: 'published', stock }); }}
                    style={{
                        padding: '4px 10px',
                        borderRadius: 'var(--radius-sm)',
                        border: '1px solid var(--color-border)',
                        background: status === 'published' ? 'var(--color-blue)' : 'var(--color-surface)',
                        color: status === 'published' ? '#FFFFFF' : 'var(--color-ink)',
                        fontSize: 'var(--font-size-xs)',
                        cursor: 'pointer',
                    }}
                >
                    Published ({counts.published})
                </button>
                <button
                    type="button"
                    onClick={() => { setStatus('draft'); applyFilters({ search, category, status: 'draft', stock }); }}
                    style={{
                        padding: '4px 10px',
                        borderRadius: 'var(--radius-sm)',
                        border: '1px solid var(--color-border)',
                        background: status === 'draft' ? 'var(--color-blue)' : 'var(--color-surface)',
                        color: status === 'draft' ? '#FFFFFF' : 'var(--color-ink)',
                        fontSize: 'var(--font-size-xs)',
                        cursor: 'pointer',
                    }}
                >
                    Drafts ({counts.draft})
                </button>
                <button
                    type="button"
                    onClick={() => { setStock('low_stock'); applyFilters({ search, category, status, stock: 'low_stock' }); }}
                    style={{
                        padding: '4px 10px',
                        borderRadius: 'var(--radius-sm)',
                        border: '1px solid var(--color-border)',
                        background: stock === 'low_stock' ? 'var(--color-warning)' : 'var(--color-surface)',
                        color: stock === 'low_stock' ? '#FFFFFF' : 'var(--color-ink)',
                        fontSize: 'var(--font-size-xs)',
                        cursor: 'pointer',
                    }}
                >
                    Low Stock Alerts ({counts.low_stock})
                </button>
                <button
                    type="button"
                    onClick={() => { setStock('out_of_stock'); applyFilters({ search, category, status, stock: 'out_of_stock' }); }}
                    style={{
                        padding: '4px 10px',
                        borderRadius: 'var(--radius-sm)',
                        border: '1px solid var(--color-border)',
                        background: stock === 'out_of_stock' ? 'var(--color-danger)' : 'var(--color-surface)',
                        color: stock === 'out_of_stock' ? '#FFFFFF' : 'var(--color-ink)',
                        fontSize: 'var(--font-size-xs)',
                        cursor: 'pointer',
                    }}
                >
                    Out of Stock ({counts.out_of_stock})
                </button>
            </div>

            {/* Filter & Search Toolbar */}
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
                    {/* Search Field */}
                    <div>
                        <label
                            htmlFor="catalog-search"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 'var(--font-weight-medium)',
                                color: 'var(--color-muted)',
                                marginBottom: '4px',
                            }}
                        >
                            Search Products
                        </label>
                        <input
                            id="catalog-search"
                            type="text"
                            placeholder="Name, SKU, brand, model..."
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
                            htmlFor="catalog-category"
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
                            id="catalog-category"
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

                    {/* Lifecycle Status Filter */}
                    <div>
                        <label
                            htmlFor="catalog-status"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 'var(--font-weight-medium)',
                                color: 'var(--color-muted)',
                                marginBottom: '4px',
                            }}
                        >
                            Lifecycle
                        </label>
                        <select
                            id="catalog-status"
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                            style={{
                                width: '100%',
                                padding: '6px 10px',
                                fontSize: 'var(--font-size-sm)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                backgroundColor: 'var(--color-surface)',
                            }}
                        >
                            <option value="all">All Statuses</option>
                            <option value="published">Published</option>
                            <option value="draft">Draft</option>
                            <option value="archived">Archived</option>
                        </select>
                    </div>

                    {/* Stock Status Filter */}
                    <div>
                        <label
                            htmlFor="catalog-stock"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 'var(--font-weight-medium)',
                                color: 'var(--color-muted)',
                                marginBottom: '4px',
                            }}
                        >
                            Stock Availability
                        </label>
                        <select
                            id="catalog-stock"
                            value={stock}
                            onChange={(e) => setStock(e.target.value)}
                            style={{
                                width: '100%',
                                padding: '6px 10px',
                                fontSize: 'var(--font-size-sm)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                backgroundColor: 'var(--color-surface)',
                            }}
                        >
                            <option value="all">All Stock Levels</option>
                            <option value="in_stock">In Stock</option>
                            <option value="low_stock">Low Stock (≤ Threshold)</option>
                            <option value="out_of_stock">Out of Stock (0 Units)</option>
                        </select>
                    </div>

                    {/* Sorting */}
                    <div>
                        <label
                            htmlFor="catalog-sort"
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
                            id="catalog-sort"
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
                            <option value="created_at:desc">Newest First</option>
                            <option value="created_at:asc">Oldest First</option>
                            <option value="base_price_kobo:desc">Price: High to Low</option>
                            <option value="base_price_kobo:asc">Price: Low to High</option>
                            <option value="name:asc">Name: A to Z</option>
                            <option value="name:desc">Name: Z to A</option>
                            <option value="sku:asc">SKU: A to Z</option>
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

            {/* Results Count Banner */}
            <div
                style={{
                    display: 'flex',
                    justifyContent: 'space-between',
                    alignItems: 'center',
                    marginBottom: 'var(--space-2)',
                    fontSize: 'var(--font-size-xs)',
                    color: 'var(--color-muted)',
                }}
            >
                <span>
                    Showing {products.from || 0}–{products.to || 0} of {products.total} products
                </span>
                <span>Page {products.current_page} of {products.last_page}</span>
            </div>

            {/* Product Data Table */}
            <DataTable
                columns={columns}
                data={products.data}
                keyExtractor={(item) => item.id}
                caption="Product Catalog List"
                emptyMessage="No products match the selected filters."
            />

            {/* Server-Side Pagination */}
            {products.last_page > 1 && (
                <div
                    style={{
                        display: 'flex',
                        justifyContent: 'center',
                        alignItems: 'center',
                        gap: '0.25rem',
                        marginTop: 'var(--space-4)',
                    }}
                >
                    {products.links.map((link, idx) => {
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
        </AdminLayout>
    );
}
