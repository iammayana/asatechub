import React from 'react';
import { Head, Link, router } from '@inertiajs/react';

interface Role {
    id: number;
    name: string;
    slug: string;
    description: string;
}

interface User {
    id: number;
    name: string;
    email: string;
    role?: Role;
}

interface Category {
    id: number;
    name: string;
    slug: string;
    description: string;
    is_active: boolean;
}

interface LaunchSetting {
    key: string;
    group: string;
    status: 'configured' | 'missing';
    is_secret: boolean;
    display_value: string;
    description: string;
}

interface Decision {
    decision_key: string;
    title: string;
    status: 'unsigned' | 'signed_off';
    governing_spec: string;
    chosen_option?: string;
}

interface AuditLogItem {
    id: number;
    event: string;
    auditable_type: string;
    user_name: string;
    user_role: string;
    created_at: string;
}

interface ReadinessGate {
    is_ready: boolean;
    summary: {
        total_mandatory_settings: number;
        configured_settings: number;
        missing_settings: number;
        total_decisions: number;
        signed_off_decisions: number;
        unsigned_decisions: number;
    };
    missing_settings: string[];
    unsigned_decisions: string[];
}

interface Props {
    auth: {
        user?: User;
        role_slug?: string;
        is_owner: boolean;
        is_sales: boolean;
        is_technician: boolean;
        is_staff: boolean;
        is_customer: boolean;
    };
    brand: {
        name: string;
        domain: string;
        tagline: string;
        positioning: string;
    };
    gate: ReadinessGate;
    categories: Category[];
    launchSettings: LaunchSetting[];
    decisions: Decision[];
    recentAudits: AuditLogItem[];
    flash?: {
        success?: string;
        error?: string;
    };
}

