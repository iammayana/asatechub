import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';

interface SalesReport {
    has_data: boolean;
    period: { start_date: string; end_date: string; timezone: string };
    summary: {
        paid_orders_count: number;
        gross_paid_sales_kobo: number;
        refund_status: 'reconciled' | 'unreconciled';
        refund_deductions_kobo: number | null;
        net_sales_kobo: number | null;
        unreconciled_refund_orders_count: number;
    };
    categories: Array<{
        category_id: number;
        category_name: string;
        category_slug: string;
        items_sold: number;
        total_revenue_kobo: number;
    }>;
    message: string | null;
}

interface OrdersReport {
    has_data: boolean;
    total_orders: number;
    payment_status_breakdown: Record<string, number>;
    fulfilment_status_breakdown: Record<string, number>;
    fulfilment_type_breakdown: { delivery: number; collection: number };
    delayed_orders_count: number;
    message: string | null;
}

interface PaymentsReport {
    has_data: boolean;
    order_payments: {
        verified_transfers_count: number;
        verified_transfers_total_kobo: number;
        rejected_transfers_count: number;
        rejections_by_reason: Record<string, number>;
        staff_breakdown: Array<{
            staff_id: number;
            staff_name: string;
            approved_count: number;
            approved_amount_kobo: number;
            rejected_count: number;
        }>;
    };
    service_payments: {
        status: string;
        verified_count: number;
        verified_amount_kobo: number;
    };
    message: string | null;
}

interface LowStockReport {
    has_data: boolean;
    total_low_stock_count: number;
    items: Array<{
        product_id: number;
        name: string;
        sku: string;
        on_hand: number;
        reserved: number;
        available: number;
        threshold: number;
        status_badge: string;
        selling_price_kobo: number;
        cost_price_kobo?: number | null;
    }>;
    message: string | null;
}

interface CostMarginReport {
    has_data: boolean;
    summary: {
        cost_basis_status: 'complete' | 'incomplete' | 'not_applicable';
        unrecorded_cost_products_count: number;
        total_revenue_kobo: number;
        total_cost_kobo: number;
        gross_profit_kobo: number;
        overall_margin_percent: number | null;
        notes: string;
    };
    products: Array<{
        product_id: number;
        name: string;
        sku: string;
        cost_basis_status: 'recorded' | 'unrecorded';
        units_sold: number;
        revenue_kobo: number;
        unit_cost_kobo: number | null;
        total_cost_kobo: number | null;
        gross_profit_kobo: number | null;
        margin_percent: number | null;
    }>;
    message: string | null;
}

interface ReportsIndexProps {
    salesReport: SalesReport;
    ordersReport: OrdersReport;
    paymentsReport: PaymentsReport;
    lowStockReport: LowStockReport;
    costMarginReport: CostMarginReport | null;
    period: { start_date: string; end_date: string; timezone: string };
    isOwner: boolean;
}

