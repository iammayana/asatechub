import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    token: string;
    email: string;
}

export default function ResetPassword({ token, email }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        token,
        email: email || '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/reset-password');
    };

    return (
        <div style={{ minHeight: '100vh', display: 'flex', flexDirection: 'column', backgroundColor: 'var(--color-surface-alt)' }}>
            <Head title="Choose New Password | ASATECHUB" />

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
                            Set a New Password
                        </h1>
                        <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', margin: 0 }}>
                            Choose a strong password of at least 8 characters. Reset links expire after 60 minutes.
                        </p>
                    </div>

                    <div style={{ padding: '1.5rem' }}>
                        <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '1rem' }}>
                            <div>
                                <label htmlFor="rp-email" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    Account Email Address *
                                </label>
                                <input
                                    id="rp-email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    required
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

                            <div>
                                <label htmlFor="rp-password" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    New Password (min 8 characters) *
                                </label>
                                <input
                                    id="rp-password"
                                    type="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    required
                                    minLength={8}
                                    style={{
                                        width: '100%',
                                        minHeight: 'var(--touch-target-min)',
                                        padding: '0.5rem 0.75rem',
                                        borderRadius: 'var(--radius-sm)',
                                        border: errors.password ? '1px solid var(--color-danger)' : '1px solid var(--color-border)',
                                        boxSizing: 'border-box',
                                    }}
                                />
                                {errors.password && (
                                    <span style={{ color: 'var(--color-danger)', fontSize: '0.8125rem', marginTop: '0.25rem', display: 'block' }}>
                                        {errors.password}
                                    </span>
                                )}
                            </div>

                            <div>
                                <label htmlFor="rp-password-confirm" style={{ fontWeight: 600, fontSize: '0.875rem', marginBottom: '0.25rem', display: 'block' }}>
                                    Confirm New Password *
                                </label>
                                <input
                                    id="rp-password-confirm"
                                    type="password"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    required
                                    minLength={8}
                                    style={{
                                        width: '100%',
                                        minHeight: 'var(--touch-target-min)',
                                        padding: '0.5rem 0.75rem',
                                        borderRadius: 'var(--radius-sm)',
                                        border: '1px solid var(--color-border)',
                                        boxSizing: 'border-box',
                                    }}
                                />
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="btn btn-primary"
                                style={{ width: '100%', minHeight: 'var(--touch-target-min)', fontWeight: 700 }}
                            >
                                {processing ? 'Updating Password...' : 'Save New Password'}
                            </button>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    );
}
