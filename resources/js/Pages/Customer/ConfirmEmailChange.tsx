import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface Props {
    token: string;
    valid: boolean;
    reason: string | null;
    current_email: string;
    pending_new_email: string | null;
    expires_at: string | null;
}

export default function ConfirmEmailChange({
    token,
    valid,
    reason,
    current_email,
    pending_new_email,
    expires_at,
}: Props) {
    const { post, processing, errors } = useForm<{ token?: string }>({});

    const handleConfirm = (e: React.FormEvent) => {
        e.preventDefault();
        post(`/customer/email-change/${token}`);
    };

    return (
        <CustomerLayout activeDestination="profile" title="Confirm New Email Address">
            <Head title="Confirm New Email Address | ASATECHUB" />

            <div className="portal-card" style={{ maxWidth: '640px' }}>
                <div className="portal-card-header">
                    <h1 className="portal-card-title" style={{ margin: 0, fontSize: '1.25rem' }}>
                        Confirm New Email Address
                    </h1>
                </div>

                {valid && pending_new_email ? (
                    <form onSubmit={handleConfirm}>
                        <div className="portal-info-box" style={{ marginBottom: '1rem' }}>
                            <p style={{ margin: '0 0 0.5rem 0', fontSize: '0.875rem', color: 'var(--color-ink)' }}>
                                You requested to change your ASATECHUB account email address:
                            </p>
                            <div className="profile-field-row">
                                <span className="profile-field-label">Current Active Email</span>
                                <span className="profile-field-value">{current_email}</span>
                            </div>
                            <div className="profile-field-row" style={{ borderBottom: 'none' }}>
                                <span className="profile-field-label">Pending New Email</span>
                                <span className="profile-field-value">{pending_new_email}</span>
                            </div>
                            {expires_at && (
                                <p style={{ margin: '0.5rem 0 0 0', fontSize: '12px', color: 'var(--color-muted)' }}>
                                    This confirmation link expires at {expires_at}.
                                </p>
                            )}
                        </div>

                        {errors.token && (
                            <div className="alert alert-danger" role="alert" style={{ marginBottom: '1rem' }}>
                                {errors.token}
                            </div>
                        )}

                        <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', marginBottom: '1rem' }}>
                            Your current email remains active until you explicitly confirm below. Automated link previews never apply this change.
                        </p>

                        <div style={{ display: 'flex', gap: '0.75rem', flexWrap: 'wrap' }}>
                            <button
                                type="submit"
                                disabled={processing}
                                className="btn btn-primary"
                                style={{ minHeight: 'var(--touch-target-min)' }}
                            >
                                {processing ? 'Confirming Email Change...' : 'Confirm New Email Address'}
                            </button>
                            <Link
                                href="/customer/profile"
                                className="btn btn-secondary"
                                style={{ minHeight: 'var(--touch-target-min)' }}
                            >
                                Cancel
                            </Link>
                        </div>
                    </form>
                ) : (
                    <div>
                        <div className="alert alert-danger" role="alert" style={{ marginBottom: '1rem' }}>
                            {reason || 'This email confirmation link is invalid or has expired.'}
                        </div>
                        <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', marginBottom: '1rem' }}>
                            Your active account email remains <strong>{current_email}</strong>. You can request a fresh confirmation link anytime from your Profile page.
                        </p>
                        <Link
                            href="/customer/profile"
                            className="btn btn-primary"
                            style={{ minHeight: 'var(--touch-target-min)' }}
                        >
                            Return to Profile
                        </Link>
                    </div>
                )}
            </div>
        </CustomerLayout>
    );
}
