import React, { useState, useEffect, useRef } from 'react';
import { Head, Link, usePage, router } from '@inertiajs/react';

interface AuthUser {
    id: number;
    name: string;
    email: string;
}

interface SharedProps {
    [key: string]: unknown;
    auth: {
        user: AuthUser | null;
        role_slug?: string;
        is_owner: boolean;
        is_sales: boolean;
        is_technician: boolean;
        is_staff: boolean;
    };
    brand: {
        name: string;
        tagline: string;
        positioning: string;
        domain: string;
        location: string;
    };
    flash?: {
        success?: string;
        error?: string;
    };
}

interface AdminLayoutProps {
    children: React.ReactNode;
    title?: string;
}

interface NavItem {
    label: string;
    href: string;
    icon: React.ReactNode;
    isAvailable: boolean;
    stageLabel?: string;
    ownerOnly?: boolean;
}

export default function AdminLayout({ children, title }: AdminLayoutProps) {
    const { auth, brand, flash } = usePage<SharedProps>().props;
    const [mobileDrawerOpen, setMobileDrawerOpen] = useState(false);
    const [flashVisible, setFlashVisible] = useState(true);
    const drawerRef = useRef<HTMLDivElement>(null);
    const closeBtnRef = useRef<HTMLButtonElement>(null);
    const toggleBtnRef = useRef<HTMLButtonElement>(null);
    const isFirstRender = useRef(true);

    const isOwner = auth.is_owner;
    const isSales = auth.is_sales;
    const roleSlug = auth.role_slug || (isOwner ? 'owner' : isSales ? 'sales' : 'staff');

    // Manage drawer accessibility (escape key, focus trap, and restoration)
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        if (!mobileDrawerOpen) {
            toggleBtnRef.current?.focus();
            return;
        }

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                setMobileDrawerOpen(false);
                return;
            }

            if (e.key === 'Tab' && drawerRef.current) {
                const focusable = drawerRef.current.querySelectorAll<HTMLElement>(
                    'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                );
                if (focusable.length === 0) return;

                const first = focusable[0];
                const last = focusable[focusable.length - 1];

                if (e.shiftKey) {
                    if (document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    }
                } else {
                    if (document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        closeBtnRef.current?.focus();

        return () => {
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [mobileDrawerOpen]);

    const handleSignOut = () => {
        router.post('/logout');
    };

    // Current URL path detection
    const currentPath = typeof window !== 'undefined' ? window.location.pathname : '';

    // Role-filtered navigation definition
    const allNavItems: NavItem[] = [
        {
            label: isSales ? 'Sales Dashboard' : 'Dashboard',
            href: isSales ? '/admin/sales/dashboard' : '/admin/dashboard',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <rect x="3" y="3" width="7" height="7"></rect>
                    <rect x="14" y="3" width="7" height="7"></rect>
                    <rect x="14" y="14" width="7" height="7"></rect>
                    <rect x="3" y="14" width="7" height="7"></rect>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Products',
            href: '/admin/products',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <path d="M16 10a4 4 0 0 1-8 0"></path>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Fulfilment Queue',
            href: '/admin/fulfilment',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <rect x="1" y="3" width="15" height="13"></rect>
                    <polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon>
                    <circle cx="5.5" cy="18.5" r="2.5"></circle>
                    <circle cx="18.5" cy="18.5" r="2.5"></circle>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Delayed & Problems',
            href: '/admin/fulfilment/problems',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Fulfilment Reports',
            href: '/admin/fulfilment/reports',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Payment Verification',
            href: '/admin/payment-verification',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                    <line x1="1" y1="10" x2="23" y2="10"></line>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Bank Settings',
            href: '/admin/settings/bank',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <line x1="12" y1="1" x2="12" y2="23"></line>
                    <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                </svg>
            ),
            isAvailable: true,
            ownerOnly: true,
        },
        {
            label: 'Inventory Balances',
            href: '/admin/inventory',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Stock Counts & Alerts',
            href: '/admin/inventory/counts',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <polyline points="9 11 12 14 22 4"></polyline>
                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Staff Administration',
            href: '/admin/staff',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
            ),
            isAvailable: true,
            ownerOnly: true,
        },
        {
            label: 'Audit Trail',
            href: '/admin/audit',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                    <line x1="16" y1="13" x2="8" y2="13"></line>
                    <line x1="16" y1="17" x2="8" y2="17"></line>
                    <polyline points="10 9 9 9 8 9"></polyline>
                </svg>
            ),
            isAvailable: true,
        },
        {
            label: 'Reports & Analytics',
            href: '/admin/reports',
            icon: (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <line x1="18" y1="20" x2="18" y2="10"></line>
                    <line x1="12" y1="20" x2="12" y2="4"></line>
                    <line x1="6" y1="20" x2="6" y2="14"></line>
                </svg>
            ),
            isAvailable: true,
        },
    ];

    // Filter by role permissions
    const visibleNavItems = allNavItems.filter((item) => {
        if (item.ownerOnly && !isOwner) {
            return false;
        }
        if (auth.is_technician && item.href !== '/admin/technician/jobs') {
            return false;
        }
        return true;
    });

    const roleBadgeClass = isOwner
        ? 'role-owner'
        : isSales
        ? 'role-sales'
        : 'role-technician';

    const roleDisplayName = isOwner ? 'Owner' : isSales ? 'Sales' : 'Technician';

    const renderNavLinks = () => (
        <ul className="admin-sidebar-nav">
            {visibleNavItems.map((item, idx) => {
                const isActive = item.isAvailable && currentPath === item.href;
                return (
                    <li key={idx} className="admin-nav-item">
                        {item.isAvailable ? (
                            <Link
                                href={item.href}
                                className={`admin-nav-link ${isActive ? 'is-active' : ''}`}
                                onClick={() => setMobileDrawerOpen(false)}
                            >
                                <span className="admin-nav-label-group">
                                    <span className="admin-nav-icon">{item.icon}</span>
                                    <span>{item.label}</span>
                                </span>
                            </Link>
                        ) : (
                            <div
                                className="admin-nav-item-disabled"
                                style={{
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'space-between',
                                    padding: 'var(--space-2) var(--space-3)',
                                    minHeight: 'var(--touch-target-min)',
                                    borderRadius: 'var(--radius-sm)',
                                    color: '#64748B',
                                    opacity: 0.65,
                                    cursor: 'default',
                                    userSelect: 'none',
                                }}
                                title={`${item.label} (${item.stageLabel})`}
                                aria-disabled="true"
                            >
                                <span className="admin-nav-label-group">
                                    <span className="admin-nav-icon">{item.icon}</span>
                                    <span>{item.label}</span>
                                </span>
                                {item.stageLabel && (
                                    <span className="admin-nav-roadmap-tag">
                                        {item.stageLabel}
                                    </span>
                                )}
                            </div>
                        )}
                    </li>
                );
            })}
        </ul>
    );

    return (
        <div className="admin-shell">
            <Head title={title ? `${title} — ASATECHUB Administration` : 'ASATECHUB Administration'} />

            {/* Accessible Skip to Main Content Link */}
            <a
                href="#main-content"
                className="admin-skip-link"
                style={{ minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center' }}
            >
                Skip to main content
            </a>

            {/* Desktop Fixed Sidebar */}
            <aside className="admin-sidebar" aria-label="Administrative navigation">
                <div className="admin-sidebar-header">
                    {/* Gate 4.0-B: Approved Interim Visual Fallback on Midnight Navy (#050B50) surface */}
                    <Link
                        href="/admin/dashboard"
                        className="admin-sidebar-brand"
                        aria-label="ASATECHUB Administration Dashboard"
                        style={{ minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}
                    >
                        ASATECH<span className="brand-accent">UB</span>
                    </Link>
                    <span className="admin-sidebar-portal-tag">Staff Operations</span>
                </div>

                <nav aria-label="Main Administration Navigation">
                    {renderNavLinks()}
                </nav>

                <div className="admin-sidebar-footer">
                    <div className="admin-user-info">
                        <div className="admin-user-details">
                            <span className="admin-user-name" title={auth.user?.name || 'Staff'}>
                                {auth.user?.name || 'Staff User'}
                            </span>
                            <span className="admin-user-role">{auth.user?.email || '—'}</span>
                        </div>
                        <span className={`admin-role-badge ${roleBadgeClass}`}>
                            {roleDisplayName}
                        </span>
                    </div>

                    <button
                        type="button"
                        onClick={handleSignOut}
                        className="admin-sidebar-signout-btn"
                        aria-label="Sign out of administrative session"
                    >
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                            <polyline points="16 17 21 12 16 7"></polyline>
                            <line x1="21" y1="12" x2="9" y2="12"></line>
                        </svg>
                        <span>Sign Out</span>
                    </button>
                </div>
            </aside>

            {/* Mobile Navigation Drawer */}
            {mobileDrawerOpen && (
                <div className="admin-mobile-drawer open" role="dialog" aria-modal="true" aria-label="Mobile Navigation">
                    <div
                        className="admin-mobile-backdrop"
                        onClick={() => setMobileDrawerOpen(false)}
                        aria-hidden="true"
                    />
                    <div className="admin-mobile-drawer-content" ref={drawerRef}>
                        <div className="admin-mobile-drawer-header">
                            <Link
                                href="/admin/dashboard"
                                className="admin-sidebar-brand"
                                style={{ minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}
                                onClick={() => setMobileDrawerOpen(false)}
                            >
                                ASATECH<span className="brand-accent">UB</span>
                            </Link>
                            <button
                                type="button"
                                ref={closeBtnRef}
                                onClick={() => setMobileDrawerOpen(false)}
                                className="admin-mobile-drawer-close"
                                aria-label="Close navigation drawer"
                            >
                                ✕
                            </button>
                        </div>

                        <nav aria-label="Mobile Administration Navigation">
                            {renderNavLinks()}
                        </nav>

                        <div className="admin-sidebar-footer">
                            <div className="admin-user-info">
                                <div className="admin-user-details">
                                    <span className="admin-user-name">{auth.user?.name || 'Staff User'}</span>
                                    <span className="admin-user-role">{auth.user?.email}</span>
                                </div>
                                <span className={`admin-role-badge ${roleBadgeClass}`}>
                                    {roleDisplayName}
                                </span>
                            </div>

                            <button
                                type="button"
                                onClick={handleSignOut}
                                className="admin-sidebar-signout-btn"
                            >
                                Sign Out
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Main Content Area */}
            <div className="admin-main">
                {/* Topbar Header */}
                <header className="admin-topbar">
                    <div className="admin-topbar-left">
                        <button
                            type="button"
                            ref={toggleBtnRef}
                            onClick={() => setMobileDrawerOpen(true)}
                            className="admin-mobile-toggle"
                            aria-expanded={mobileDrawerOpen}
                            aria-controls="admin-mobile-drawer"
                            aria-label="Open navigation menu"
                        >
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <line x1="3" y1="12" x2="21" y2="12"></line>
                                <line x1="3" y1="6" x2="21" y2="6"></line>
                                <line x1="3" y1="18" x2="21" y2="18"></line>
                            </svg>
                        </button>

                        <Link href="/" className="btn btn-outline" style={{ minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)', padding: '0 var(--space-3)', fontSize: 'var(--font-size-xs)' }}>
                            Storefront
                        </Link>
                    </div>

                    <div className="admin-topbar-right">
                        <div className="admin-user-pill">
                            <span className="admin-user-pill-name">{auth.user?.name}</span>
                            <span className={`admin-role-badge ${roleBadgeClass}`}>
                                {roleDisplayName}
                            </span>
                        </div>
                    </div>
                </header>

                {/* Main Content Viewport */}
                <main id="main-content" className="admin-content" tabIndex={-1}>
                    {/* Flash Notifications */}
                    {flashVisible && flash?.success && (
                        <div className="alert alert-success" role="alert" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                            <span>{flash.success}</span>
                            <button
                                type="button"
                                onClick={() => setFlashVisible(false)}
                                style={{ background: 'none', border: 'none', cursor: 'pointer', fontWeight: 'bold' }}
                                aria-label="Dismiss message"
                            >
                                ✕
                            </button>
                        </div>
                    )}

                    {flashVisible && flash?.error && (
                        <div className="alert alert-danger" role="alert" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                            <span>{flash.error}</span>
                            <button
                                type="button"
                                onClick={() => setFlashVisible(false)}
                                style={{ background: 'none', border: 'none', cursor: 'pointer', fontWeight: 'bold' }}
                                aria-label="Dismiss error"
                            >
                                ✕
                            </button>
                        </div>
                    )}

                    {children}
                </main>

                {/* Admin Footer */}
                <footer className="admin-footer">
                    <div>
                        <strong>{brand.name}</strong> — {brand.positioning}
                    </div>
                    <div>
                        <span>{brand.location}</span> • <span>v1.0 Production Platform</span>
                    </div>
                </footer>
            </div>
        </div>
    );
}
