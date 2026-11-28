import React, { useState, useEffect, useRef } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import StorefrontLayout from './StorefrontLayout';

export type CustomerDestination =
    | 'overview'
    | 'orders'
    | 'services'
    | 'addresses'
    | 'support'
    | 'profile';

interface CustomerLayoutProps {
    children: React.ReactNode;
    activeDestination: CustomerDestination;
    title?: string;
    subtitle?: string;
}

interface SharedPageProps {
    [key: string]: unknown;
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            phone?: string | null;
        } | null;
        role_slug?: string;
    };
    flash?: {
        success?: string;
        error?: string;
    };
}

export default function CustomerLayout({
    children,
    activeDestination,
    title = 'Customer Portal',
    subtitle,
}: CustomerLayoutProps) {
    const { auth, flash } = usePage<SharedPageProps>().props;
    const [mobileDrawerOpen, setMobileDrawerOpen] = useState(false);
    const drawerRef = useRef<HTMLDivElement>(null);
    const closeBtnRef = useRef<HTMLButtonElement>(null);
    const toggleBtnRef = useRef<HTMLButtonElement>(null);

    const userName = auth.user?.name || 'Customer';
    const userEmail = auth.user?.email || '';

    // Navigation items with clean SVG icons
    const navItems: { id: CustomerDestination; label: string; href: string; icon: React.ReactNode }[] = [
        {
            id: 'overview',
            label: 'Overview',
            href: '/customer/dashboard',
            icon: (
                <svg className="customer-nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                </svg>
            ),
        },
        {
            id: 'orders',
            label: 'My Orders',
            href: '/customer/orders',
            icon: (
                <svg className="customer-nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                </svg>
            ),
        },
        {
            id: 'services',
            label: 'Repairs & Services',
            href: '/customer/services',
            icon: (
                <svg className="customer-nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                </svg>
            ),
        },
        {
            id: 'addresses',
            label: 'Addresses',
            href: '/customer/addresses',
            icon: (
                <svg className="customer-nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
            ),
        },
        {
            id: 'support',
            label: 'Support',
            href: '/customer/support',
            icon: (
                <svg className="customer-nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                </svg>
            ),
        },
        {
            id: 'profile',
            label: 'Profile / Security',
            href: '/customer/profile',
            icon: (
                <svg className="customer-nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
            ),
        },
    ];

    // Accessibility & Focus Management for Mobile Drawer
    useEffect(() => {
        if (!mobileDrawerOpen) return;

        closeBtnRef.current?.focus();

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                setMobileDrawerOpen(false);
                toggleBtnRef.current?.focus();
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
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [mobileDrawerOpen]);

    const activeItem = navItems.find((item) => item.id === activeDestination);

    return (
        <StorefrontLayout>
            <Head title={`${title} | ASATECHUB Customer Portal`} />

            <div className="customer-portal-wrap">
                {/* Mobile Portal Navigation Bar */}
                <div className="customer-mobile-bar">
                    <div>
                        <div style={{ fontSize: '11px', color: '#94A3B8', textTransform: 'uppercase', letterSpacing: '0.04em', fontWeight: 700 }}>
                            Customer Portal
                        </div>
                        <div style={{ fontSize: '15px', fontWeight: 800, color: '#FFFFFF', marginTop: '2px' }}>
                            {activeItem?.label || 'Account'}
                        </div>
                    </div>

                    <button
                        ref={toggleBtnRef}
                        type="button"
                        className="customer-mobile-menu-btn"
                        onClick={() => setMobileDrawerOpen(true)}
                        aria-expanded={mobileDrawerOpen}
                        aria-controls="customer-mobile-drawer"
                        aria-label="Open Account Navigation Menu"
                    >
                        <svg style={{ width: '16px', height: '16px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                        <span>Account Menu</span>
                    </button>
                </div>

                {/* Mobile Drawer Overlay */}
                {mobileDrawerOpen && (
                    <div
                        className="customer-drawer-backdrop"
                        role="dialog"
                        aria-modal="true"
                        aria-label="Customer Account Navigation"
                        onClick={(e) => {
                            if (e.target === e.currentTarget) {
                                setMobileDrawerOpen(false);
                                toggleBtnRef.current?.focus();
                            }
                        }}
                    >
                        <div
                            ref={drawerRef}
                            id="customer-mobile-drawer"
                            className="customer-drawer-content"
                        >
                            <div className="customer-drawer-header">
                                <div>
                                    <h3 style={{ margin: 0, fontSize: '1.125rem', fontWeight: 800, color: '#FFFFFF' }}>
                                        My Account
                                    </h3>
                                    <p style={{ margin: '2px 0 0 0', fontSize: '12px', color: '#94A3B8' }}>
                                        {userName}
                                    </p>
                                </div>
                                <button
                                    ref={closeBtnRef}
                                    type="button"
                                    className="customer-drawer-close"
                                    onClick={() => {
                                        setMobileDrawerOpen(false);
                                        toggleBtnRef.current?.focus();
                                    }}
                                    aria-label="Close Account Menu"
                                >
                                    ✕
                                </button>
                            </div>

                            <nav aria-label="Mobile Customer Account Menu">
                                <ul className="customer-nav-list">
                                    {navItems.map((item) => {
                                        const isActive = item.id === activeDestination;
                                        return (
                                            <li key={item.id} className="customer-nav-item">
                                                <Link
                                                    href={item.href}
                                                    className={`customer-nav-link ${isActive ? 'active' : ''}`}
                                                    onClick={() => setMobileDrawerOpen(false)}
                                                >
                                                    {item.icon}
                                                    <span>{item.label}</span>
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </nav>

                            <div style={{ marginTop: 'auto', paddingTop: '1.5rem' }}>
                                <Link
                                    href="/logout"
                                    className="customer-logout-btn"
                                    onClick={() => setMobileDrawerOpen(false)}
                                >
                                    <svg style={{ width: '16px', height: '16px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                    </svg>
                                    <span>Sign Out</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                )}

                {/* 2-Column Portal Grid: Desktop Sidebar + Content */}
                <div className="customer-portal-grid">
                    {/* Dedicated Desktop Account Sidebar */}
                    <aside className="customer-sidebar desktop-only" aria-label="Customer Account Navigation">
                        <div className="customer-sidebar-header">
                            <h2 className="customer-sidebar-title">
                                <svg style={{ width: '18px', height: '18px', color: 'var(--color-cyan)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>My Account</span>
                            </h2>
                            <p className="customer-sidebar-user" title={userEmail}>
                                {userName}
                            </p>
                        </div>

                        <nav aria-label="Customer Account Links">
                            <ul className="customer-nav-list">
                                {navItems.map((item) => {
                                    const isActive = item.id === activeDestination;
                                    return (
                                        <li key={item.id} className="customer-nav-item">
                                            <Link
                                                href={item.href}
                                                className={`customer-nav-link ${isActive ? 'active' : ''}`}
                                            >
                                                {item.icon}
                                                <span>{item.label}</span>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        </nav>

                        <div className="customer-sidebar-footer">
                            <Link href="/logout" className="customer-logout-btn">
                                <svg style={{ width: '16px', height: '16px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                </svg>
                                <span>Sign Out</span>
                            </Link>
                        </div>
                    </aside>

                    {/* Main Customer Portal Content Canvas */}
                    <main className="customer-portal-content">
                        {flash?.success && (
                            <div className="portal-advisory-banner" style={{ background: '#F0FDF4', borderColor: '#BBF7D0', color: '#166534' }}>
                                <strong>Success:</strong> {flash.success}
                            </div>
                        )}
                        {flash?.error && (
                            <div className="portal-advisory-banner" style={{ background: '#FEF2F2', borderColor: '#FECACA', color: '#991B1B' }}>
                                <strong>Error:</strong> {flash.error}
                            </div>
                        )}

                        {children}
                    </main>
                </div>
            </div>
        </StorefrontLayout>
    );
}
