import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    flash?: {
        error?: string;
        success?: string;
        info?: string;
    };
}

export default function ForgotPassword({ flash }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/forgot-password');
    };

    return (
        <div style={{ minHeight: '100vh', display: 'flex', flexDirection: 'column', backgroundColor: 'var(--color-surface-alt)' }}>
            <Head title="Forgot Password | ASATECHUB" />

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
                    href="/login"
                    style={{
                        fontSize: '0.875rem',
                        color: 'var(--color-blue)',
                        textDecoration: 'none',
                        fontWeight: 600,
                        display: 'inline-flex',
                        alignItems: 'center',
                        minHeight: 'var(--touch-target-min)',
                        minWidth: 'var(--touch-target-min)',
                    }}
                >
                    ← Back to Sign In
                </Link>
            </header>

            <main style={{ flex: '1 0 auto', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '2.5rem 1rem' }}>
                <div
                    className="card"
                    style={{
                        width: '100%',
                        maxWidth: '460px',
                        boxShadow: '0 8px 24px rgba(5, 11, 80, 0.08)',
                        borderRadius: 'var(--radius-md)',
                        backgroundColor: 'var(--color-surface)',
                        border: '1px solid var(--color-border)',
                    }}
                >
                    <div
                        style={{
                            textAlign: 'center',
                            padding: '1.5rem 1.5rem 1rem',
                            borderBottom: '1px solid var(--color-border)',
                        }}
                    >
                        <h1 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 0.35rem 0' }}>
                            Reset Your Password
                        </h1>
                        <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', margin: 0 }}>
                            Enter your registered email address and we will send a single-use reset link valid for 60 minutes.
                        </p>
                    </div>

                    <div style={{ padding: '1.5rem' }}>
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

                        <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '1rem' }}>
                            <div>
                                <label htmlFor="reset-email" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    Registered Email Address *
                                </label>
                                <input
                                    id="reset-email"
                                    type="email"
                                    name="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    required
                                    autoFocus
                                    placeholder="name@example.com"
                                    style={{
                                        width: '100%',
                                        minHeight: 'var(--touch-target-min)',
                                        padding: '0.5rem 0.75rem',
                                        borderRadius: 'var(--radius-sm)',
                                        border: errors.email ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                        boxSizing: 'border-box',
                                    }}
                                />
                                {errors.email && (
                                    <span style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.email}
                                    </span>
                                )}
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="btn btn-primary"
                                style={{ width: '100%', minHeight: 'var(--touch-target-min)', fontWeight: 700 }}
                            >
                                {processing ? 'Sending Reset Link...' : 'Send Password Reset Link'}
                            </button>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    );
}
