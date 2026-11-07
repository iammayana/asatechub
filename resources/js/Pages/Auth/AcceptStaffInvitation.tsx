import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

interface InvitationDetails {
    name: string;
    email: string;
    role_name?: string;
    role_display: string;
    expires_at?: string;
}

interface AcceptStaffInvitationProps {
    isValid: boolean;
    errorMessage?: string;
    invitation?: InvitationDetails;
}

export default function AcceptStaffInvitation({
    isValid,
    errorMessage,
    invitation,
}: AcceptStaffInvitationProps) {
    const [clientError, setClientError] = useState<string | null>(null);

    const form = useForm({
        password: '',
        password_confirmation: '',
        phone: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setClientError(null);

        if (form.data.password.length < 8) {
            setClientError('Password must be at least 8 characters in length.');
            return;
        }

        if (form.data.password !== form.data.password_confirmation) {
            setClientError('Password confirmation does not match.');
            return;
        }

        // Post to the current URL pathname safely
        form.post(window.location.pathname, {
            preserveScroll: true,
        });
    };

    return (
        <div style={{ minHeight: '100vh', backgroundColor: 'var(--color-surface-alt, #F8FAFC)', display: 'flex', flexDirection: 'column', justifyContent: 'center', alignItems: 'center', padding: 'var(--space-4, 16px)' }}>
            <Head title="Staff Account Activation — ASATECHUB" />

            {/* Brand Header */}
            <div style={{ textAlign: 'center', marginBottom: 'var(--space-6, 24px)' }}>
                <div style={{ display: 'inline-flex', alignItems: 'center', gap: '8px', marginBottom: '8px' }}>
                    <span style={{ fontSize: '28px', fontWeight: '800', color: 'var(--color-navy, #050B50)', letterSpacing: '-0.5px' }}>
                        ASATECH<span style={{ color: 'var(--color-cyan, #00C8F8)' }}>UB</span>
                    </span>
                </div>
                <p style={{ margin: 0, fontSize: '14px', color: 'var(--color-muted, #64748B)', fontWeight: '500' }}>
                    Technology • Reliability • Customer Satisfaction
                </p>
            </div>

            {/* Main Card */}
            <div
                className="card"
                style={{
                    width: '100%',
                    maxWidth: '480px',
                    padding: 'var(--space-6, 24px)',
                    backgroundColor: 'var(--color-surface, #FFFFFF)',
                    border: '1px solid var(--color-border, #E2E8F0)',
                    borderRadius: 'var(--radius-lg, 16px)',
                    boxShadow: '0 10px 25px -5px rgba(15, 23, 42, 0.05)',
                }}
            >
                {!isValid ? (
                    <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '12px', marginBottom: '16px', color: 'var(--color-danger, #B91C1C)' }}>
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="15" y1="9" x2="9" y2="15"></line>
                                <line x1="9" y1="9" x2="15" y2="15"></line>
                            </svg>
                            <h2 style={{ margin: 0, fontSize: '18px', fontWeight: '700', color: 'var(--color-ink, #0F172A)' }}>
                                Invitation Link Inactive
                            </h2>
                        </div>
                        <div style={{ backgroundColor: '#FEF2F2', border: '1px solid #FECACA', borderRadius: '8px', padding: '14px', color: '#991B1B', fontSize: '14px', lineHeight: '1.5', marginBottom: '20px' }}>
                            {errorMessage || 'This invitation link is invalid, expired, or has already been used.'}
                        </div>
                        <p style={{ fontSize: '13px', color: 'var(--color-muted, #64748B)', marginBottom: '24px', lineHeight: '1.5' }}>
                            If you believe this is an error, please contact the ASATECHUB Business Owner to request a fresh invitation link.
                        </p>
                        <div style={{ display: 'flex', gap: '12px' }}>
                            <Link
                                href="/login"
                                className="btn btn-primary"
                                style={{
                                    flex: 1,
                                    textAlign: 'center',
                                    textDecoration: 'none',
                                    display: 'inline-flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    minHeight: '44px',
                                }}
                            >
                                Go to Sign In
                            </Link>
                            <Link
                                href="/"
                                className="btn btn-outline"
                                style={{
                                    textAlign: 'center',
                                    textDecoration: 'none',
                                    display: 'inline-flex',
                                    alignItems: 'center',
                                    justifyContent: 'center',
                                    minHeight: '44px',
                                    padding: '0 16px',
                                }}
                            >
                                Storefront
                            </Link>
                        </div>
                    </div>
                ) : (
                    <div>
                        <div style={{ marginBottom: '20px' }}>
                            <h1 style={{ margin: '0 0 6px 0', fontSize: '20px', fontWeight: '700', color: 'var(--color-navy, #050B50)' }}>
                                Complete Staff Account Setup
                            </h1>
                            <p style={{ margin: 0, fontSize: '14px', color: 'var(--color-muted, #64748B)' }}>
                                Set your password to activate your staff credentials.
                            </p>
                        </div>

                        {/* Read-Only Staff Identity Box */}
                        <div
                            style={{
                                backgroundColor: 'var(--color-surface-alt, #F8FAFC)',
                                border: '1px solid var(--color-border, #E2E8F0)',
                                borderRadius: '10px',
                                padding: '14px',
                                marginBottom: '20px',
                            }}
                        >
                            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '8px' }}>
                                <span style={{ fontSize: '12px', textTransform: 'uppercase', color: 'var(--color-muted, #64748B)', fontWeight: '600', letterSpacing: '0.5px' }}>
                                    Invited Account
                                </span>
                                <span
                                    className="badge"
                                    style={{
                                        backgroundColor: 'rgba(5, 11, 80, 0.1)',
                                        color: 'var(--color-navy, #050B50)',
                                        fontWeight: '700',
                                        fontSize: '11px',
                                    }}
                                >
                                    {invitation?.role_display}
                                </span>
                            </div>
                            <div style={{ fontSize: '15px', fontWeight: '600', color: 'var(--color-ink, #0F172A)' }}>
                                {invitation?.name}
                            </div>
                            <div style={{ fontSize: '13px', color: 'var(--color-muted, #64748B)' }}>
                                {invitation?.email}
                            </div>
                        </div>

                        {/* Errors display */}
                        {(clientError || form.errors.password || (form.errors as Record<string, string | undefined>).token) && (
                            <div style={{ backgroundColor: '#FEF2F2', border: '1px solid #FECACA', borderRadius: '8px', padding: '12px', color: '#991B1B', fontSize: '13px', marginBottom: '16px' }}>
                                {clientError || form.errors.password || (form.errors as Record<string, string | undefined>).token}
                            </div>
                        )}

                        <form onSubmit={handleSubmit}>
                            <div className="form-group" style={{ marginBottom: '16px' }}>
                                <label className="form-label" htmlFor="new-password">Choose Password *</label>
                                <input
                                    id="new-password"
                                    type="password"
                                    className="form-control"
                                    placeholder="Minimum 8 characters"
                                    value={form.data.password}
                                    onChange={(e) => form.setData('password', e.target.value)}
                                    required
                                    autoComplete="new-password"
                                    style={{ minHeight: '44px' }}
                                />
                            </div>

                            <div className="form-group" style={{ marginBottom: '16px' }}>
                                <label className="form-label" htmlFor="confirm-password">Confirm Password *</label>
                                <input
                                    id="confirm-password"
                                    type="password"
                                    className="form-control"
                                    placeholder="Re-enter your password"
                                    value={form.data.password_confirmation}
                                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                                    required
                                    autoComplete="new-password"
                                    style={{ minHeight: '44px' }}
                                />
                            </div>

                            <div className="form-group" style={{ marginBottom: '24px' }}>
                                <label className="form-label" htmlFor="staff-phone">
                                    Phone Number <span style={{ color: 'var(--color-muted, #64748B)', fontWeight: 'normal' }}>(Optional)</span>
                                </label>
                                <input
                                    id="staff-phone"
                                    type="tel"
                                    className="form-control"
                                    placeholder="e.g. 08012345678"
                                    value={form.data.phone}
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                    style={{ minHeight: '44px' }}
                                />
                            </div>

                            <button
                                type="submit"
                                className="btn btn-primary"
                                disabled={form.processing}
                                style={{
                                    width: '100%',
                                    minHeight: '44px',
                                    fontSize: '15px',
                                    fontWeight: '700',
                                }}
                            >
                                {form.processing ? 'Activating Account…' : 'Activate Account & Set Password'}
                            </button>
                        </form>
                    </div>
                )}
            </div>

            {/* Footer */}
            <div style={{ textAlign: 'center', marginTop: '24px', fontSize: '12px', color: 'var(--color-muted, #64748B)' }}>
                ASATECHUB — Kaduna State, Nigeria • Confidential Internal Portal
            </div>
        </div>
    );
}
