import React, { useState, useEffect } from 'react';

interface Step4FormData {
    base_price_kobo: number;
    compare_at_price_kobo: number | null;
    cost_price_kobo?: number | null;
    low_stock_threshold: number;
}

interface StockStats {
    has_inventory: boolean;
    on_hand: number;
    reserved: number;
    available: number;
    threshold: number;
    status: string;
}

interface Step4PricingAndStockProps {
    data: Step4FormData;
    setData: (key: keyof Step4FormData, value: any) => void;
    errors: Record<string, string>;
    canManageCosts: boolean; // true for Owner, false for Sales
    userRole: string;
    stock: StockStats;
}

export default function Step4PricingAndStock({
    data,
    setData,
    errors,
    canManageCosts,
    userRole,
    stock,
}: Step4PricingAndStockProps) {
    // Local display strings for Naira input
    const [sellingNaira, setSellingNaira] = useState(
        data.base_price_kobo > 0 ? (data.base_price_kobo / 100).toString() : ''
    );
    const [compareNaira, setCompareNaira] = useState(
        data.compare_at_price_kobo ? (data.compare_at_price_kobo / 100).toString() : ''
    );
    const [costNaira, setCostNaira] = useState(
        data.cost_price_kobo ? (data.cost_price_kobo / 100).toString() : ''
    );

    // Sync from props
    useEffect(() => {
        if (data.base_price_kobo > 0 && !sellingNaira) {
            setSellingNaira((data.base_price_kobo / 100).toString());
        }
    }, [data.base_price_kobo]);

    const handleSellingPriceChange = (val: string) => {
        setSellingNaira(val);
        const numeric = parseFloat(val.replace(/[^0-9.]/g, ''));
        const kobo = isNaN(numeric) ? 0 : Math.round(numeric * 100);
        setData('base_price_kobo', kobo);
    };

    const handleComparePriceChange = (val: string) => {
        setCompareNaira(val);
        const numeric = parseFloat(val.replace(/[^0-9.]/g, ''));
        const kobo = isNaN(numeric) || numeric <= 0 ? null : Math.round(numeric * 100);
        setData('compare_at_price_kobo', kobo);
    };

    const handleCostPriceChange = (val: string) => {
        setCostNaira(val);
        const numeric = parseFloat(val.replace(/[^0-9.]/g, ''));
        const kobo = isNaN(numeric) || numeric <= 0 ? null : Math.round(numeric * 100);
        setData('cost_price_kobo', kobo);
    };

    // Calculate real-time margin for Owner
    const sellingKobo = data.base_price_kobo;
    const costKobo = data.cost_price_kobo ?? 0;
    const hasMargin = canManageCosts && sellingKobo > 0 && costKobo > 0;
    const profitKobo = sellingKobo - costKobo;
    const marginPercent = hasMargin ? Math.round(((profitKobo / sellingKobo) * 100) * 10) / 10 : null;

    return (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-5)' }}>
            {/* Pricing Section */}
            <div
                style={{
                    backgroundColor: 'var(--color-surface)',
                    border: '1px solid var(--color-border)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-6)',
                }}
            >
                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 'var(--space-1)' }}>
                    <h3
                        style={{
                            fontSize: 'var(--font-size-lg)',
                            fontWeight: 700,
                            color: 'var(--color-navy)',
                        }}
                    >
                        Step 4: Pricing & Inventory Thresholds
                    </h3>
                    <span
                        style={{
                            fontSize: '11px',
                            fontWeight: 700,
                            padding: '3px 8px',
                            borderRadius: 'var(--radius-sm)',
                            backgroundColor: canManageCosts ? '#DBEAFE' : '#FEF3C7',
                            color: canManageCosts ? '#1D4ED8' : '#92400E',
                        }}
                    >
                        {canManageCosts ? 'OWNER FINANCIAL CONTROLS' : 'SALES RESTRICTED VIEW'}
                    </span>
                </div>
                <p
                    style={{
                        fontSize: 'var(--font-size-sm)',
                        color: 'var(--color-muted)',
                        marginBottom: 'var(--space-5)',
                    }}
                >
                    Configure selling prices, strike-through promotional comparisons, confidential cost baselines, and stock reorder alerts.
                </p>

                {canManageCosts ? (
                    <div
                        style={{
                            display: 'grid',
                            gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 260px), 1fr))',
                            gap: 'var(--space-4)',
                            marginBottom: 'var(--space-5)',
                        }}
                    >
                        {/* Selling Price */}
                        <div>
                            <label
                                htmlFor="base_price"
                                style={{
                                    display: 'block',
                                    fontSize: 'var(--font-size-sm)',
                                    fontWeight: 600,
                                    color: 'var(--color-ink)',
                                    marginBottom: 'var(--space-1)',
                                }}
                            >
                                Customer Selling Price (₦) <span style={{ color: 'var(--color-danger)' }}>*</span>
                            </label>
                            <div style={{ position: 'relative' }}>
                                <span
                                    style={{
                                        position: 'absolute',
                                        left: '12px',
                                        top: '50%',
                                        transform: 'translateY(-50%)',
                                        color: 'var(--color-muted)',
                                        fontWeight: 600,
                                    }}
                                >
                                    ₦
                                </span>
                                <input
                                    id="base_price"
                                    type="number"
                                    min="0"
                                    step="100"
                                    value={sellingNaira}
                                    onChange={(e) => handleSellingPriceChange(e.target.value)}
                                    placeholder="0"
                                    style={{
                                        width: '100%',
                                        padding: 'var(--space-2) var(--space-3)',
                                        paddingLeft: '32px',
                                        borderRadius: 'var(--radius-sm)',
                                        border: errors.base_price_kobo ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                        fontSize: 'var(--font-size-sm)',
                                        fontWeight: 600,
                                    }}
                                    required
                                />
                            </div>
                            {errors.base_price_kobo && (
                                <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                    {errors.base_price_kobo}
                                </p>
                            )}
                            <span style={{ fontSize: '11px', color: 'var(--color-muted)', display: 'block', marginTop: '4px' }}>
                                Required for storefront publication (must be greater than ₦0).
                            </span>
                        </div>

                        {/* Compare-at Price */}
                        <div>
                            <label
                                htmlFor="compare_price"
                                style={{
                                    display: 'block',
                                    fontSize: 'var(--font-size-sm)',
                                    fontWeight: 600,
                                    color: 'var(--color-ink)',
                                    marginBottom: 'var(--space-1)',
                                }}
                            >
                                Compare-at Price (₦ Strike-through)
                            </label>
                            <div style={{ position: 'relative' }}>
                                <span
                                    style={{
                                        position: 'absolute',
                                        left: '12px',
                                        top: '50%',
                                        transform: 'translateY(-50%)',
                                        color: 'var(--color-muted)',
                                        fontWeight: 600,
                                    }}
                                >
                                    ₦
                                </span>
                                <input
                                    id="compare_price"
                                    type="number"
                                    min="0"
                                    step="100"
                                    value={compareNaira}
                                    onChange={(e) => handleComparePriceChange(e.target.value)}
                                    placeholder="e.g. 520000"
                                    style={{
                                        width: '100%',
                                        padding: 'var(--space-2) var(--space-3)',
                                        paddingLeft: '32px',
                                        borderRadius: 'var(--radius-sm)',
                                        border: '1px solid var(--color-border)',
                                        fontSize: 'var(--font-size-sm)',
                                    }}
                                />
                            </div>
                            <span style={{ fontSize: '11px', color: 'var(--color-muted)', display: 'block', marginTop: '4px' }}>
                                Optional previous price displayed as crossed out on storefront discounts.
                            </span>
                        </div>

                        {/* Cost Price (Confidential Owner Only) */}
                        <div>
                            <label
                                htmlFor="cost_price"
                                style={{
                                    display: 'block',
                                    fontSize: 'var(--font-size-sm)',
                                    fontWeight: 600,
                                    color: 'var(--color-ink)',
                                    marginBottom: 'var(--space-1)',
                                }}
                            >
                                Confidential Cost Price (₦ Owner Only)
                            </label>
                            <div style={{ position: 'relative' }}>
                                <span
                                    style={{
                                        position: 'absolute',
                                        left: '12px',
                                        top: '50%',
                                        transform: 'translateY(-50%)',
                                        color: 'var(--color-muted)',
                                        fontWeight: 600,
                                    }}
                                >
                                    ₦
                                </span>
                                <input
                                    id="cost_price"
                                    type="number"
                                    min="0"
                                    step="100"
                                    value={costNaira}
                                    onChange={(e) => handleCostPriceChange(e.target.value)}
                                    placeholder="e.g. 380000"
                                    style={{
                                        width: '100%',
                                        padding: 'var(--space-2) var(--space-3)',
                                        paddingLeft: '32px',
                                        borderRadius: 'var(--radius-sm)',
                                        border: '1px solid var(--color-border)',
                                        fontSize: 'var(--font-size-sm)',
                                    }}
                                />
                            </div>
                            <span style={{ fontSize: '11px', color: '#B45309', display: 'block', marginTop: '4px' }}>
                                🔒 Strictly hidden from Sales staff, customers, and guests.
                            </span>
                        </div>

                        {/* Gross Margin Calculator Card */}
                        {hasMargin && (
                            <div
                                style={{
                                    gridColumn: '1 / -1',
                                    padding: 'var(--space-4)',
                                    borderRadius: 'var(--radius-sm)',
                                    backgroundColor: marginPercent! >= 15 ? '#F0FDF4' : '#FEF3C7',
                                    border: marginPercent! >= 15 ? '1px solid #BBF7D0' : '1px solid #FDE68A',
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'space-between',
                                    flexWrap: 'wrap',
                                    gap: 'var(--space-4)',
                                }}
                            >
                                <div>
                                    <span style={{ fontSize: '11px', fontWeight: 700, color: 'var(--color-muted)', textTransform: 'uppercase' }}>
                                        Projected Profit & Margin
                                    </span>
                                    <div style={{ display: 'flex', alignItems: 'baseline', gap: 'var(--space-2)', marginTop: '2px' }}>
                                        <span style={{ fontSize: 'var(--font-size-xl)', fontWeight: 800, color: marginPercent! >= 15 ? '#15803D' : '#B45309' }}>
                                            {marginPercent}%
                                        </span>
                                        <span style={{ fontSize: 'var(--font-size-sm)', fontWeight: 600, color: 'var(--color-ink)' }}>
                                            Gross Margin (₦{(profitKobo / 100).toLocaleString()} profit per unit)
                                        </span>
                                    </div>
                                </div>
                                <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                                    Formula: (Selling Price − Cost Price) / Selling Price
                                </span>
                            </div>
                        )}
                    </div>
                ) : (
                    /* Sales Restricted Notice */
                    <div
                        style={{
                            padding: 'var(--space-4)',
                            borderRadius: 'var(--radius-sm)',
                            backgroundColor: '#FEF3C7',
                            border: '1px solid #FDE68A',
                            color: '#92400E',
                            fontSize: 'var(--font-size-sm)',
                            marginBottom: 'var(--space-5)',
                            display: 'flex',
                            flexDirection: 'column',
                            gap: 'var(--space-1)',
                        }}
                    >
                        <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                            <span style={{ fontSize: '18px' }}>🔒</span>
                            <strong>Owner Pricing Authority Boundary (AGENTS.md §4)</strong>
                        </div>
                        <p style={{ margin: 0, fontSize: 'var(--font-size-xs)' }}>
                            Product selling prices and confidential cost margins are managed exclusively by the Business Owner. Sales staff cannot configure selling prices or view cost prices.
                        </p>
                        {sellingKobo > 0 && (
                            <div style={{ marginTop: 'var(--space-2)', fontSize: 'var(--font-size-sm)', fontWeight: 600, color: 'var(--color-navy)' }}>
                                Current Selling Price: ₦{(sellingKobo / 100).toLocaleString()}
                            </div>
                        )}
                    </div>
                )}

                {/* Inventory Threshold & Zero Opening Stock Boundary */}
                <div
                    style={{
                        borderTop: '1px solid var(--color-border)',
                        paddingTop: 'var(--space-5)',
                        marginTop: 'var(--space-4)',
                    }}
                >
                    <h4
                        style={{
                            fontSize: 'var(--font-size-md)',
                            fontWeight: 700,
                            color: 'var(--color-ink)',
                            marginBottom: 'var(--space-1)',
                        }}
                    >
                        Inventory Baseline & Low-Stock Alerts
                    </h4>
                    <p
                        style={{
                            fontSize: 'var(--font-size-sm)',
                            color: 'var(--color-muted)',
                            marginBottom: 'var(--space-4)',
                        }}
                    >
                        Opening stock initializes strictly to 0 units. Physical stock additions must be recorded via the Physical Receiving workflow (PO-P2-02 Owner approval required).
                    </p>

                    <div
                        style={{
                            display: 'grid',
                            gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))',
                            gap: 'var(--space-4)',
                            marginBottom: 'var(--space-4)',
                        }}
                    >
                        {/* Low Stock Alert Threshold */}
                        <div>
                            <label
                                htmlFor="low_stock_threshold"
                                style={{
                                    display: 'block',
                                    fontSize: 'var(--font-size-sm)',
                                    fontWeight: 600,
                                    color: 'var(--color-ink)',
                                    marginBottom: 'var(--space-1)',
                                }}
                            >
                                Low-Stock Alert Threshold (Units)
                            </label>
                            <input
                                id="low_stock_threshold"
                                type="number"
                                min="0"
                                max="1000"
                                value={data.low_stock_threshold}
                                onChange={(e) => setData('low_stock_threshold', parseInt(e.target.value) || 0)}
                                style={{
                                    width: '100%',
                                    padding: 'var(--space-2) var(--space-3)',
                                    borderRadius: 'var(--radius-sm)',
                                    border: '1px solid var(--color-border)',
                                    fontSize: 'var(--font-size-sm)',
                                }}
                            />
                            <span style={{ fontSize: '11px', color: 'var(--color-muted)', display: 'block', marginTop: '4px' }}>
                                Triggers an automated dashboard alert when Available stock falls below this quantity.
                            </span>
                        </div>

                        {/* Read-only Current Stock Stats */}
                        <div
                            style={{
                                padding: 'var(--space-3) var(--space-4)',
                                borderRadius: 'var(--radius-sm)',
                                backgroundColor: 'var(--color-surface-alt)',
                                border: '1px solid var(--color-border)',
                                display: 'flex',
                                flexDirection: 'column',
                                justifyContent: 'center',
                            }}
                        >
                            <span style={{ fontSize: '11px', fontWeight: 700, color: 'var(--color-muted)', textTransform: 'uppercase' }}>
                                Current Inventory State
                            </span>
                            <div style={{ display: 'flex', gap: 'var(--space-4)', marginTop: '4px' }}>
                                <div>
                                    <span style={{ fontSize: '11px', color: 'var(--color-muted)' }}>On Hand:</span>{' '}
                                    <strong style={{ fontSize: 'var(--font-size-sm)' }}>{stock.on_hand}</strong>
                                </div>
                                <div>
                                    <span style={{ fontSize: '11px', color: 'var(--color-muted)' }}>Reserved:</span>{' '}
                                    <strong style={{ fontSize: 'var(--font-size-sm)' }}>{stock.reserved}</strong>
                                </div>
                                <div>
                                    <span style={{ fontSize: '11px', color: 'var(--color-muted)' }}>Available:</span>{' '}
                                    <strong style={{ fontSize: 'var(--font-size-sm)', color: stock.available > 0 ? '#15803D' : '#B91C1C' }}>
                                        {stock.available}
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Architectural Invariant Banner */}
                    <div
                        style={{
                            padding: 'var(--space-3) var(--space-4)',
                            borderRadius: 'var(--radius-sm)',
                            backgroundColor: '#EFF6FF',
                            border: '1px solid #BFDBFE',
                            color: '#1E40AF',
                            fontSize: 'var(--font-size-xs)',
                            display: 'flex',
                            alignItems: 'center',
                            gap: 'var(--space-2)',
                        }}
                    >
                        <span>ℹ️</span>
                        <span>
                            <strong>Inventory Invariant:</strong> Product creation does not allow direct opening-stock entry. Physical receiving (REC-YYYY-XXXX) requires formal receiving delivery inspection and Owner sign-off under PO-P2-02.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}