export default function ReportsIndex({
    salesReport,
    ordersReport,
    paymentsReport,
    lowStockReport,
    costMarginReport,
    period,
    isOwner,
}: ReportsIndexProps) {
    const [activeTab, setActiveTab] = useState<'sales' | 'orders' | 'payments' | 'inventory' | 'margin'>('sales');
    const [startDate, setStartDate] = useState(period.start_date);
    const [endDate, setEndDate] = useState(period.end_date);

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/admin/reports', {
            start_date: startDate,
            end_date: endDate,
        }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handlePreset = (type: 'this_month' | 'last_month' | 'today' | 'all_time') => {
        const now = new Date();
        let s = '';
        let e = '';

        if (type === 'this_month') {
            const first = new Date(now.getFullYear(), now.getMonth(), 1);
            s = first.toISOString().split('T')[0];
            e = now.toISOString().split('T')[0];
        } else if (type === 'last_month') {
            const first = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            const last = new Date(now.getFullYear(), now.getMonth(), 0);
            s = first.toISOString().split('T')[0];
            e = last.toISOString().split('T')[0];
        } else if (type === 'today') {
            s = now.toISOString().split('T')[0];
            e = now.toISOString().split('T')[0];
        } else if (type === 'all_time') {
            s = '2026-01-01';
            e = now.toISOString().split('T')[0];
        }

        setStartDate(s);
        setEndDate(e);
        router.get('/admin/reports', { start_date: s, end_date: e }, { preserveState: false });
    };

    const buildExportUrl = (format: 'xlsx' | 'pdf') => {
        const params = new URLSearchParams();
        if (startDate) params.append('start_date', startDate);
        if (endDate) params.append('end_date', endDate);
        const qs = params.toString();

        return `/admin/reports/export/operational/${format}${qs ? `?${qs}` : ''}`;
    };

    const formatNaira = (kobo: number | null) => {
        if (kobo === null) return 'Unreconciled';
        return '₦' + (kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    return (
        <AdminLayout title="Reports & Analytics">
            <Head title="Reports & Analytics — ASATECHUB" />

            <AdminPageHeader
                title="Operational Reports & Analytics"
                subtitle="Verified transaction volumes, category performance, and role-safe accounting metrics."
                badge={
                    <StatusBadge
                        status={isOwner ? 'owner' : 'sales'}
                        variant={isOwner ? 'success' : 'info'}
                        label={isOwner ? 'Owner Confidential View' : 'Sales Operational Scope'}
                    />
                }
                actions={
                    <div style={{ display: 'flex', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                        <a
                            href={buildExportUrl('xlsx')}
                            className="btn btn-outline"
                            download
                            style={{ display: 'inline-flex', alignItems: 'center', gap: 'var(--space-2)', fontSize: 'var(--font-size-sm)' }}
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="8" y1="13" x2="16" y2="13"></line>
                                <line x1="8" y1="17" x2="16" y2="17"></line>
                                <polyline points="10 9 9 9 8 9"></polyline>
                            </svg>
                            <span>Export Excel (.xlsx)</span>
                        </a>
                        <a
                            href={buildExportUrl('pdf')}
                            className="btn btn-primary"
                            download
                            style={{ display: 'inline-flex', alignItems: 'center', gap: 'var(--space-2)', fontSize: 'var(--font-size-sm)' }}
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="16" y1="13" x2="8" y2="13"></line>
                                <line x1="16" y1="17" x2="8" y2="17"></line>
                                <polyline points="10 9 9 9 8 9"></polyline>
                            </svg>
                            <span>Export PDF (.pdf)</span>
                        </a>
                    </div>
                }
            />

            {/* Date Range Selector Toolbar */}
            <div className="card" style={{ marginBottom: 'var(--space-5)', padding: 'var(--space-4)' }}>
                <form onSubmit={handleFilterSubmit}>
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: 'var(--space-3)', alignItems: 'center', justifyContent: 'space-between' }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                            <span style={{ fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-muted)', textTransform: 'uppercase' }}>
                                Presets:
                            </span>
                            <button
                                type="button"
                                className="btn btn-outline"
                                onClick={() => handlePreset('this_month')}
                                style={{ minHeight: '32px', padding: '2px 10px', fontSize: 'var(--font-size-xs)' }}
                            >
                                This Month
                            </button>
                            <button
                                type="button"
                                className="btn btn-outline"
                                onClick={() => handlePreset('last_month')}
                                style={{ minHeight: '32px', padding: '2px 10px', fontSize: 'var(--font-size-xs)' }}
                            >
                                Last Month
                            </button>
                            <button
                                type="button"
                                className="btn btn-outline"
                                onClick={() => handlePreset('today')}
                                style={{ minHeight: '32px', padding: '2px 10px', fontSize: 'var(--font-size-xs)' }}
                            >
                                Today
                            </button>
                            <button
                                type="button"
                                className="btn btn-outline"
                                onClick={() => handlePreset('all_time')}
                                style={{ minHeight: '32px', padding: '2px 10px', fontSize: 'var(--font-size-xs)' }}
                            >
                                All Time
                            </button>
                        </div>

                        <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)', flexWrap: 'wrap' }}>
                            <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                                <label style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', margin: 0 }}>From:</label>
                                <input
                                    type="date"
                                    className="form-control"
                                    value={startDate}
                                    onChange={(e) => setStartDate(e.target.value)}
                                    style={{ minHeight: '34px', fontSize: 'var(--font-size-xs)', width: '140px' }}
                                />
                            </div>
                            <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                                <label style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', margin: 0 }}>To:</label>
                                <input
                                    type="date"
                                    className="form-control"
                                    value={endDate}
                                    onChange={(e) => setEndDate(e.target.value)}
                                    style={{ minHeight: '34px', fontSize: 'var(--font-size-xs)', width: '140px' }}
                                />
                            </div>
                            <button
                                type="submit"
                                className="btn btn-primary"
                                style={{ minHeight: '34px', padding: '2px 12px', fontSize: 'var(--font-size-xs)' }}
                            >
                                Apply
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            {/* KPI Summary Cards */}
            <div className="grid-metrics" style={{ marginBottom: 'var(--space-6)' }}>
                <MetricCard
                    title="Paid Orders"
                    value={salesReport.summary.paid_orders_count}
                    description={`Reporting period: ${startDate} to ${endDate}`}
                    icon={
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                            <line x1="8" y1="21" x2="16" y2="21"></line>
                            <line x1="12" y1="17" x2="12" y2="21"></line>
                        </svg>
                    }
                />
                <MetricCard
                    title="Gross Paid Sales"
                    value={formatNaira(salesReport.summary.gross_paid_sales_kobo)}
                    description="Total settled order transaction value"
                    accent="blue"
                    icon={
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <line x1="12" y1="1" x2="12" y2="23"></line>
                            <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                        </svg>
                    }
                />
                <MetricCard
                    title="Net Paid Sales"
                    value={formatNaira(salesReport.summary.net_sales_kobo)}
                    description={salesReport.summary.refund_status === 'unreconciled' ? 'Unreconciled: refunds pending manual audit' : 'Settled net revenue'}
                    accent={salesReport.summary.refund_status === 'unreconciled' ? 'warning' : 'cyan'}
                    icon={
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    }
                />
                <MetricCard
                    title="Low Stock Items"
                    value={lowStockReport.total_low_stock_count}
                    description="Available stock at or below threshold"
                    accent={lowStockReport.total_low_stock_count > 0 ? 'warning' : 'blue'}
                    icon={
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                            <line x1="12" y1="9" x2="12" y2="13"></line>
                            <line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                    }
                />
            </div>

            {/* Tab Navigation */}
            <div style={{ display: 'flex', gap: 'var(--space-2)', borderBottom: '1px solid var(--color-border)', marginBottom: 'var(--space-5)', overflowX: 'auto' }}>
                <button
                    type="button"
                    onClick={() => setActiveTab('sales')}
                    style={{
                        padding: 'var(--space-3) var(--space-4)',
                        fontWeight: activeTab === 'sales' ? 700 : 500,
                        color: activeTab === 'sales' ? 'var(--color-blue)' : 'var(--color-muted)',
                        borderBottom: activeTab === 'sales' ? '2px solid var(--color-blue)' : '2px solid transparent',
                        background: 'transparent',
                        borderTop: 'none',
                        borderLeft: 'none',
                        borderRight: 'none',
                        cursor: 'pointer',
                        fontSize: 'var(--font-size-sm)',
                        whiteSpace: 'nowrap',
                    }}
                >
                    Sales by Category
                </button>
                <button
                    type="button"
                    onClick={() => setActiveTab('orders')}
                    style={{
                        padding: 'var(--space-3) var(--space-4)',
                        fontWeight: activeTab === 'orders' ? 700 : 500,
                        color: activeTab === 'orders' ? 'var(--color-blue)' : 'var(--color-muted)',
                        borderBottom: activeTab === 'orders' ? '2px solid var(--color-blue)' : '2px solid transparent',
                        background: 'transparent',
                        borderTop: 'none',
                        borderLeft: 'none',
                        borderRight: 'none',
                        cursor: 'pointer',
                        fontSize: 'var(--font-size-sm)',
                        whiteSpace: 'nowrap',
                    }}
                >
                    Orders & Fulfilment
                </button>
                <button
                    type="button"
                    onClick={() => setActiveTab('payments')}
                    style={{
                        padding: 'var(--space-3) var(--space-4)',
                        fontWeight: activeTab === 'payments' ? 700 : 500,
                        color: activeTab === 'payments' ? 'var(--color-blue)' : 'var(--color-muted)',
                        borderBottom: activeTab === 'payments' ? '2px solid var(--color-blue)' : '2px solid transparent',
                        background: 'transparent',
                        borderTop: 'none',
                        borderLeft: 'none',
                        borderRight: 'none',
                        cursor: 'pointer',
                        fontSize: 'var(--font-size-sm)',
                        whiteSpace: 'nowrap',
                    }}
                >
                    Payment Verifications
                </button>
                <button
                    type="button"
                    onClick={() => setActiveTab('inventory')}
                    style={{
                        padding: 'var(--space-3) var(--space-4)',
                        fontWeight: activeTab === 'inventory' ? 700 : 500,
                        color: activeTab === 'inventory' ? 'var(--color-blue)' : 'var(--color-muted)',
                        borderBottom: activeTab === 'inventory' ? '2px solid var(--color-blue)' : '2px solid transparent',
                        background: 'transparent',
                        borderTop: 'none',
                        borderLeft: 'none',
                        borderRight: 'none',
                        cursor: 'pointer',
                        fontSize: 'var(--font-size-sm)',
                        whiteSpace: 'nowrap',
                    }}
                >
                    Low Stock & Availability
                </button>

                {isOwner && costMarginReport && (
                    <button
                        type="button"
                        onClick={() => setActiveTab('margin')}
                        style={{
                            padding: 'var(--space-3) var(--space-4)',
                            fontWeight: activeTab === 'margin' ? 700 : 500,
                            color: activeTab === 'margin' ? '#00C8F8' : '#64748B',
                            borderBottom: activeTab === 'margin' ? '2px solid #00C8F8' : '2px solid transparent',
                            background: 'transparent',
                            borderTop: 'none',
                            borderLeft: 'none',
                            borderRight: 'none',
                            cursor: 'pointer',
                            fontSize: 'var(--font-size-sm)',
                            whiteSpace: 'nowrap',
                            display: 'flex',
                            alignItems: 'center',
                            gap: 'var(--space-2)',
                        }}
                    >
                        <span>Cost & Margins</span>
                        <span style={{ fontSize: '10px', background: '#050B50', color: '#00C8F8', padding: '1px 5px', borderRadius: '4px', textTransform: 'uppercase', fontWeight: 700 }}>
                            Owner Only
                        </span>
                    </button>
                )}
            </div>

            {/* TAB 1: SALES BY CATEGORY */}
            {activeTab === 'sales' && (
                <div>
                    {/* DEC-P2-11 Disclosure Banner */}
                    <div className="card" style={{ backgroundColor: '#F0F9FF', borderLeft: '4px solid #00C8F8', marginBottom: 'var(--space-5)', padding: 'var(--space-3) var(--space-4)' }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-3)' }}>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#0369A1" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="16" x2="12" y2="12"></line>
                                <line x1="12" y1="8" x2="12.01" y2="8"></line>
                            </svg>
                            <div style={{ fontSize: 'var(--font-size-xs)', color: '#0369A1' }}>
                                <strong>Category Attribution Policy:</strong> Sales are grouped by each product&apos;s current category. Historical category changes are not preserved in this report. Unassigned products appear under Uncategorized.
                            </div>
                        </div>
                    </div>

                    <div className="card" style={{ padding: 0, overflow: 'hidden' }}>
                        <div className="table-responsive">
                            <table className="table" style={{ margin: 0 }}>
                                <thead>
                                    <tr>
                                        <th>Category Name</th>
                                        <th>Slug</th>
                                        <th style={{ textAlign: 'center' }}>Items Sold</th>
                                        <th style={{ textAlign: 'right' }}>Total Revenue</th>
                                        <th style={{ width: '25%' }}>Share of Sales</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {salesReport.categories.length === 0 ? (
                                        <tr>
                                            <td colSpan={5} style={{ textAlign: 'center', padding: 'var(--space-6)', color: 'var(--color-muted)' }}>
                                                No paid sales recorded in this period.
                                            </td>
                                        </tr>
                                    ) : (
                                        salesReport.categories.map((cat) => {
                                            const totalSales = salesReport.summary.gross_paid_sales_kobo || 1;
                                            const pct = Math.round((cat.total_revenue_kobo / totalSales) * 100);

                                            return (
                                                <tr key={cat.category_id}>
                                                    <td style={{ fontWeight: 600, color: 'var(--color-navy)' }}>
                                                        {cat.category_name}
                                                    </td>
                                                    <td>
                                                        <code>{cat.category_slug}</code>
                                                    </td>
                                                    <td style={{ textAlign: 'center' }}>
                                                        {cat.items_sold.toLocaleString()}
                                                    </td>
                                                    <td style={{ textAlign: 'right', fontWeight: 600 }}>
                                                        {formatNaira(cat.total_revenue_kobo)}
                                                    </td>
                                                    <td>
                                                        <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                                                            <div style={{ flex: 1, height: '8px', backgroundColor: '#E2E8F0', borderRadius: '4px', overflow: 'hidden' }}>
                                                                <div style={{ width: `${pct}%`, height: '100%', backgroundColor: 'var(--color-blue)', borderRadius: '4px' }} />
                                                            </div>
                                                            <span style={{ fontSize: '11px', color: 'var(--color-muted)', width: '32px', textAlign: 'right' }}>
                                                                {pct}%
                                                            </span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}

            {/* TAB 2: ORDERS & FULFILMENT */}
            {activeTab === 'orders' && (
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: 'var(--space-5)' }}>
                    <div className="card" style={{ padding: 'var(--space-4)' }}>
                        <h3 style={{ fontSize: 'var(--font-size-base)', fontWeight: 700, color: 'var(--color-navy)', marginBottom: 'var(--space-3)' }}>
                            Orders by Payment Status
                        </h3>
                        <table className="table" style={{ margin: 0, fontSize: 'var(--font-size-xs)' }}>
                            <tbody>
                                {Object.entries(ordersReport.payment_status_breakdown).map(([st, cnt]) => (
                                    <tr key={st}>
                                        <td style={{ textTransform: 'capitalize', fontWeight: 500 }}>
                                            {st.replace('_', ' ')}
                                        </td>
                                        <td style={{ textAlign: 'right', fontWeight: 700 }}>
                                            {cnt}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="card" style={{ padding: 'var(--space-4)' }}>
                        <h3 style={{ fontSize: 'var(--font-size-base)', fontWeight: 700, color: 'var(--color-navy)', marginBottom: 'var(--space-3)' }}>
                            Fulfilment Stages & Logistics
                        </h3>
                        <table className="table" style={{ margin: 0, fontSize: 'var(--font-size-xs)' }}>
                            <tbody>
                                <tr>
                                    <td>Delivery Fulfilment</td>
                                    <td style={{ textAlign: 'right', fontWeight: 700 }}>{ordersReport.fulfilment_type_breakdown.delivery}</td>
                                </tr>
                                <tr>
                                    <td>Collection Fulfilment</td>
                                    <td style={{ textAlign: 'right', fontWeight: 700 }}>{ordersReport.fulfilment_type_breakdown.collection}</td>
                                </tr>
                                <tr>
                                    <td style={{ color: ordersReport.delayed_orders_count > 0 ? 'var(--color-danger)' : 'inherit' }}>
                                        Delayed Orders Flagged
                                    </td>
                                    <td style={{ textAlign: 'right', fontWeight: 700, color: ordersReport.delayed_orders_count > 0 ? 'var(--color-danger)' : 'inherit' }}>
                                        {ordersReport.delayed_orders_count}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* TAB 3: PAYMENT VERIFICATIONS */}
            {activeTab === 'payments' && (
                <div>
                    {/* Separate Ledger Notice */}
                    <div className="card" style={{ backgroundColor: '#F8FAFC', borderLeft: '4px solid var(--color-blue)', marginBottom: 'var(--space-5)', padding: 'var(--space-3) var(--space-4)' }}>
                        <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                            <strong>Ledger Separation Invariant (AGENTS.md §5):</strong> Product order payments only. Future service repair payments will be tracked on a separate ledger.
                        </div>
                    </div>

                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(300px, 1fr))', gap: 'var(--space-5)', marginBottom: 'var(--space-5)' }}>
                        <div className="card" style={{ padding: 'var(--space-4)' }}>
                            <h3 style={{ fontSize: 'var(--font-size-base)', fontWeight: 700, color: 'var(--color-navy)', marginBottom: 'var(--space-3)' }}>
                                Verification Summary
                            </h3>
                            <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-2)', fontSize: 'var(--font-size-sm)' }}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', padding: 'var(--space-2) 0', borderBottom: '1px solid var(--color-border)' }}>
                                    <span>Approved Bank Transfers:</span>
                                    <strong style={{ color: 'var(--color-success)' }}>{paymentsReport.order_payments.verified_transfers_count}</strong>
                                </div>
                                <div style={{ display: 'flex', justifyContent: 'space-between', padding: 'var(--space-2) 0', borderBottom: '1px solid var(--color-border)' }}>
                                    <span>Total Verified Value:</span>
                                    <strong>{formatNaira(paymentsReport.order_payments.verified_transfers_total_kobo)}</strong>
                                </div>
                                <div style={{ display: 'flex', justifyContent: 'space-between', padding: 'var(--space-2) 0' }}>
                                    <span>Rejected Transfers:</span>
                                    <strong style={{ color: 'var(--color-danger)' }}>{paymentsReport.order_payments.rejected_transfers_count}</strong>
                                </div>
                            </div>
                        </div>

                        <div className="card" style={{ padding: 'var(--space-4)' }}>
                            <h3 style={{ fontSize: 'var(--font-size-base)', fontWeight: 700, color: 'var(--color-navy)', marginBottom: 'var(--space-3)' }}>
                                Rejections Breakdown
                            </h3>
                            <table className="table" style={{ margin: 0, fontSize: 'var(--font-size-xs)' }}>
                                <tbody>
                                    {Object.entries(paymentsReport.order_payments.rejections_by_reason).map(([reason, count]) => (
                                        <tr key={reason}>
                                            <td style={{ textTransform: 'capitalize' }}>{reason.replace(/_/g, ' ')}</td>
                                            <td style={{ textAlign: 'right', fontWeight: 700 }}>{count}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {isOwner && paymentsReport.order_payments.staff_breakdown.length > 0 && (
                        <div className="card" style={{ padding: 0, overflow: 'hidden' }}>
                            <div style={{ padding: 'var(--space-3) var(--space-4)', backgroundColor: 'var(--color-surface-alt)', borderBottom: '1px solid var(--color-border)' }}>
                                <strong style={{ fontSize: 'var(--font-size-xs)', textTransform: 'uppercase', color: 'var(--color-navy)' }}>
                                    Staff Verification Performance (Owner Only)
                                </strong>
                            </div>
                            <div className="table-responsive">
                                <table className="table" style={{ margin: 0 }}>
                                    <thead>
                                        <tr>
                                            <th>Staff Member</th>
                                            <th style={{ textAlign: 'center' }}>Approved</th>
                                            <th style={{ textAlign: 'right' }}>Approved Amount</th>
                                            <th style={{ textAlign: 'center' }}>Rejected</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {paymentsReport.order_payments.staff_breakdown.map((sb) => (
                                            <tr key={sb.staff_id}>
                                                <td style={{ fontWeight: 600 }}>{sb.staff_name}</td>
                                                <td style={{ textAlign: 'center' }}>{sb.approved_count}</td>
                                                <td style={{ textAlign: 'right', fontWeight: 600 }}>{formatNaira(sb.approved_amount_kobo)}</td>
                                                <td style={{ textAlign: 'center' }}>{sb.rejected_count}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </div>
            )}

            {/* TAB 4: LOW STOCK & AVAILABILITY */}
            {activeTab === 'inventory' && (
                <div className="card" style={{ padding: 0, overflow: 'hidden' }}>
                    <div className="table-responsive">
                        <table className="table" style={{ margin: 0 }}>
                            <thead>
                                <tr>
                                    <th>SKU</th>
                                    <th>Product Name</th>
                                    <th style={{ textAlign: 'center' }}>On Hand</th>
                                    <th style={{ textAlign: 'center' }}>Reserved</th>
                                    <th style={{ textAlign: 'center' }}>Available</th>
                                    <th style={{ textAlign: 'center' }}>Threshold</th>
                                    <th style={{ textAlign: 'right' }}>Selling Price</th>
                                    {isOwner && <th style={{ textAlign: 'right' }}>Cost Price (Owner)</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {lowStockReport.items.length === 0 ? (
                                    <tr>
                                        <td colSpan={isOwner ? 8 : 7} style={{ textAlign: 'center', padding: 'var(--space-6)', color: 'var(--color-muted)' }}>
                                            No low stock products currently detected.
                                        </td>
                                    </tr>
                                ) : (
                                    lowStockReport.items.map((item) => (
                                        <tr key={item.product_id}>
                                            <td><code>{item.sku}</code></td>
                                            <td style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{item.name}</td>
                                            <td style={{ textAlign: 'center' }}>{item.on_hand}</td>
                                            <td style={{ textAlign: 'center' }}>{item.reserved}</td>
                                            <td style={{ textAlign: 'center', fontWeight: 700, color: item.available <= 0 ? 'var(--color-danger)' : 'inherit' }}>
                                                {item.available}
                                            </td>
                                            <td style={{ textAlign: 'center' }}>{item.threshold}</td>
                                            <td style={{ textAlign: 'right' }}>{formatNaira(item.selling_price_kobo)}</td>
                                            {isOwner && (
                                                <td style={{ textAlign: 'right' }}>
                                                    {item.cost_price_kobo !== undefined && item.cost_price_kobo !== null
                                                        ? formatNaira(item.cost_price_kobo)
                                                        : <span style={{ color: 'var(--color-muted)', fontStyle: 'italic' }}>Unrecorded</span>}
                                                </td>
                                            )}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* TAB 5: OWNER COST & MARGIN */}
            {isOwner && costMarginReport && activeTab === 'margin' && (
                <div>
                    {/* Cost Basis Methodology Disclosure */}
                    <div className="card" style={{ backgroundColor: '#FEF3C7', borderLeft: '4px solid #B45309', marginBottom: 'var(--space-5)', padding: 'var(--space-3) var(--space-4)' }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-3)' }}>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#92400E" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
                                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                                <line x1="12" y1="9" x2="12" y2="13"></line>
                                <line x1="12" y1="17" x2="12.01" y2="17"></line>
                            </svg>
                            <div style={{ fontSize: 'var(--font-size-xs)', color: '#92400E' }}>
                                <strong>Cost Basis Methodology & Limitations:</strong> Estimated gross profit and margin calculations use current catalog cost prices. Historical acquisition cost at the time of sale is not preserved in the current schema. Products without a recorded cost price are marked unrecorded rather than assuming 0 cost.
                                {costMarginReport.summary.cost_basis_status === 'incomplete' && (
                                    <div style={{ marginTop: '4px', fontWeight: 600 }}>
                                        Notice: {costMarginReport.summary.unrecorded_cost_products_count} sold product(s) lack a verified cost price. Unrecorded products are excluded from margin calculations rather than fabricating a zero cost.
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>

                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 'var(--space-4)', marginBottom: 'var(--space-5)' }}>
                        <div className="card" style={{ padding: 'var(--space-3)' }}>
                            <div style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>Total Revenue</div>
                            <div style={{ fontSize: 'var(--font-size-lg)', fontWeight: 700, color: 'var(--color-navy)' }}>
                                {formatNaira(costMarginReport.summary.total_revenue_kobo)}
                            </div>
                        </div>
                        <div className="card" style={{ padding: 'var(--space-3)' }}>
                            <div style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>Total Recorded Cost</div>
                            <div style={{ fontSize: 'var(--font-size-lg)', fontWeight: 700, color: 'var(--color-ink)' }}>
                                {formatNaira(costMarginReport.summary.total_cost_kobo)}
                            </div>
                        </div>
                        <div className="card" style={{ padding: 'var(--space-3)' }}>
                            <div style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>Estimated Gross Profit</div>
                            <div style={{ fontSize: 'var(--font-size-lg)', fontWeight: 700, color: 'var(--color-success)' }}>
                                {formatNaira(costMarginReport.summary.gross_profit_kobo)}
                            </div>
                        </div>
                        <div className="card" style={{ padding: 'var(--space-3)' }}>
                            <div style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>Overall Estimated Margin %</div>
                            <div style={{ fontSize: 'var(--font-size-lg)', fontWeight: 700, color: '#0737A6' }}>
                                {costMarginReport.summary.overall_margin_percent !== null
                                    ? `${costMarginReport.summary.overall_margin_percent.toFixed(2)}%`
                                    : 'Incomplete'}
                            </div>
                        </div>
                    </div>

                    <div className="card" style={{ padding: 0, overflow: 'hidden' }}>
                        <div className="table-responsive">
                            <table className="table" style={{ margin: 0 }}>
                                <thead>
                                    <tr>
                                        <th>SKU</th>
                                        <th>Product Name</th>
                                        <th style={{ textAlign: 'center' }}>Units Sold</th>
                                        <th style={{ textAlign: 'right' }}>Revenue</th>
                                        <th style={{ textAlign: 'right' }}>Unit Cost</th>
                                        <th style={{ textAlign: 'right' }}>Total Cost</th>
                                        <th style={{ textAlign: 'right' }}>Est. Gross Profit</th>
                                        <th style={{ textAlign: 'right' }}>Est. Margin %</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {costMarginReport.products.map((prod) => (
                                        <tr key={prod.product_id}>
                                            <td><code>{prod.sku}</code></td>
                                            <td style={{ fontWeight: 600 }}>{prod.name}</td>
                                            <td style={{ textAlign: 'center' }}>{prod.units_sold}</td>
                                            <td style={{ textAlign: 'right' }}>{formatNaira(prod.revenue_kobo)}</td>
                                            <td style={{ textAlign: 'right' }}>
                                                {prod.unit_cost_kobo !== null ? formatNaira(prod.unit_cost_kobo) : <span style={{ color: 'var(--color-muted)', fontStyle: 'italic' }}>Unrecorded</span>}
                                            </td>
                                            <td style={{ textAlign: 'right' }}>
                                                {prod.total_cost_kobo !== null ? formatNaira(prod.total_cost_kobo) : <span style={{ color: 'var(--color-muted)', fontStyle: 'italic' }}>Unrecorded</span>}
                                            </td>
                                            <td style={{ textAlign: 'right', fontWeight: 600, color: prod.gross_profit_kobo !== null ? 'var(--color-success)' : 'inherit' }}>
                                                {prod.gross_profit_kobo !== null ? formatNaira(prod.gross_profit_kobo) : <span style={{ color: 'var(--color-muted)', fontStyle: 'italic' }}>Unrecorded</span>}
                                            </td>
                                            <td style={{ textAlign: 'right', fontWeight: 700 }}>
                                                {prod.margin_percent !== null ? `${prod.margin_percent.toFixed(2)}%` : <span style={{ color: 'var(--color-muted)', fontStyle: 'italic' }}>Unrecorded</span>}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
