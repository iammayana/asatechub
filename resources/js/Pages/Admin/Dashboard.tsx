import React from 'react';
import { Head, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';

interface DashboardMetrics {
    total_products: number;
    published_products: number;
    draft_products: number;
    archived_products: number;
    open_alerts: number;
    pending_stock_ins: number;
    pending_stock_counts: number;
}

interface ActivityItem {
    id: number;
    created_at: string;
    actor_name: string;
    action: string;
    auditable_type: string | null;
    auditable_id: string | number | null;
}

interface DashboardProps {
    metrics: DashboardMetrics;
    recent_activity: ActivityItem[];
}

export default function Dashboard({ metrics, recent_activity }: DashboardProps) {
    const { auth } = usePage<any>().props;
    const isOwner = auth.is_owner;

    return (
        <AdminLayout title="Operations Dashboard">
            <Head title="Operations Dashboard" />

            <AdminPageHeader
                title="Operations Dashboard"
                subtitle="Real-time inventory and catalog operational status"
                actions={
                    <span
                        className="admin-dashboard-status-tag"
                        style={{
                            fontSize: 'var(--font-size-xs)',
                            color: 'var(--color-muted)',
                            display: 'inline-flex',
                            alignItems: 'center',
                            gap: '0.35rem',
                        }}
                    >
                        <span
                            style={{
                                width: '8px',
                                height: '8px',
                                borderRadius: '50%',
                                backgroundColor: 'var(--color-success)',
                            }}
                        />
                        Operations Overview
                    </span>
                }
            />

            {/* Metrics Overview Grid */}
            <section aria-label="System Metrics" className="admin-metrics-grid">
                <MetricCard
                    title="Total Products"
                    value={metrics.total_products}
                    accent="blue"
                    description={`${metrics.published_products} published • ${metrics.draft_products} draft • ${metrics.archived_products} archived`}
                    icon={
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                            <line x1="3" y1="6" x2="21" y2="6"></line>
                        </svg>
                    }
                />

                <MetricCard
                    title="Low-Stock Alerts"
                    value={metrics.open_alerts}
                    accent={metrics.open_alerts > 0 ? 'warning' : 'cyan'}
                    badge={
                        metrics.open_alerts > 0 ? (
                            <StatusBadge status="warning" label="Attention" variant="warning" />
                        ) : (
                            <StatusBadge status="approved" label="Healthy" variant="success" />
                        )
                    }
                    description={
                        metrics.open_alerts > 0
                            ? 'Open low-stock alerts awaiting replenishment'
                            : 'All stock levels within configured thresholds'
                    }
                    icon={
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                            <line x1="12" y1="9" x2="12" y2="13"></line>
                            <line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                    }
                />

                <MetricCard
                    title="Pending Deliveries"
                    value={metrics.pending_stock_ins}
                    accent={metrics.pending_stock_ins > 0 ? 'warning' : 'blue'}
                    badge={
                        metrics.pending_stock_ins > 0 ? (
                            <StatusBadge status="pending" label="Review Needed" variant="warning" />
                        ) : (
                            <StatusBadge status="draft" label="Clear" variant="muted" />
                        )
                    }
                    description="Incoming deliveries awaiting Owner receipt approval"
                    icon={
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <rect x="1" y="3" width="15" height="13"></rect>
                            <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                            <circle cx="5.5" cy="18.5" r="2.5"></circle>
                            <circle cx="18.5" cy="18.5" r="2.5"></circle>
                        </svg>
                    }
                />

                <MetricCard
                    title="Stock Count Audits"
                    value={metrics.pending_stock_counts}
                    accent={metrics.pending_stock_counts > 0 ? 'warning' : 'blue'}
                    badge={
                        metrics.pending_stock_counts > 0 ? (
                            <StatusBadge status="submitted" label="Submitted" variant="warning" />
                        ) : (
                            <StatusBadge status="approved" label="Balanced" variant="success" />
                        )
                    }
                    description="Stocktake discrepancy sessions awaiting Owner sign-off"
                    icon={
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <polyline points="9 11 12 14 22 4"></polyline>
                            <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                        </svg>
                    }
                />
            </section>

            {/* Operational Context & Activity Feed */}
            <div style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr)', gap: '1.5rem' }}>
                <div className="card">
                    <div className="card-header">
                        <h2 className="card-title">Recent Operational Activity</h2>
                        <span className="badge badge-info">Live Audit Stream</span>
                    </div>

                    <div className="card-body">
                        {recent_activity.length === 0 ? (
                            <p style={{ textAlign: 'center', color: 'var(--color-muted)', margin: '2rem 0' }}>
                                No recent operational activity recorded.
                            </p>
                        ) : (
                            <div className="activity-list">
                                {recent_activity.map((item) => (
                                    <article key={item.id} className="activity-item">
                                        <div className="activity-icon-box" aria-hidden="true">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                <polyline points="20 6 9 17 4 12"></polyline>
                                            </svg>
                                        </div>
                                        <div className="activity-body">
                                            <div className="activity-text">
                                                <strong>{item.actor_name}</strong> performed{' '}
                                                <code style={{ fontSize: 'var(--font-size-xs)', backgroundColor: 'var(--color-surface)', padding: '2px 4px', borderRadius: '4px' }}>
                                                    {item.action}
                                                </code>
                                                {item.auditable_type && item.auditable_id && (
                                                    <span style={{ color: 'var(--color-muted)' }}>
                                                        {' '}on {item.auditable_type} #{item.auditable_id}
                                                    </span>
                                                )}
                                            </div>
                                            <div className="activity-meta">
                                                <time dateTime={item.created_at}>
                                                    {new Date(item.created_at).toLocaleString()}
                                                </time>
                                            </div>
                                        </div>
                                    </article>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
