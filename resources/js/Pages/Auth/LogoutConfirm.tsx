import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    user?: {
        name: string;
        email: string;
        is_staff: boolean;
    };
}

export default function LogoutConfirm({ user }: Props) {
    const { post, processing } = useForm();

    const handleConfirmLogout = (e: React.FormEvent) => {
        e.preventDefault();
        post('/logout');
    };

    return (
        <div style={{ minHeight: '100vh', display: 'flex', flexDirection: 'column', backgroundColor: 'var(--color-surface-alt)' }}>
            <Head title="Confirm Sign Out | ASATECHUB" />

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

            {/* Logout Confirmation Container */}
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
                        textAlign: 'center',
                    }}
                >
                    <div style={{ padding: '2rem 1.5rem 1.5rem' }}>
                        <div
                            style={{
                                width: '56px',
                                height: '56px',
                                borderRadius: '50%',
                                backgroundColor: '#EFF6FF',
                                color: 'var(--color-blue)',
                                display: 'inline-flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                fontSize: '24px',
                                marginBottom: '1rem',
                            }}
                        >
                            🚪
                        </div>

                        <h1 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 0.5rem 0' }}>
                            Confirm Sign Out
                        </h1>

                        <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', margin: '0 0 1.5rem 0', lineHeight: 1.5 }}>
                            You are signed in as <strong>{user?.name || 'User'}</strong> ({user?.email}).
                            Are you sure you want to end your current session?
                        </p>

                        <form onSubmit={handleConfirmLogout}>
                            <div style={{ display: 'flex', flexDirection: 'column', gap: '0.75rem' }}>
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="btn btn-primary btn-block"
                                    style={{
                                        minHeight: 'var(--touch-target-min)',
                                        fontWeight: 700,
                                        fontSize: '0.9375rem',
                                        background: 'var(--color-danger)',
                                        color: 'var(--color-surface)',
                                        border: 'none',
                                        borderRadius: 'var(--radius-sm)',
                                        cursor: processing ? 'not-allowed' : 'pointer',
                                        opacity: processing ? 0.7 : 1,
                                        width: '100%',
                                    }}
                                >
                                    {processing ? 'Signing Out...' : 'Yes, Sign Out'}
                                </button>

                                <Link
                                    href={user?.is_staff ? '/admin/dashboard' : '/customer/dashboard'}
                                    className="btn btn-secondary btn-block"
                                    style={{
                                        minHeight: 'var(--touch-target-min)',
                                        fontWeight: 600,
                                        fontSize: '0.875rem',
                                        color: 'var(--color-ink)',
                                        backgroundColor: 'var(--color-surface)',
                                        border: '1px solid var(--color-border)',
                                        borderRadius: 'var(--radius-sm)',
                                        textDecoration: 'none',
                                        display: 'inline-flex',
                                        alignItems: 'center',
                                        justifyContent: 'center',
                                        width: '100%',
                                        boxSizing: 'border-box',
                                    }}
                                >
                                    Cancel & Return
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
