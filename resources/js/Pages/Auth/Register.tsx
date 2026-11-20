import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    flash?: {
        error?: string;
        success?: string;
    };
    errors?: Record<string, string>;
}

export default function Register({ flash, errors: propErrors }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/register');
    };

    return (
        <div style={{ minHeight: '100vh', display: 'flex', flexDirection: 'column', backgroundColor: 'var(--color-surface-alt)' }}>
            <Head title="Create Customer Account | ASATECHUB" />

            {/* Corporate Authentication Header */}
            <header
                style={{
                    background: 'var(--color-surface)',
                    borderBottom: '1px solid var(--color-border)',
                    padding: '0.75rem 1.25rem',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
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
                        maxWidth: '480px',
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
                        <h1 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0.25rem 0 0' }}>
                            Create Customer Account
                        </h1>
                        <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', margin: 0 }}>
                            Join ASATECHUB to manage orders, track repairs, and enjoy seamless checkout.
                        </p>
                    </div>

                    <div className="card-body" style={{ padding: '1.5rem' }}>
                        {flash?.error && (
                            <div className="danger-box" role="alert" style={{ marginBottom: '1rem', padding: '0.75rem', backgroundColor: '#FEF2F2', border: '1px solid #FECACA', borderRadius: 'var(--radius-sm)', color: 'var(--color-danger)', fontSize: '0.875rem' }}>
                                {flash.error}
                            </div>
                        )}

                        <form onSubmit={handleSubmit} noValidate>
                            {/* Full Name */}
                            <div className={`form-group ${errors.name ? 'has-error' : ''}`} style={{ marginBottom: '1rem' }}>
                                <label className="form-label required" htmlFor="name" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    Full Name
                                </label>
                                <input
                                    id="name"
                                    type="text"
                                    name="name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    className="form-input"
                                    style={{
                                        width: '100%',
                                        minHeight: 'var(--touch-target-min)',
                                        padding: '0.5rem 0.75rem',
                                        borderRadius: 'var(--radius-sm)',
                                        border: errors.name ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                        fontSize: '0.9375rem',
                                        boxSizing: 'border-box',
                                    }}
                                    required
                                    autoFocus
                                    placeholder="e.g. Ibrahim Musa"
                                />
                                {errors.name && (
                                    <span className="form-error" style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.name}
                                    </span>
                                )}
                            </div>

                            {/* Email Address */}
                            <div className={`form-group ${errors.email ? 'has-error' : ''}`} style={{ marginBottom: '1rem' }}>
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
                                    placeholder="name@example.com"
                                />
                                {errors.email && (
                                    <span className="form-error" style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.email}
                                    </span>
                                )}
                            </div>

                            {/* Mobile Phone Number */}
                            <div className={`form-group ${errors.phone ? 'has-error' : ''}`} style={{ marginBottom: '1rem' }}>
                                <label className="form-label required" htmlFor="phone" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    Phone Number (SMS / WhatsApp)
                                </label>
                                <input
                                    id="phone"
                                    type="tel"
                                    name="phone"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    className="form-input"
                                    style={{
                                        width: '100%',
                                        minHeight: 'var(--touch-target-min)',
                                        padding: '0.5rem 0.75rem',
                                        borderRadius: 'var(--radius-sm)',
                                        border: errors.phone ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                        fontSize: '0.9375rem',
                                        boxSizing: 'border-box',
                                    }}
                                    required
                                    placeholder="e.g. 08012345678"
                                />
                                {errors.phone && (
                                    <span className="form-error" style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.phone}
                                    </span>
                                )}
                            </div>

                            {/* Password */}
                            <div className={`form-group ${errors.password ? 'has-error' : ''}`} style={{ marginBottom: '1rem' }}>
                                <label className="form-label required" htmlFor="password" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    Password (minimum 8 characters)
                                </label>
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
                                    placeholder="Create a strong password"
                                />
                                {errors.password && (
                                    <span className="form-error" style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.password}
                                    </span>
                                )}
                            </div>

                            {/* Password Confirmation */}
                            <div className={`form-group ${errors.password_confirmation ? 'has-error' : ''}`} style={{ marginBottom: '1.25rem' }}>
                                <label className="form-label required" htmlFor="password_confirmation" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    Confirm Password
                                </label>
                                <input
                                    id="password_confirmation"
                                    type="password"
                                    name="password_confirmation"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    className="form-input"
                                    style={{
                                        width: '100%',
                                        minHeight: 'var(--touch-target-min)',
                                        padding: '0.5rem 0.75rem',
                                        borderRadius: 'var(--radius-sm)',
                                        border: errors.password_confirmation ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                        fontSize: '0.9375rem',
                                        boxSizing: 'border-box',
                                    }}
                                    required
                                    placeholder="Re-enter your password"
                                />
                                {errors.password_confirmation && (
                                    <span className="form-error" style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.password_confirmation}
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
                                    width: '100%',
                                    transition: 'background-color 0.15s ease',
                                }}
                            >
                                {processing ? 'Creating Account...' : 'Create Customer Account'}
                            </button>

                            <div style={{ textAlign: 'center', marginTop: '1.25rem', paddingTop: '1rem', borderTop: '1px solid var(--color-border)', fontSize: '0.875rem' }}>
                                <span style={{ color: 'var(--color-muted)' }}>Already have an account? </span>
                                <Link href="/login" style={{ color: 'var(--color-blue)', fontWeight: 700, textDecoration: 'none' }}>
                                    Sign In →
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
