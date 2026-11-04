import React from 'react';

export type StatusVariant = 'success' | 'warning' | 'danger' | 'info' | 'muted';

interface StatusBadgeProps {
    status: string;
    label?: string;
    variant?: StatusVariant;
}

export default function StatusBadge({ status, label, variant }: StatusBadgeProps) {
    const normalized = status.toLowerCase();

    // Map status strings to semantic variants if not explicitly overridden
    let derivedVariant: StatusVariant = variant || 'muted';

    if (!variant) {
        switch (normalized) {
            case 'published':
            case 'active':
            case 'approved':
            case 'resolved':
            case 'paid':
                derivedVariant = 'success';
                break;
            case 'pending':
            case 'pending_approval':
            case 'submitted':
            case 'acknowledged':
            case 'awaiting_payment':
            case 'verification_pending':
                derivedVariant = 'warning';
                break;
            case 'archived':
            case 'rejected':
            case 'cancelled':
            case 'expired':
            case 'deactivated':
                derivedVariant = 'danger';
                break;
            case 'new':
            case 'processing':
            case 'ready':
                derivedVariant = 'info';
                break;
            case 'draft':
            default:
                derivedVariant = 'muted';
                break;
        }
    }

    const displayLabel = label || status.replace(/_/g, ' ').toUpperCase();

    return (
        <span className={`badge badge-${derivedVariant}`} role="status">
            {displayLabel}
        </span>
    );
}
