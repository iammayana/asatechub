import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    flash?: {
        error?: string;
        success?: string;
        info?: string;
    };
    errors?: Record<string, string>;
}

export default function Login({ flash, errors: propErrors }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/login');
    };

    return (
        <div style={{ minHeight: '100vh', display: 'flex', flexDirection: 'column', backgroundColor: 'var(--color-surface-alt)' }}>
            <Head title="Sign In | ASATECHUB" />

            {/* Corporate Authentication Header */}
            <header
                style={{
                    background: 'var(--color-surface)',
                    borderBottom: '1px solid var(--color-border)',
                    padding: '0.75rem 1.25rem',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    flexWrap: 'wrap',
                    gap: '0.5rem',
                }}
            >
                <Link href="/" className="brand-logo-link" aria-label="ASATECHUB Home">
                    <picture>
                        <source srcSet="/images/brand/asatechub-horizontal-no-tagline.webp" type="image/webp" />
                        <img
                            src="/images/brand/asatechub-horizontal-no-tagline.png"
                            alt="ASATECHUB"
                            className="brand-logo-img"
                            width={190}
                            height={36}
                            loading="eager"
                        />
                    </picture>
                </Link>
                <Link
                    href="/"
                    style={{
                        fontSize: '0.875rem',
                        color: 'var(--color-blue)',
                        textDecoration: 'none',
                        fontWeight: 600,
                        display: 'inline-flex',
                        alignItems: 'center',
                        minHeight: 'var(--touch-target-min)',
                        minWidth: 'var(--touch-target-min)',
                        gap: '4px',
                    }}
                >
                    ← Return to Storefront
                </Link>
            </header>

            {/* Authentication Form Container */}
            <main
                style={{
                    flex: '1 0 auto',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    padding: '2.5rem 1rem',
                }}
            >
                <div
                    className="card"
                    style={{
                        width: '100%',
                        maxWidth: '440px',
                        boxShadow: '0 8px 24px rgba(5, 11, 80, 0.08)',
                        borderRadius: 'var(--radius-md)',
                        backgroundColor: 'var(--color-surface)',
                        border: '1px solid var(--color-border)',
                    }}
                >
                    <div
                        className="card-header"
                        style={{
                            flexDirection: 'column',
                            alignItems: 'center',
                            textAlign: 'center',
                            gap: '0.5rem',
                            padding: '1.5rem 1.5rem 1rem',
                            borderBottom: '1px solid var(--color-border)',
                        }}
                    >
                        <Link href="/" className="brand-logo-link" aria-label="ASATECHUB Home" style={{ marginBottom: '0.25rem' }}>
                            <picture>
                                <source srcSet="/images/brand/asatechub-horizontal-no-tagline.webp" type="image/webp" />
                                <img
                                    src="/images/brand/asatechub-horizontal-no-tagline.png"
                                    alt="ASATECHUB"
                                    className="brand-logo-img"
                                    width={190}
                                    height={36}
                                    loading="eager"
                                />
                            </picture>
                        </Link>
                        <h1 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: 0 }}>
                            Sign In to ASATECHUB
                        </h1>
                        <span style={{ fontSize: '0.8125rem', color: 'var(--color-muted)' }}>
                            Access customer order services or authorized staff portals
                        </span>
                    </div>

                    <div className="card-body" style={{ padding: '1.5rem' }}>
                        {flash?.info && (
                            <div
                                className="alert alert-info"
                                role="status"
                                style={{
                                    marginBottom: '1rem',
                                    backgroundColor: '#EFF6FF',
                                    color: '#1D4ED8',
                                    border: '1px solid #BFDBFE',
                                    padding: '0.75rem 1rem',
                                    borderRadius: 'var(--radius-sm)',
                                    fontSize: '0.875rem',
                                    display: 'flex',
                                    alignItems: 'center',
                                    gap: '0.5rem',
                                }}
                            >
                                <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fillRule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clipRule="evenodd" />
                                </svg>
                                <span>{flash.info}</span>
                            </div>
                        )}

                        {flash?.success && (
                            <div className="alert alert-success" role="status" style={{ marginBottom: '1rem' }}>
                                {flash.success}
                            </div>
                        )}

                        {flash?.error && (
                            <div className="alert alert-danger" role="alert" style={{ marginBottom: '1rem' }}>
                                {flash.error}
                            </div>
                        )}

                        <form onSubmit={handleSubmit} className="stack" style={{ display: 'flex', flexDirection: 'column', gap: '1rem' }}>
                            <div className={`form-group ${errors.email ? 'has-error' : ''}`}>
                                <label className="form-label required" htmlFor="email" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    Email Address
                                </label>
                                <input
                                    id="email"
                                    type="email"
                                    name="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    className="form-input"
                                    style={{
                                        width: '100%',
                                        minHeight: 'var(--touch-target-min)',
                                        padding: '0.5rem 0.75rem',
                                        borderRadius: 'var(--radius-sm)',
                                        border: errors.email ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                        fontSize: '0.9375rem',
                                        boxSizing: 'border-box',
                                    }}
                                    required
                                    autoFocus
                                    placeholder="name@example.com"
                                />
                                {errors.email && (
                                    <span className="form-error" style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.email}
                                    </span>
                                )}
                            </div>

                            <div className={`form-group ${errors.password ? 'has-error' : ''}`}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem', gap: '0.5rem', flexWrap: 'wrap' }}>
                                    <label className="form-label required" htmlFor="password" style={{ fontWeight: 600, fontSize: '0.875rem', margin: 0, display: 'block' }}>
                                        Password
                                    </label>
                                    <Link
                                        href="/forgot-password"
                                        style={{
                                            fontSize: '0.8125rem',
                                            color: 'var(--color-blue)',
                                            fontWeight: 600,
                                            textDecoration: 'none',
                                            display: 'inline-flex',
                                            alignItems: 'center',
                                            minHeight: 'var(--touch-target-min)',
                                            minWidth: 'var(--touch-target-min)',
                                        }}
                                    >
                                        Forgot password?
                                    </Link>
                                </div>
                                <input
                                    id="password"
                                    type="password"
                                    name="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    className="form-input"
                                    style={{
                                        width: '100%',
                                        minHeight: 'var(--touch-target-min)',
                                        padding: '0.5rem 0.75rem',
                                        borderRadius: 'var(--radius-sm)',
                                        border: errors.password ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                        fontSize: '0.9375rem',
                                        boxSizing: 'border-box',
                                    }}
                                    required
                                    placeholder="Enter your password"
                                />
                                {errors.password && (
                                    <span className="form-error" style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.password}
                                    </span>
                                )}
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="btn btn-primary btn-block"
                                style={{
                                    marginTop: '0.5rem',
                                    minHeight: 'var(--touch-target-min)',
                                    fontWeight: 700,
                                    fontSize: '0.9375rem',
                                    background: 'var(--color-blue)',
                                    color: 'var(--color-surface)',
                                    border: 'none',
                                    borderRadius: 'var(--radius-sm)',
                                    cursor: processing ? 'not-allowed' : 'pointer',
                                    opacity: processing ? 0.7 : 1,
                                    display: 'flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    transition: 'background-color 0.15s ease',
                                }}
                            >
                                {processing ? 'Signing In...' : 'Sign In'}
                            </button>

                            <div style={{ textAlign: 'center', marginTop: '1.25rem', paddingTop: '1rem', borderTop: '1px solid var(--color-border)', fontSize: '0.875rem' }}>
                                <span style={{ color: 'var(--color-muted)' }}>New to ASATECHUB? </span>
                                <Link
                                    href="/register"
                                    style={{
                                        color: 'var(--color-blue)',
                                        fontWeight: 700,
                                        textDecoration: 'none',
                                        minHeight: 'var(--touch-target-min)',
                                        display: 'inline-flex',
                                        alignItems: 'center',
                                    }}
                                >
                                    Create a Customer Account →
                                </Link>
                            </div>
                        </form>
                    </div>

                    <div
                        className="card-footer"
                        style={{
                            textAlign: 'center',
                            padding: '1rem',
                            borderTop: '1px solid var(--color-border)',
                            background: 'var(--color-surface-alt)',
                            borderBottomLeftRadius: 'var(--radius-md)',
                            borderBottomRightRadius: 'var(--radius-md)',
                        }}
                    >
                        <Link
                            href="/"
                            className="text-small"
                            style={{
                                color: 'var(--color-blue)',
                                textDecoration: 'none',
                                fontWeight: 600,
                                fontSize: '0.875rem',
                                minHeight: 'var(--touch-target-min)',
                                display: 'inline-flex',
                                alignItems: 'center',
                            }}
                        >
                            ← Return to Storefront
                        </Link>
                    </div>
                </div>
            </main>

            {/* Corporate Authentication Footer */}
            <footer
                style={{
                    background: 'var(--color-surface)',
                    borderTop: '1px solid var(--color-border)',
                    padding: '1.25rem 1rem',
                    fontSize: '0.8125rem',
                    color: 'var(--color-muted)',
                }}
            >
                <div
                    style={{
                        maxWidth: 'var(--container-max)',
                        margin: '0 auto',
                        display: 'flex',
                        flexWrap: 'wrap',
                        justifyContent: 'space-between',
                        alignItems: 'center',
                        gap: '0.5rem',
                    }}
                >
                    <div>
                        © 2026 ASATECHUB. Technology • Reliability • Customer Satisfaction.
                    </div>
                    <div>
                        Official Domain: <code>asatechub.com</code> • Kaduna State, Nigeria
                    </div>
                </div>
            </footer>
        </div>
    );
}
