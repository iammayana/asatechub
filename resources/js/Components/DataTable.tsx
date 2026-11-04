import React from 'react';

export interface Column<T> {
    key: string;
    header: string;
    align?: 'left' | 'center' | 'right';
    width?: string;
    render?: (item: T) => React.ReactNode;
}

interface DataTableProps<T> {
    columns: Column<T>[];
    data: T[];
    keyExtractor: (item: T) => string | number;
    caption?: string;
    emptyMessage?: string;
    isLoading?: boolean;
}

export default function DataTable<T>({
    columns,
    data,
    keyExtractor,
    caption,
    emptyMessage = 'No records found.',
    isLoading = false,
}: DataTableProps<T>) {
    return (
        <div
            className="table-container"
            role="region"
            aria-label={caption || 'Data table'}
            tabIndex={0}
        >
            <table className="table table-striped">
                {caption && <caption className="sr-only">{caption}</caption>}
                <thead>
                    <tr>
                        {columns.map((col) => (
                            <th
                                key={col.key}
                                scope="col"
                                style={{
                                    textAlign: col.align || 'left',
                                    width: col.width,
                                }}
                            >
                                {col.header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {isLoading ? (
                        <tr>
                            <td colSpan={columns.length} style={{ textAlign: 'center', padding: '2rem' }}>
                                <span className="text-muted">Loading records...</span>
                            </td>
                        </tr>
                    ) : data.length === 0 ? (
                        <tr>
                            <td colSpan={columns.length} style={{ textAlign: 'center', padding: '2rem' }}>
                                <span className="text-muted">{emptyMessage}</span>
                            </td>
                        </tr>
                    ) : (
                        data.map((item) => (
                            <tr key={keyExtractor(item)}>
                                {columns.map((col) => (
                                    <td
                                        key={col.key}
                                        style={{ textAlign: col.align || 'left' }}
                                    >
                                        {col.render ? col.render(item) : (item as any)[col.key] ?? '—'}
                                    </td>
                                ))}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}
