import React, { useState } from 'react';

interface SpecRow {
    key: string;
    value: string;
}

interface Step3FormData {
    specifications: Record<string, string> | SpecRow[];
    short_description: string;
    full_description: string;
    warranty_note: string;
    delivery_note: string;
    bin_location: string;
}

interface Step3SpecsAndNotesProps {
    data: Step3FormData;
    setData: (key: keyof Step3FormData, value: any) => void;
    errors: Record<string, string>;
}

export default function Step3SpecsAndNotes({
    data,
    setData,
    errors,
}: Step3SpecsAndNotesProps) {
    // Normalize specifications to array of { key, value }
    const initialSpecs: SpecRow[] = React.useMemo(() => {
        if (Array.isArray(data.specifications)) {
            return data.specifications;
        }
        if (typeof data.specifications === 'object' && data.specifications !== null) {
            return Object.entries(data.specifications).map(([key, value]) => ({
                key,
                value: String(value),
            }));
        }
        return [];
    }, [data.specifications]);

    const [specRows, setSpecRows] = useState<SpecRow[]>(initialSpecs);

    const updateSpecsInParent = (rows: SpecRow[]) => {
        setSpecRows(rows);
        const specMap: Record<string, string> = {};
        rows.forEach((r) => {
            const trimmedKey = r.key.trim();
            if (trimmedKey !== '') {
                specMap[trimmedKey] = r.value.trim();
            }
        });
        setData('specifications', specMap);
    };

    const handleAddSpecRow = () => {
        const next = [...specRows, { key: '', value: '' }];
        updateSpecsInParent(next);
    };

    const handleRemoveSpecRow = (idx: number) => {
        const next = specRows.filter((_, i) => i !== idx);
        updateSpecsInParent(next);
    };

    const handleSpecChange = (idx: number, field: 'key' | 'value', val: string) => {
        const next = [...specRows];
        next[idx] = { ...next[idx], [field]: val };
        updateSpecsInParent(next);
    };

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
                    Step 3: Specifications, Descriptions & Logistics
                </h3>
                <p
                    style={{
                        fontSize: 'var(--font-size-sm)',
                        color: 'var(--color-muted)',
                        marginBottom: 'var(--space-5)',
                    }}
                >
                    Specify detailed hardware attributes, customer-facing product overview, warranty conditions, and warehouse bin allocation.
                </p>

                {/* Key-Value Technical Specifications */}
                <div style={{ marginBottom: 'var(--space-6)' }}>
                    <div
                        style={{
                            display: 'flex',
                            alignItems: 'center',
                            justifyContent: 'space-between',
                            marginBottom: 'var(--space-2)',
                        }}
                    >
                        <label
                            style={{
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                            }}
                        >
                            Detailed Technical Specifications (Key-Value)
                        </label>
                        <button
                            type="button"
                            onClick={handleAddSpecRow}
                            style={{
                                fontSize: 'var(--font-size-xs)',
                                padding: '4px 10px',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-blue)',
                                backgroundColor: 'var(--color-blue)',
                                color: '#FFFFFF',
                                cursor: 'pointer',
                                fontWeight: 600,
                            }}
                        >
                            + Add Specification Row
                        </button>
                    </div>

                    {specRows.length === 0 ? (
                        <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', fontStyle: 'italic' }}>
                            No custom technical rows added. Click "+ Add Specification Row" to record processor, memory, storage, ports, or display specifications.
                        </p>
                    ) : (
                        <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-2)' }}>
                            {specRows.map((row, idx) => (
                                <div key={idx} style={{ display: 'flex', flexWrap: 'wrap', gap: 'var(--space-2)', alignItems: 'center' }}>
                                    <input
                                        type="text"
                                        placeholder="Attribute (e.g. Processor, RAM)"
                                        value={row.key}
                                        onChange={(e) => handleSpecChange(idx, 'key', e.target.value)}
                                        style={{
                                            flex: '1 1 120px',
                                            minWidth: 0,
                                            padding: 'var(--space-2)',
                                            borderRadius: 'var(--radius-sm)',
                                            border: '1px solid var(--color-border)',
                                            fontSize: 'var(--font-size-sm)',
                                        }}
                                    />
                                    <input
                                        type="text"
                                        placeholder="Value (e.g. Intel Core i7-1165G7, 16GB)"
                                        value={row.value}
                                        onChange={(e) => handleSpecChange(idx, 'value', e.target.value)}
                                        style={{
                                            flex: '2 1 140px',
                                            minWidth: 0,
                                            padding: 'var(--space-2)',
                                            borderRadius: 'var(--radius-sm)',
                                            border: '1px solid var(--color-border)',
                                            fontSize: 'var(--font-size-sm)',
                                        }}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => handleRemoveSpecRow(idx)}
                                        title="Remove row"
                                        style={{
                                            padding: 'var(--space-2) var(--space-3)',
                                            borderRadius: 'var(--radius-sm)',
                                            border: '1px solid #FCA5A5',
                                            backgroundColor: '#FEF2F2',
                                            color: 'var(--color-danger)',
                                            cursor: 'pointer',
                                            fontSize: 'var(--font-size-xs)',
                                        }}
                                    >
                                        ✕
                                    </button>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                <div
                    style={{
                        display: 'grid',
                        gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 260px), 1fr))',
                        gap: 'var(--space-4)',
                    }}
                >
                    {/* Short Description */}
                    <div style={{ gridColumn: '1 / -1' }}>
                        <label
                            htmlFor="short_description"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Short Summary (Customer Storefront Excerpt)
                        </label>
                        <textarea
                            id="short_description"
                            rows={2}
                            value={data.short_description || ''}
                            onChange={(e) => setData('short_description', e.target.value)}
                            placeholder="Brief 1-2 sentence overview shown in catalog cards and search highlights..."
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                        />
                    </div>

                    {/* Full Description */}
                    <div style={{ gridColumn: '1 / -1' }}>
                        <label
                            htmlFor="full_description"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Full Product Description
                        </label>
                        <textarea
                            id="full_description"
                            rows={4}
                            value={data.full_description || ''}
                            onChange={(e) => setData('full_description', e.target.value)}
                            placeholder="Detailed product features, included in-box accessories, power adapter specifications, and condition notes..."
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                        />
                    </div>

                    {/* Warranty Note */}
                    <div>
                        <label
                            htmlFor="warranty_note"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Warranty Terms Note
                        </label>
                        <input
                            id="warranty_note"
                            type="text"
                            value={data.warranty_note || ''}
                            onChange={(e) => setData('warranty_note', e.target.value)}
                            placeholder="e.g. 6 Months Warranty • Covers hardware defects"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                        />
                    </div>

                    {/* Delivery Note */}
                    <div>
                        <label
                            htmlFor="delivery_note"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Delivery & Fulfillment Note
                        </label>
                        <input
                            id="delivery_note"
                            type="text"
                            value={data.delivery_note || ''}
                            onChange={(e) => setData('delivery_note', e.target.value)}
                            placeholder="e.g. Available for Store Pickup in Kaduna or Courier Dispatch"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                        />
                    </div>

                    {/* Bin Location */}
                    <div style={{ gridColumn: '1 / -1' }}>
                        <label
                            htmlFor="bin_location"
                            style={{
                                display: 'block',
                                fontSize: 'var(--font-size-sm)',
                                fontWeight: 600,
                                color: 'var(--color-ink)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Physical Bin / Shelf Location (Provisional — Optional)
                        </label>
                        <input
                            id="bin_location"
                            type="text"
                            value={data.bin_location || ''}
                            onChange={(e) => setData('bin_location', e.target.value)}
                            placeholder="e.g. Shelf A-03, Temporary Bay 2, or leave blank"
                            style={{
                                width: '100%',
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                fontSize: 'var(--font-size-sm)',
                            }}
                        />
                        <span style={{ fontSize: '11px', color: 'var(--color-muted)', display: 'block', marginTop: '4px' }}>
                            DEC-05 Note: Physical warehouse bin-location codes remain formally unsigned. This field is completely optional, non-blocking for draft saving and publication, and accepts freeform notation awaiting warehouse layout sign-off.
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}
