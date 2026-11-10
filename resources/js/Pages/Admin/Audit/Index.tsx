import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import StatusBadge from '@/Components/StatusBadge';

interface AuditLogItem {
    id: number;
    created_at: string;
    user_id: number | null;
    actor_name: string;
    actor_email: string;
    action: string;
    auditable_type: string | null;
    auditable_id: number | string | null;
    ip_address: string;
    has_changes: boolean;
    old_values: Record<string, any> | null;
    new_values: Record<string, any> | null;
}

interface StaffOption {
    id: number;
    name: string;
    email: string;
    role: string;
}

interface PaginatedLogs {
    data: AuditLogItem[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface AuditIndexProps {
    logs: PaginatedLogs;
    filters: {
        staff_id: number | null;
        action: string | null;
        search: string | null;
        date_from: string | null;
        date_to: string | null;
    };
    staffMembers: StaffOption[];
    availableActions: string[];
    isOwner: boolean;
}

export default function AuditIndex({
    logs,
    filters,
    staffMembers,
    availableActions,
    isOwner,
}: AuditIndexProps) {
    const [selectedLog, setSelectedLog] = useState<AuditLogItem | null>(null);
    const [search, setSearch] = useState(filters.search || '');
    const [staffId, setStaffId] = useState<string>(filters.staff_id ? String(filters.staff_id) : '');
    const [action, setAction] = useState(filters.action || '');
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/admin/audit', {
            search: search || undefined,
            staff_id: staffId || undefined,
            action: action || undefined,
            date_from: dateFrom || undefined,
            date_to: dateTo || undefined,
        }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleReset = () => {
        setSearch('');
        setStaffId('');
        setAction('');
        setDateFrom('');
        setDateTo('');
        router.get('/admin/audit', {}, { preserveState: false });
    };

    const buildExportUrl = (format: 'xlsx' | 'pdf') => {
        const params = new URLSearchParams();
        if (search) params.append('search', search);
        if (staffId) params.append('staff_id', staffId);
        if (action) params.append('action', action);
        if (dateFrom) params.append('date_from', dateFrom);
        if (dateTo) params.append('date_to', dateTo);

        const qs = params.toString();
        return `/admin/audit/export/${format}${qs ? `?${qs}` : ''}`;
    };

    const formatWat = (isoString: string) => {
        try {
            const date = new Date(isoString);
            return date.toLocaleString('en-GB', {
                timeZone: 'Africa/Lagos',
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
            }) + ' WAT';
        } catch {
            return isoString;
        }
    };

    return (
        <AdminLayout title="Audit Trail">
            <Head title="Audit Trail — ASATECHUB" />

            <AdminPageHeader
                title="System Audit Trail"
                subtitle="Append-only immutable record of administrative actions and data alterations."
                badge={
                    <StatusBadge
                        status={isOwner ? 'owner' : 'sales'}
                        variant={isOwner ? 'success' : 'info'}
                        label={isOwner ? 'Owner Full View' : 'Sales Operational View'}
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

            {/* Retention Policy Banner (DEC-06 Deferral) */}
            <div className="card" style={{ backgroundColor: '#F0F9FF', borderLeft: '4px solid #00C8F8', marginBottom: 'var(--space-5)', padding: 'var(--space-3) var(--space-4)' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-3)' }}>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0369A1" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    </svg>
                    <div style={{ fontSize: 'var(--font-size-xs)', color: '#0369A1' }}>
                        <strong>Audit Retention Policy (DEC-06):</strong> Audit retention duration remains under review. Existing audit records are preserved, and no automated deletion, pruning or archival is authorized. Role-safe redactions apply strictly at the presentation layer according to viewer authority.
                    </div>
                </div>
            </div>

            {/* Filter Toolbar */}
            <div className="card" style={{ marginBottom: 'var(--space-5)', padding: 'var(--space-4)' }}>
                <form onSubmit={handleFilterSubmit}>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 'var(--space-3)', alignItems: 'flex-end' }}>
                        <div>
                            <label className="form-label" style={{ fontSize: 'var(--font-size-xs)', marginBottom: '4px' }}>
                                Search Term
                            </label>
                            <input
                                type="text"
                                className="form-control"
                                placeholder="Action, Entity, or IP…"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                style={{ minHeight: '38px', fontSize: 'var(--font-size-sm)' }}
                            />
                        </div>
                        <div>
                            <label className="form-label" style={{ fontSize: 'var(--font-size-xs)', marginBottom: '4px' }}>
                                Staff Member
                            </label>
                            <select
                                className="form-control"
                                value={staffId}
                                onChange={(e) => setStaffId(e.target.value)}
                                style={{ minHeight: '38px', fontSize: 'var(--font-size-sm)' }}
                            >
                                <option value="">All Staff Members</option>
                                {staffMembers.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name} ({s.role})
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <label className="form-label" style={{ fontSize: 'var(--font-size-xs)', marginBottom: '4px' }}>
                                Action Type
                            </label>
                            <select
                                className="form-control"
                                value={action}
                                onChange={(e) => setAction(e.target.value)}
                                style={{ minHeight: '38px', fontSize: 'var(--font-size-sm)' }}
                            >
                                <option value="">All Action Types</option>
                                {availableActions.map((act) => (
                                    <option key={act} value={act}>
                                        {act}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <label className="form-label" style={{ fontSize: 'var(--font-size-xs)', marginBottom: '4px' }}>
                                Date From
                            </label>
                            <input
                                type="date"
                                className="form-control"
                                value={dateFrom}
                                onChange={(e) => setDateFrom(e.target.value)}
                                style={{ minHeight: '38px', fontSize: 'var(--font-size-sm)' }}
                            />
                        </div>
                        <div>
                            <label className="form-label" style={{ fontSize: 'var(--font-size-xs)', marginBottom: '4px' }}>
                                Date To
                            </label>
                            <input
                                type="date"
                                className="form-control"
                                value={dateTo}
                                onChange={(e) => setDateTo(e.target.value)}
                                style={{ minHeight: '38px', fontSize: 'var(--font-size-sm)' }}
                            />
                        </div>
                        <div style={{ display: 'flex', gap: 'var(--space-2)' }}>
                            <button
                                type="submit"
                                className="btn btn-primary"
                                style={{ flex: 1, minHeight: '38px', fontSize: 'var(--font-size-sm)' }}
                            >
                                Filter
                            </button>
                            <button
                                type="button"
                                className="btn btn-outline"
                                onClick={handleReset}
                                style={{ minHeight: '38px', fontSize: 'var(--font-size-sm)' }}
                            >
                                Reset
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            {/* Audit Log Table */}
            <div className="card" style={{ padding: 0, overflow: 'hidden', marginBottom: 'var(--space-6)' }}>
                <div style={{ padding: 'var(--space-3) var(--space-4)', borderBottom: '1px solid var(--color-border)', backgroundColor: 'var(--color-surface-alt)', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                    <span style={{ fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-muted)' }}>
                        Showing {logs.data.length} of {logs.total.toLocaleString()} total audit events
                    </span>
                    <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                        Page {logs.current_page} of {logs.last_page}
                    </span>
                </div>

                {logs.data.length === 0 ? (
                    <div style={{ padding: 'var(--space-8)', textAlign: 'center', color: 'var(--color-muted)' }}>
                        <p style={{ margin: 0, fontSize: 'var(--font-size-base)' }}>No audit events match your filter criteria.</p>
                        <button
                            type="button"
                            className="btn btn-outline"
                            onClick={handleReset}
                            style={{ marginTop: 'var(--space-3)', fontSize: 'var(--font-size-sm)' }}
                        >
                            Clear Filters
                        </button>
                    </div>
                ) : (
                    <div className="table-responsive">
                        <table className="table" style={{ margin: 0 }}>
                            <thead>
                                <tr>
                                    <th style={{ width: '160px' }}>Timestamp (WAT)</th>
                                    <th>Actor</th>
                                    <th>Action</th>
                                    <th>Entity</th>
                                    <th>IP Address</th>
                                    <th style={{ textAlign: 'right' }}>Payload</th>
                                </tr>
                            </thead>
                            <tbody>
                                {logs.data.map((item) => (
                                    <tr key={item.id}>
                                        <td style={{ fontSize: 'var(--font-size-xs)', whiteSpace: 'nowrap' }}>
                                            {formatWat(item.created_at)}
                                        </td>
                                        <td>
                                            <div style={{ fontWeight: 600, fontSize: 'var(--font-size-sm)', color: 'var(--color-ink)' }}>
                                                {item.actor_name}
                                            </div>
                                            <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                                                {item.actor_email}
                                            </div>
                                        </td>
                                        <td>
                                            <span style={{ fontFamily: 'monospace', fontSize: '11px', background: '#F1F5F9', padding: '2px 6px', borderRadius: '4px', color: 'var(--color-navy)', fontWeight: 600 }}>
                                                {item.action}
                                            </span>
                                        </td>
                                        <td>
                                            <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-ink)' }}>
                                                {item.auditable_type || '—'}
                                            </div>
                                            {item.auditable_id && (
                                                <div style={{ fontSize: '11px', color: 'var(--color-muted)', fontFamily: 'monospace' }}>
                                                    ID: #{item.auditable_id}
                                                </div>
                                            )}
                                        </td>
                                        <td style={{ fontSize: 'var(--font-size-xs)' }}>
                                            {item.ip_address === '[PROTECTED]' ? (
                                                <span style={{ color: 'var(--color-muted)', fontStyle: 'italic' }}>[Protected]</span>
                                            ) : (
                                                <code>{item.ip_address}</code>
                                            )}
                                        </td>
                                        <td style={{ textAlign: 'right' }}>
                                            <button
                                                type="button"
                                                className="btn btn-outline"
                                                onClick={() => setSelectedLog(item)}
                                                style={{ fontSize: 'var(--font-size-xs)', padding: '4px 10px', minHeight: '30px' }}
                                            >
                                                View Diff
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* Pagination */}
                {logs.last_page > 1 && (
                    <div style={{ padding: 'var(--space-3) var(--space-4)', borderTop: '1px solid var(--color-border)', display: 'flex', justifyContent: 'center', gap: 'var(--space-1)', flexWrap: 'wrap' }}>
                        {logs.links.map((link, idx) => (
                            <button
                                key={idx}
                                type="button"
                                disabled={!link.url || link.active}
                                onClick={() => link.url && router.get(link.url, {}, { preserveState: true, preserveScroll: true })}
                                className={`btn ${link.active ? 'btn-primary' : 'btn-outline'}`}
                                style={{ minHeight: '32px', padding: '2px 10px', fontSize: 'var(--font-size-xs)' }}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                )}
            </div>

            {/* Audit Detail Modal (Solid White Surface per Heidi/Prohost Design Standard) */}
            {selectedLog && (
                <div
                    className="modal-backdrop"
                    onClick={() => setSelectedLog(null)}
                    role="presentation"
                >
                    <div
                        className="modal-dialog modal-dialog--lg"
                        onClick={(e) => e.stopPropagation()}
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="audit-modal-title"
                        style={{
                            backgroundColor: '#FFFFFF',
                            boxShadow: '0 25px 50px -12px rgba(5, 11, 80, 0.35)',
                            borderRadius: '12px',
                            border: '1px solid var(--color-border)',
                        }}
                    >
                        <div className="modal-header" style={{ backgroundColor: '#FFFFFF', borderBottom: '1px solid var(--color-border)' }}>
                            <div className="modal-header-content">
                                <h2 id="audit-modal-title" className="modal-title" style={{ color: 'var(--color-navy)', fontSize: 'var(--font-size-lg)' }}>
                                    Audit Event #{selectedLog.id}
                                </h2>
                                <p className="modal-subtitle">
                                    {selectedLog.action} • {formatWat(selectedLog.created_at)}
                                </p>
                            </div>
                            <button
                                type="button"
                                className="modal-close-btn"
                                onClick={() => setSelectedLog(null)}
                                aria-label="Close dialog"
                            >
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                    <line x1="18" y1="6" x2="6" y2="18"></line>
                                    <line x1="6" y1="6" x2="18" y2="18"></line>
                                </svg>
                            </button>
                        </div>

                        <div className="modal-body" style={{ backgroundColor: '#FFFFFF', maxHeight: '70vh', overflowY: 'auto', padding: 'var(--space-4)' }}>
                            {/* Actor Metadata */}
                            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 'var(--space-3)', marginBottom: 'var(--space-4)', background: 'var(--color-surface-alt)', padding: 'var(--space-3)', borderRadius: '8px', border: '1px solid var(--color-border)' }}>
                                <div>
                                    <div style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>Actor</div>
                                    <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{selectedLog.actor_name}</div>
                                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>{selectedLog.actor_email}</div>
                                </div>
                                <div>
                                    <div style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>Entity</div>
                                    <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>{selectedLog.auditable_type || 'System Event'}</div>
                                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>ID: {selectedLog.auditable_id ? `#${selectedLog.auditable_id}` : 'N/A'}</div>
                                </div>
                                <div>
                                    <div style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 600 }}>Client IP</div>
                                    <div style={{ fontWeight: 600, color: 'var(--color-ink)' }}>
                                        {selectedLog.ip_address === '[PROTECTED]' ? 'Protected (Sales View)' : selectedLog.ip_address}
                                    </div>
                                    <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>{isOwner ? 'Full Visibility' : 'Redacted for Privacy'}</div>
                                </div>
                            </div>

                            {/* Old vs New Diff */}
                            <h3 style={{ fontSize: 'var(--font-size-sm)', fontWeight: 700, color: 'var(--color-navy)', marginBottom: 'var(--space-2)', textTransform: 'uppercase', letterSpacing: '0.05em' }}>
                                Attribute Changes (Payload Diff)
                            </h3>

                            {(() => {
                                const oldVal = selectedLog.old_values || {};
                                const newVal = selectedLog.new_values || {};
                                const keys = Array.from(new Set([...Object.keys(oldVal), ...Object.keys(newVal)]));

                                if (keys.length === 0) {
                                    return (
                                        <div style={{ padding: 'var(--space-4)', background: 'var(--color-surface-alt)', borderRadius: '6px', textAlign: 'center', color: 'var(--color-muted)', fontSize: 'var(--font-size-xs)' }}>
                                            No structured attribute differences recorded for this event.
                                        </div>
                                    );
                                }

                                return (
                                    <div style={{ border: '1px solid var(--color-border)', borderRadius: '6px', overflow: 'hidden' }}>
                                        <table className="table" style={{ margin: 0, fontSize: 'var(--font-size-xs)' }}>
                                            <thead>
                                                <tr>
                                                    <th style={{ width: '25%' }}>Attribute</th>
                                                    <th style={{ width: '37.5%' }}>Old Value</th>
                                                    <th style={{ width: '37.5%' }}>New Value</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {keys.map((k) => {
                                                    const o = oldVal[k];
                                                    const n = newVal[k];
                                                    const isDiff = JSON.stringify(o) !== JSON.stringify(n);

                                                    return (
                                                        <tr key={k} style={{ backgroundColor: isDiff ? '#F8FAFC' : 'transparent' }}>
                                                            <td style={{ fontWeight: 600, fontFamily: 'monospace' }}>
                                                                {k}
                                                            </td>
                                                            <td style={{ backgroundColor: isDiff && o !== undefined ? '#FEF2F2' : 'transparent', wordBreak: 'break-all' }}>
                                                                {o !== undefined ? (typeof o === 'object' ? JSON.stringify(o, null, 2) : String(o)) : '—'}
                                                            </td>
                                                            <td style={{ backgroundColor: isDiff && n !== undefined ? '#DCFCE7' : 'transparent', wordBreak: 'break-all' }}>
                                                                {n !== undefined ? (typeof n === 'object' ? JSON.stringify(n, null, 2) : String(n)) : '—'}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                );
                            })()}
                        </div>

                        <div className="modal-footer" style={{ backgroundColor: '#FFFFFF', borderTop: '1px solid var(--color-border)' }}>
                            <button
                                type="button"
                                className="btn btn-outline"
                                onClick={() => setSelectedLog(null)}
                            >
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
