import React from 'react';
import { Head, Link } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface ServiceJobItem {
    reference: string;
    device: string;
    category: string;
    service_type: string;
    status: string;
    priority: string;
    reported_fault: string;
    created_at: string;
    created_date: string;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface Props {
    jobs: {
        data: ServiceJobItem[];
        links: PaginationLink[];
        total: number;
        current_page: number;
        last_page: number;
    };
}

export default function Services({ jobs }: Props) {
    const formatStatusBadge = (status: string) => {
        const normalized = status.toLowerCase();
        let badgeClass = 'badge-neutral';
        const label = status.replace(/_/g, ' ');

        if (['ready', 'collected', 'completed'].includes(normalized)) {
            badgeClass = 'badge-success';
        } else if (['diagnosing', 'in_repair', 'awaiting_parts', 'estimate_sent', 'received', 'booked', 'awaiting_collection'].includes(normalized)) {
            badgeClass = 'badge-warning';
        } else if (['cancelled'].includes(normalized)) {
            badgeClass = 'badge-danger';
        }

        return (
            <span className={`portal-badge ${badgeClass}`}>
                {label}
            </span>
        );
    };

    return (
        <CustomerLayout activeDestination="services" title="Repairs & Services">
            <Head title="Repairs & Services | ASATECHUB" />

            {/* Header Box */}
            <div className="portal-card" style={{ marginBottom: '1.5rem' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '1rem' }}>
                    <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem' }}>
                            <Link href="/customer/dashboard" className="customer-back-link" style={{ fontSize: '13px', color: 'var(--color-blue)', textDecoration: 'none', fontWeight: 600 }}>
                                ← Back to Overview
                            </Link>
                        </div>
                        <h1 style={{ margin: '0.25rem 0 0.15rem 0', fontSize: '1.5rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                            Repairs &amp; Service Requests
                        </h1>
                        <p style={{ margin: 0, fontSize: '0.875rem', color: 'var(--color-muted)' }}>
                            Track diagnostic progress, repair milestones, and warranty records ({jobs.total} total requests)
                        </p>
                    </div>

                    <div>
                        <Link href="/services/book" className="btn btn-primary" style={{ padding: '6px 14px', fontSize: '13px' }}>
                            Book New Service
                        </Link>
                    </div>
                </div>
            </div>

            {/* Jobs List Container */}
            <div className="portal-card">
                {jobs.data.length === 0 ? (
                    <div className="empty-state-box">
                        <svg style={{ width: '48px', height: '48px', margin: '0 auto 0.75rem', color: 'var(--color-muted)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <h3>No service requests found</h3>
                        <p style={{ margin: '0 0 1rem 0', fontSize: '13px' }}>
                            Your equipment repairs, hardware diagnostics, and maintenance requests will appear here.
                        </p>
                        <Link href="/services/book" className="btn btn-primary" style={{ fontSize: '13px' }}>
                            Book a Repair Service
                        </Link>
                    </div>
                ) : (
                    <div>
                        {jobs.data.map((job) => (
                            <div key={job.reference} className="portal-info-box" style={{ marginBottom: '1rem' }}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', flexWrap: 'wrap', gap: '0.75rem', paddingBottom: '0.75rem', borderBottom: '1px solid var(--color-border)', marginBottom: '0.75rem' }}>
                                    <div>
                                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', flexWrap: 'wrap' }}>
                                            <Link href={`/services/${job.reference}`} className="order-ref" style={{ textDecoration: 'none' }}>
                                                {job.reference}
                                            </Link>
                                            <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                                                • Booked {job.created_date}
                                            </span>
                                            <span className="portal-badge badge-neutral" style={{ textTransform: 'capitalize' }}>
                                                {job.category}
                                            </span>
                                            {job.priority === 'urgent' && (
                                                <span className="portal-badge badge-danger">
                                                    Urgent
                                                </span>
                                            )}
                                        </div>
                                        <div style={{ fontSize: '14px', fontWeight: 700, color: 'var(--color-navy)', marginTop: '4px' }}>
                                            {job.device}
                                        </div>
                                    </div>

                                    <div style={{ textAlign: 'right' }}>
                                        <div style={{ marginBottom: '4px' }}>
                                            {formatStatusBadge(job.status)}
                                        </div>
                                        <div style={{ fontSize: '11px', color: 'var(--color-muted)', textTransform: 'capitalize' }}>
                                            {job.service_type.replace(/_/g, ' ')}
                                        </div>
                                    </div>
                                </div>

                                {/* Fault description */}
                                <div style={{ fontSize: '13px', color: 'var(--color-ink)', marginBottom: '0.75rem' }}>
                                    <strong>Reported Fault:</strong> {job.reported_fault}
                                </div>

                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '0.5rem', paddingTop: '0.5rem', borderTop: '1px dashed var(--color-border)' }}>
                                    <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                                        Reference: <code>{job.reference}</code>
                                    </span>
                                    <Link
                                        href={`/services/${job.reference}`}
                                        className="btn btn-secondary btn-sm"
                                        style={{ fontSize: '12px' }}
                                    >
                                        Live Status &amp; Timeline →
                                    </Link>
                                </div>
                            </div>
                        ))}

                        {/* Pagination Links */}
                        {jobs.last_page > 1 && (
                            <div style={{ display: 'flex', justifyContent: 'center', gap: '6px', marginTop: '1.5rem', flexWrap: 'wrap' }}>
                                {jobs.links.map((link, idx) => {
                                    if (!link.url) {
                                        return (
                                            <span
                                                key={idx}
                                                style={{
                                                    display: 'inline-flex',
                                                    alignItems: 'center',
                                                    minHeight: '44px',
                                                    padding: '6px 12px',
                                                    borderRadius: 'var(--radius-sm)',
                                                    border: '1px solid var(--color-border)',
                                                    color: 'var(--color-muted)',
                                                    fontSize: '13px',
                                                    boxSizing: 'border-box',
                                                }}
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                            />
                                        );
                                    }

                                    return (
                                        <Link
                                            key={idx}
                                            href={link.url}
                                            className="btn btn-secondary btn-sm"
                                            style={{
                                                fontSize: '13px',
                                                minWidth: '44px',
                                                backgroundColor: link.active ? 'var(--color-navy)' : 'var(--color-surface)',
                                                color: link.active ? '#FFFFFF' : 'var(--color-ink)',
                                                borderColor: link.active ? 'var(--color-navy)' : 'var(--color-border)',
                                            }}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    );
                                })}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </CustomerLayout>
    );
}
