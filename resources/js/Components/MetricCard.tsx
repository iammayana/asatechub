import React from 'react';

interface MetricCardProps {
    title: string;
    value: string | number;
    badge?: React.ReactNode;
    description?: string;
    accent?: 'blue' | 'cyan' | 'warning' | 'danger';
    icon?: React.ReactNode;
}

export default function MetricCard({
    title,
    value,
    badge,
    description,
    accent = 'blue',
    icon,
}: MetricCardProps) {
    const accentClass =
        accent === 'cyan'
            ? 'accent-cyan'
            : accent === 'warning'
            ? 'accent-warning'
            : accent === 'danger'
            ? 'accent-danger'
            : '';

    return (
        <article className="metric-card" aria-labelledby={`metric-title-${title.toLowerCase().replace(/\s+/g, '-')}`}>
            <div className={`metric-card-accent ${accentClass}`} aria-hidden="true" />
            <div>
                <div className="metric-card-header">
                    <span className="metric-card-title" id={`metric-title-${title.toLowerCase().replace(/\s+/g, '-')}`}>
                        {title}
                    </span>
                    {icon && <span style={{ color: 'var(--color-muted)' }} aria-hidden="true">{icon}</span>}
                </div>
                <div className="metric-card-value">{value}</div>
            </div>
            {(description || badge) && (
                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: '0.5rem', marginTop: '0.25rem' }}>
                    {description && <span className="metric-card-desc">{description}</span>}
                    {badge && <span>{badge}</span>}
                </div>
            )}
        </article>
    );
}
