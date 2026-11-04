import React from 'react';

interface CategoryOption {
    id: number;
    name: string;
    slug: string;
}

interface ConditionOption {
    value: string;
    label: string;
}

interface Step1FormData {
    name: string;
    category_id: number | string;
    sku: string;
    brand: string;
    model: string;
    condition: string;
    spec_summary: string;
}

interface Step1BasicInfoProps {
    data: Step1FormData;
    setData: (key: keyof Step1FormData, value: any) => void;
    errors: Record<string, string>;
    categories: CategoryOption[];
    conditions: ConditionOption[];
}

export default function Step1BasicInfo({
    data,
    setData,
    errors,
    categories,
    conditions,
}: Step1BasicInfoProps) {
    return (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-5)' }}>
            <div
                style={{
                    backgroundColor: 'var(--color-surface)',
                    border: '1px solid var(--color-border)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-6)',
                }}
            >
                <h3
                    style={{
                        fontSize: 'var(--font-size-lg)',
                        fontWeight: 700,
                        color: 'var(--color-navy)',
                        marginBottom: 'var(--space-1)',
                    }}
                >
                    Step 1: Basic Information & Classification
                </h3>
                <p
                    style={{
                        fontSize: 'var(--font-size-sm)',
                        color: 'var(--color-muted)',
                        marginBottom: 'var(--space-5)',
                    }}
                >
                    Enter product identification, canonical category assignment, manufacturer details, and condition.
                </p>

                <div
                    style={{
                        display: 'grid',
                        gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 260px), 1fr))',
                        gap: 'var(--space-4)',
                    }}
                >
                    {/* Product Name */}
                    <div style={{ gridColumn: '1 / -1' }}>
                        <label
                            htmlFor="product_name"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Product Name / Title <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <input
                            id="product_name"
                            type="text"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder="e.g. HP EliteBook 840 G8 Core i7 16GB RAM 512GB SSD"
                            className="form-input"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: errors.name ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                            required
                        />
                        {errors.name && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                {errors.name}
                            </p>
                        )}
                    </div>

                    {/* Category Selection */}
                    <div>
                        <label
                            htmlFor="category_id"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Canonical Category <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <select
                            id="category_id"
                            value={data.category_id}
                            onChange={(e) => setData('category_id', e.target.value)}
                            className="form-select"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: errors.category_id ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                                backgroundColor: 'var(--color-surface)',
                            }}
                            required
                        >
                            <option value="">-- Select Approved ASATECHUB Category --</option>
                            {categories.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                        {errors.category_id && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                {errors.category_id}
                            </p>
                        )}
                        <span style={{ fontSize: '11px', color: 'var(--color-muted)', display: 'block', marginTop: '4px' }}>
                            Strictly restricted to the 6 approved canonical categories (AGENTS.md §2).
                        </span>
                    </div>

                    {/* Stock Keeping Unit (SKU) */}
                    <div>
                        <label
                            htmlFor="sku"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            SKU (Stock Keeping Unit)
                        </label>
                        <input
                            id="sku"
                            type="text"
                            value={data.sku}
                            onChange={(e) => setData('sku', e.target.value)}
                            placeholder="e.g. ASA-HP-840G8-01"
                            className="form-input"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: errors.sku ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                        />
                        {errors.sku && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                {errors.sku}
                            </p>
                        )}
                        <span style={{ fontSize: '11px', color: 'var(--color-muted)', display: 'block', marginTop: '4px' }}>
                            Optional at draft creation; required before storefront publication.
                        </span>
                    </div>

                    {/* Brand */}
                    <div>
                        <label
                            htmlFor="brand"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Manufacturer / Brand <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <input
                            id="brand"
                            type="text"
                            value={data.brand}
                            onChange={(e) => setData('brand', e.target.value)}
                            placeholder="e.g. HP, Dell, Lenovo, Epson, Canon"
                            className="form-input"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: errors.brand ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                            required
                        />
                        {errors.brand && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                {errors.brand}
                            </p>
                        )}
                    </div>

                    {/* Model */}
                    <div>
                        <label
                            htmlFor="model"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Model <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <input
                            id="model"
                            type="text"
                            value={data.model}
                            onChange={(e) => setData('model', e.target.value)}
                            placeholder="e.g. EliteBook 840 G8"
                            className="form-input"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: errors.model ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                            required
                        />
                        {errors.model && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                {errors.model}
                            </p>
                        )}
                    </div>

                    {/* Condition */}
                    <div>
                        <label
                            htmlFor="condition"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Physical Condition <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <select
                            id="condition"
                            value={data.condition}
                            onChange={(e) => setData('condition', e.target.value)}
                            className="form-select"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: errors.condition ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                                backgroundColor: 'var(--color-surface)',
                            }}
                            required
                        >
                            {conditions.map((c) => (
                                <option key={c.value} value={c.value}>
                                    {c.label}
                                </option>
                            ))}
                        </select>
                        {errors.condition && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                {errors.condition}
                            </p>
                        )}
                    </div>

                    {/* Specification Summary */}
                    <div style={{ gridColumn: '1 / -1' }}>
                        <label
                            htmlFor="spec_summary"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Specification Summary Line <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <input
                            id="spec_summary"
                            type="text"
                            value={data.spec_summary}
                            onChange={(e) => setData('spec_summary', e.target.value)}
                            placeholder="e.g. 14.0-inch FHD • Core i7-1165G7 • 16GB RAM • 512GB PCIe NVMe SSD • Windows 11 Pro"
                            className="form-input"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: errors.spec_summary ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                            required
                        />
                        {errors.spec_summary && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                {errors.spec_summary}
                            </p>
                        )}
                        <span style={{ fontSize: '11px', color: 'var(--color-muted)', display: 'block', marginTop: '4px' }}>
                            One-line headline displayed on product cards, quotation line items, and search results.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}
