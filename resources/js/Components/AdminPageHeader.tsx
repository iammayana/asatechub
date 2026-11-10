import React from 'react';
import { Link } from '@inertiajs/react';

export interface BreadcrumbItem {
    label: string;
    href?: string;
}

interface AdminPageHeaderProps {
    title: string;
    subtitle?: string;
    breadcrumbs?: BreadcrumbItem[];
    actions?: React.ReactNode;
    badge?: React.ReactNode;
}

export default function AdminPageHeader({
    title,
    subtitle,
    breadcrumbs,
    actions,
    badge,
}: AdminPageHeaderProps) {
    return (
        <header className="admin-page-header">
            {breadcrumbs && breadcrumbs.length > 0 && (
                <nav aria-label="Breadcrumb" className="admin-breadcrumbs">
                    <Link href="/admin/dashboard" className="admin-breadcrumb-link">
                        Dashboard
                    </Link>
                    {breadcrumbs.map((crumb, idx) => {
                        const isLast = idx === breadcrumbs.length - 1;
                        return (
                            <span key={idx} className="admin-breadcrumb-item">
                                <span className="admin-breadcrumb-separator" aria-hidden="true">
                                    /
                                </span>
                                {crumb.href && !isLast ? (
                                    <Link href={crumb.href} className="admin-breadcrumb-link">
                                        {crumb.label}
                                    </Link>
                                ) : (
                                    <span className="admin-breadcrumb-link is-current" aria-current="page">
                                        {crumb.label}
                                    </span>
                                )}
                            </span>
                        );
                    })}
                </nav>
            )}

            <div className="admin-page-header-top">
                <div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: '0.75rem', flexWrap: 'wrap' }}>
                        <h1 className="admin-page-title">{title}</h1>
                        {badge && <span>{badge}</span>}
                    </div>
                    {subtitle && <p className="admin-page-subtitle">{subtitle}</p>}
                </div>

                {actions && <div className="admin-page-actions">{actions}</div>}
            </div>
        </header>
    );
}
