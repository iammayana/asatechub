import React from 'react';
import { Link, usePage } from '@inertiajs/react';

interface TabItem {
    label: string;
    href: string;
    badge?: number;
    icon: React.ReactNode;
}

export default function InventoryNavigation() {
    const { url } = usePage();

    const tabs: TabItem[] = [
        {
            label: 'Stock Balances',
            href: '/admin/inventory',
            icon: (
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                </svg>
            ),
        },
        {
            label: 'Restock Deliveries',
            href: '/admin/inventory/restock-queue',
            icon: (
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <rect x="1" y="3" width="15" height="13" />
                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8" />
                    <circle cx="5.5" cy="18.5" r="2.5" />
                    <circle cx="18.5" cy="18.5" r="2.5" />
                </svg>
            ),
        },
        {
            label: 'Stock Counts',
            href: '/admin/inventory/counts',
            icon: (
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                    <rect x="8" y="2" width="8" height="4" rx="1" ry="1" />
                    <path d="M9 14l2 2 4-4" />
                </svg>
            ),
        },
        {
            label: 'Low-Stock Alerts',
            href: '/admin/inventory/alerts',
            icon: (
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                    <line x1="12" y1="9" x2="12" y2="13" />
                    <line x1="12" y1="17" x2="12.01" y2="17" />
                </svg>
            ),
        },
        {
            label: 'Movement Ledger',
            href: '/admin/inventory/movements',
            icon: (
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <line x1="12" y1="20" x2="12" y2="10" />
                    <line x1="18" y1="20" x2="18" y2="4" />
                    <line x1="6" y1="20" x2="6" y2="16" />
                </svg>
            ),
        },
    ];

    const isCurrent = (href: string) => {
        if (href === '/admin/inventory') {
            return url === '/admin/inventory' || url.startsWith('/admin/inventory?');
        }
        return url.startsWith(href);
    };

    return (
        <nav
            aria-label="Inventory Modules"
            style={{
                display: 'flex',
                gap: 'var(--space-2)',
                borderBottom: '1px solid var(--color-border)',
                marginBottom: 'var(--space-6)',
                overflowX: 'auto',
                WebkitOverflowScrolling: 'touch',
                paddingBottom: '2px',
            }}
        >
            {tabs.map((tab) => {
                const active = isCurrent(tab.href);
                return (
                    <Link
                        key={tab.href}
                        href={tab.href}
                        style={{
                            display: 'inline-flex',
                            alignItems: 'center',
                            gap: 'var(--space-2)',
                            minHeight: 'var(--touch-target-min)',
                            padding: 'var(--space-2) var(--space-4)',
                            fontSize: 'var(--font-size-sm)',
                            fontWeight: active ? 600 : 500,
                            color: active ? 'var(--color-blue)' : 'var(--color-muted)',
                            textDecoration: 'none',
                            borderBottom: active ? '2px solid var(--color-blue)' : '2px solid transparent',
                            marginBottom: '-3px',
                            whiteSpace: 'nowrap',
                            transition: 'color 0.15s ease, border-color 0.15s ease',
                            outline: 'none',
                        }}
                        aria-current={active ? 'page' : undefined}
                    >
                        <span style={{ color: active ? 'var(--color-blue)' : 'currentColor', display: 'flex', alignItems: 'center' }}>
                            {tab.icon}
                        </span>
                        <span>{tab.label}</span>
                    </Link>
                );
            })}
        </nav>
    );
}
