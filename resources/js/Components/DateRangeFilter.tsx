import React from 'react';

interface DateRangeFilterProps {
    startDate: string;
    endDate: string;
    onChange: (startDate: string, endDate: string) => void;
    label?: string;
    disabled?: boolean;
}

export default function DateRangeFilter({
    startDate,
    endDate,
    onChange,
    label = 'Date Filter',
    disabled = false,
}: DateRangeFilterProps) {
    const handlePresetThisMonth = () => {
        const now = new Date();
        const start = new Date(now.getFullYear(), now.getMonth(), 1).toISOString().split('T')[0];
        const end = now.toISOString().split('T')[0];
        onChange(start, end);
    };

    const handlePresetLast30Days = () => {
        const now = new Date();
        const end = now.toISOString().split('T')[0];
        const past = new Date(now.getTime() - 30 * 24 * 60 * 60 * 1000);
        const start = past.toISOString().split('T')[0];
        onChange(start, end);
    };

    const handleClear = () => {
        onChange('', '');
    };

    return (
        <fieldset
            style={{
                border: '1px solid var(--border-default)',
                borderRadius: 'var(--radius-md)',
                padding: 'var(--space-3) var(--space-4)',
                backgroundColor: 'var(--surface-card)',
                display: 'flex',
                alignItems: 'center',
                gap: 'var(--space-3)',
                flexWrap: 'wrap',
                margin: 0,
            }}
            disabled={disabled}
        >
            <legend
                style={{
                    fontSize: 'var(--font-size-xs)',
                    fontWeight: 'var(--font-weight-semibold)',
                    color: 'var(--color-muted)',
                    textTransform: 'uppercase',
                    letterSpacing: '0.05em',
                    padding: '0 var(--space-2)',
                }}
            >
                {label}
            </legend>

            <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                <label htmlFor="filter-start-date" className="sr-only">
                    Start Date
                </label>
                <input
                    id="filter-start-date"
                    type="date"
                    className="form-control"
                    style={{ minHeight: '38px', padding: 'var(--space-1) var(--space-2)', fontSize: 'var(--font-size-sm)' }}
                    value={startDate}
                    onChange={(e) => onChange(e.target.value, endDate)}
                />
                <span style={{ color: 'var(--color-muted)' }} aria-hidden="true">
                    to
                </span>
                <label htmlFor="filter-end-date" className="sr-only">
                    End Date
                </label>
                <input
                    id="filter-end-date"
                    type="date"
                    className="form-control"
                    style={{ minHeight: '38px', padding: 'var(--space-1) var(--space-2)', fontSize: 'var(--font-size-sm)' }}
                    value={endDate}
                    onChange={(e) => onChange(startDate, e.target.value)}
                />
            </div>

            <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                <button
                    type="button"
                    className="btn btn-outline"
                    style={{ minHeight: '36px', padding: '0 var(--space-3)', fontSize: 'var(--font-size-xs)' }}
                    onClick={handlePresetThisMonth}
                >
                    This Month
                </button>
                <button
                    type="button"
                    className="btn btn-outline"
                    style={{ minHeight: '36px', padding: '0 var(--space-3)', fontSize: 'var(--font-size-xs)' }}
                    onClick={handlePresetLast30Days}
                >
                    Last 30 Days
                </button>
                {(startDate || endDate) && (
                    <button
                        type="button"
                        className="btn btn-secondary"
                        style={{ minHeight: '36px', padding: '0 var(--space-3)', fontSize: 'var(--font-size-xs)' }}
                        onClick={handleClear}
                    >
                        Clear
                    </button>
                )}
            </div>
        </fieldset>
    );
}