export default function Foundation({
    auth,
    brand,
    gate,
    categories,
    launchSettings,
    decisions,
    recentAudits,
    flash,
}: Props) {
    const handleQuickLogin = (email: string) => {
        router.post('/login', {
            email,
            password: 'Password123!',
        });
    };

    const handleLogout = () => {
        router.post('/logout');
    };

    return (
        <>
            <Head title="Phase 0 Foundation & Scaffolding" />

            {/* Header */}
            <header className="app-header">
                <div className="container">
                    <div className="navbar">
                        <div className="stack stack-sm">
                            <span className="brand-wordmark">
                                ASATECH<span className="brand-accent">UB</span>
                            </span>
                            <span className="brand-tagline">{brand.tagline}</span>
                        </div>

                        <div className="cluster">
                            {auth.user ? (
                                <div className="cluster">
                                    <span className="admin-header-badge">
                                        Role: {auth.role_slug || 'Customer'} ({auth.user.name})
                                    </span>
                                    <button
                                        type="button"
                                        onClick={handleLogout}
                                        className="btn btn-outline btn-sm"
                                        style={{ color: '#FFFFFF', borderColor: '#FFFFFF' }}
                                    >
                                        Log Out
                                    </button>
                                </div>
                            ) : (
                                <Link href="/login" className="btn btn-primary btn-sm">
                                    Sign In
                                </Link>
                            )}
                        </div>
                    </div>
                </div>
            </header>

            {/* Main Content */}
            <main className="app-main">
                <div className="container">
                    {flash?.success && (
                        <div className="alert alert-success" role="alert">
                            {flash.success}
                        </div>
                    )}
                    {flash?.error && (
                        <div className="alert alert-danger" role="alert">
                            {flash.error}
                        </div>
                    )}

                    {/* Go-Live Readiness Gate Banner */}
                    <section
                        className={`readiness-banner ${gate.is_ready ? 'is-ready' : 'is-blocked'}`}
                        aria-labelledby="gate-heading"
                    >
                        <div>
                            <h2 id="gate-heading" style={{ fontSize: '1.25rem', marginBottom: '0.25rem' }}>
                                Go-Live Readiness Gate:{' '}
                                {gate.is_ready ? 'READY FOR STAGING' : 'BLOCKED (Launch Safety Enforced)'}
                            </h2>
                            <p style={{ margin: 0, fontSize: '0.875rem' }}>
                                Missing <strong>{gate.summary.missing_settings}</strong> mandatory launch
                                settings and <strong>{gate.summary.unsigned_decisions}</strong> unsigned operational
                                decisions. Go-live gate fails while any launch blocker is Missing.
                            </p>
                        </div>
                        <span className="readiness-status-badge">
                            {gate.is_ready ? 'Gate Open' : 'Gate Locked'}
                        </span>
                    </section>

                    {/* Quick Role Switcher for Phase 0 Verification */}
                    <div className="card" style={{ marginBottom: '1.5rem' }}>
                        <div className="card-header">
                            <h3 className="card-title">Phase 0 Role & Authorization Simulator</h3>
                            <span className="badge badge-info">3 Staff Roles + Customer</span>
                        </div>
                        <div className="card-body">
                            <p className="text-small text-muted" style={{ marginBottom: '1rem' }}>
                                <em>AGENTS.md §4:</em> Exactly three staff roles: <code>Owner</code>,{' '}
                                <code>Sales</code>, <code>Technician</code>. Server-side authorization is mandatory
                                on routes and actions; UI hiding alone is never authorization.
                            </p>
                            <div className="role-switcher-grid">
                                <div className={`role-card ${auth.role_slug === 'owner' ? 'is-current' : ''}`}>
                                    <div>
                                        <div className="cluster-between">
                                            <strong>Owner</strong>
                                            {auth.role_slug === 'owner' && (
                                                <span className="badge badge-success">Active</span>
                                            )}
                                        </div>
                                        <p className="text-small text-muted" style={{ margin: '0.5rem 0' }}>
                                            Full authority: Bank details, staff roles, refunds, stock approval.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => handleQuickLogin('owner@asatechub.local')}
                                        className="btn btn-primary btn-sm btn-block"
                                    >
                                        Switch to Owner
                                    </button>
                                </div>

                                <div className={`role-card ${auth.role_slug === 'sales' ? 'is-current' : ''}`}>
                                    <div>
                                        <div className="cluster-between">
                                            <strong>Sales</strong>
                                            {auth.role_slug === 'sales' && (
                                                <span className="badge badge-success">Active</span>
                                            )}
                                        </div>
                                        <p className="text-small text-muted" style={{ margin: '0.5rem 0' }}>
                                            Payment verification, stock entry. No refund execution, no bank config.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => handleQuickLogin('sales@asatechub.local')}
                                        className="btn btn-secondary btn-sm btn-block"
                                    >
                                        Switch to Sales
                                    </button>
                                </div>

                                <div className={`role-card ${auth.role_slug === 'technician' ? 'is-current' : ''}`}>
                                    <div>
                                        <div className="cluster-between">
                                            <strong>Technician</strong>
                                            {auth.role_slug === 'technician' && (
                                                <span className="badge badge-success">Active</span>
                                            )}
                                        </div>
                                        <p className="text-small text-muted" style={{ margin: '0.5rem 0' }}>
                                            Assigned repair jobs only. No bank, cost, quotes, refunds, or reports.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => handleQuickLogin('technician@asatechub.local')}
                                        className="btn btn-secondary btn-sm btn-block"
                                    >
                                        Switch to Technician
                                    </button>
                                </div>

                                <div className={`role-card ${auth.is_customer ? 'is-current' : ''}`}>
                                    <div>
                                        <div className="cluster-between">
                                            <strong>Customer</strong>
                                            {auth.is_customer && (
                                                <span className="badge badge-success">Active</span>
                                            )}
                                        </div>
                                        <p className="text-small text-muted" style={{ margin: '0.5rem 0' }}>
                                            End user / buyer. No administrative or staff endpoint access.
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => handleQuickLogin('customer@asatechub.local')}
                                        className="btn btn-secondary btn-sm btn-block"
                                    >
                                        Switch to Customer
                                    </button>
                                </div>
                            </div>

                            {/* Guarded Route Smoke Test Links */}
                            <div style={{ marginTop: '1.25rem', paddingTop: '1rem', borderTop: '1px solid var(--border-default)' }}>
                                <h4 style={{ fontSize: '0.875rem', marginBottom: '0.5rem' }}>
                                    Server-Side Authorization Route Verification (Click to test HTTP response):
                                </h4>
                                <div className="cluster">
                                    <a
                                        href="/admin/bank-settings"
                                        target="_blank"
                                        rel="noreferrer"
                                        className="btn btn-outline btn-sm"
                                    >
                                        Test Bank Settings (Owner only)
                                    </a>
                                    <a
                                        href="/admin/payment-verification"
                                        target="_blank"
                                        rel="noreferrer"
                                        className="btn btn-outline btn-sm"
                                    >
                                        Test Payment Verification (Owner + Sales)
                                    </a>
                                    <a
                                        href="/admin/technician/jobs"
                                        target="_blank"
                                        rel="noreferrer"
                                        className="btn btn-outline btn-sm"
                                    >
                                        Test Technician Workbench (Technician only)
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Brand Tokens & Modular CSS Verification */}
                    <div className="card" style={{ marginBottom: '1.5rem' }}>
                        <div className="card-header">
                            <h3 className="card-title">Brand Tokens & Modular CSS Architecture</h3>
                            <span className="badge badge-success">Vanilla CSS (AGENTS.md §11)</span>
                        </div>
                        <div className="card-body">
                            <p className="text-small text-muted">
                                Standardized CSS variables defined in <code>tokens.css</code> and semantic mappings in{' '}
                                <code>variables.css</code>. No Tailwind, Bootstrap, or CSS-in-JS dependencies.
                            </p>
                            <div className="color-swatch-grid">
                                <div
                                    className="color-swatch"
                                    style={{ backgroundColor: 'var(--color-navy)', color: '#FFFFFF' }}
                                >
                                    Navy #050B50
                                </div>
                                <div
                                    className="color-swatch"
                                    style={{ backgroundColor: 'var(--color-blue)', color: '#FFFFFF' }}
                                >
                                    Blue #0737A6
                                </div>
                                <div
                                    className="color-swatch"
                                    style={{ backgroundColor: 'var(--color-cyan)', color: 'var(--color-ink)' }}
                                >
                                    Cyan #00C8F8
                                </div>
                                <div
                                    className="color-swatch"
                                    style={{ backgroundColor: 'var(--color-ink)', color: '#FFFFFF' }}
                                >
                                    Ink #0F172A
                                </div>
                                <div
                                    className="color-swatch"
                                    style={{ backgroundColor: 'var(--color-muted)', color: '#FFFFFF' }}
                                >
                                    Muted #64748B
                                </div>
                                <div
                                    className="color-swatch"
                                    style={{ backgroundColor: 'var(--color-surface)', color: 'var(--color-ink)' }}
                                >
                                    Surface #FFFFFF
                                </div>
                                <div
                                    className="color-swatch"
                                    style={{ backgroundColor: 'var(--color-surface-alt)', color: 'var(--color-ink)' }}
                                >
                                    Surface Alt #F8FAFC
                                </div>
                                <div
                                    className="color-swatch"
                                    style={{ backgroundColor: 'var(--color-border)', color: 'var(--color-ink)' }}
                                >
                                    Border #E2E8F0
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Two-Column Grid: Launch Settings & Decisions */}
                    <div className="layout-split" style={{ marginBottom: '1.5rem' }}>
                        {/* Launch Settings */}
                        <div className="card">
                            <div className="card-header">
                                <h3 className="card-title">Owner Launch Setup Fields</h3>
                                <span className="badge badge-danger">
                                    {gate.summary.missing_settings} Missing
                                </span>
                            </div>
                            <div className="card-body" style={{ padding: 0 }}>
                                <div className="table-container" style={{ margin: 0, border: 'none' }}>
                                    <table className="table">
                                        <thead>
                                            <tr>
                                                <th>Field Key</th>
                                                <th>Status</th>
                                                <th>Current Value</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {launchSettings.map((item) => (
                                                <tr key={item.key}>
                                                    <td>
                                                        <code>{item.key}</code>
                                                        <div className="text-small text-muted">
                                                            {item.description}
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span
                                                            className={`badge ${
                                                                item.status === 'configured'
                                                                    ? 'badge-success'
                                                                    : 'badge-danger'
                                                            }`}
                                                        >
                                                            {item.status}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <code>{item.display_value}</code>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        {/* Operational Decisions */}
                        <div className="card">
                            <div className="card-header">
                                <h3 className="card-title">DECISIONS-SPEC.md Register</h3>
                                <span className="badge badge-warning">
                                    {gate.summary.unsigned_decisions} Unsigned
                                </span>
                            </div>
                            <div className="card-body" style={{ padding: 0 }}>
                                <div className="table-container" style={{ margin: 0, border: 'none' }}>
                                    <table className="table">
                                        <thead>
                                            <tr>
                                                <th>Decision</th>
                                                <th>Status</th>
                                                <th>Spec</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {decisions.map((dec) => (
                                                <tr key={dec.decision_key}>
                                                    <td>
                                                        <strong>{dec.decision_key}</strong>
                                                        <div className="text-small text-muted">{dec.title}</div>
                                                    </td>
                                                    <td>
                                                        <span
                                                            className={`badge ${
                                                                dec.status === 'signed_off'
                                                                    ? 'badge-success'
                                                                    : 'badge-warning'
                                                            }`}
                                                        >
                                                            {dec.status}
                                                        </span>
                                                    </td>
                                                    <td className="text-small text-muted">
                                                        {dec.governing_spec}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Product Categories & Append-Only Audit Log */}
                    <div className="layout-split">
                        {/* 6 Seeded Taxonomy Categories */}
                        <div className="card">
                            <div className="card-header">
                                <h3 className="card-title">Product Taxonomy Categories</h3>
                                <span className="badge badge-info">{categories.length} Seeded</span>
                            </div>
                            <div className="card-body">
                                <p className="text-small text-muted">
                                    <em>AGENTS.md §2:</em> Laptops, desktops, projectors, printers, accessories,
                                    and ICT equipment. Do not advertise unapproved categories.
                                </p>
                                <div className="cluster">
                                    {categories.map((cat) => (
                                        <span key={cat.slug} className="badge badge-muted" style={{ padding: '6px 12px' }}>
                                            {cat.name}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        </div>

                        {/* Append-Only Audit Trail */}
                        <div className="card">
                            <div className="card-header">
                                <h3 className="card-title">Immutable Audit Trail</h3>
                                <span className="badge badge-success">Append-Only</span>
                            </div>
                            <div className="card-body" style={{ padding: 0 }}>
                                <div className="table-container" style={{ margin: 0, border: 'none' }}>
                                    <table className="table">
                                        <thead>
                                            <tr>
                                                <th>Event</th>
                                                <th>Actor</th>
                                                <th>Recorded At</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {recentAudits.length === 0 ? (
                                                <tr>
                                                    <td colSpan={3} className="text-center text-muted" style={{ padding: '1.5rem' }}>
                                                        No audit records logged yet.
                                                    </td>
                                                </tr>
                                            ) : (
                                                recentAudits.map((log) => (
                                                    <tr key={log.id}>
                                                        <td>
                                                            <strong>{log.event}</strong>
                                                            <div className="text-small text-muted">
                                                                {log.auditable_type}
                                                            </div>
                                                        </td>
                                                        <td>
                                                            {log.user_name}
                                                            <span className="badge badge-muted" style={{ marginLeft: '4px' }}>
                                                                {log.user_role}
                                                            </span>
                                                        </td>
                                                        <td className="text-small text-muted">
                                                            {log.created_at}
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>

            {/* Footer */}
            <footer className="app-footer">
                <div className="container">
                    <div className="cluster-between">
                        <div>
                            <span className="brand-wordmark" style={{ fontSize: '1.125rem' }}>
                                ASATECH<span className="brand-accent">UB</span>
                            </span>
                            <p style={{ margin: 0, fontSize: '0.75rem', opacity: 0.8 }}>
                                {brand.positioning} • Kaduna State, Nigeria
                            </p>
                        </div>
                        <span className="sample-watermark">Phase 0 Scaffolding — Local Dev</span>
                    </div>
                </div>
            </footer>
        </>
    );
}
