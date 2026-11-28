import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface CustomerProfileData {
    id: number;
    name: string;
    email: string;
    phone: string;
    whatsapp_phone: string;
    is_verified: boolean;
    email_verified_at: string | null;
    member_since: string;
    created_at_formatted: string;
}

interface PendingEmailChange {
    new_email: string;
    expires_at: string | null;
}

interface ChannelStatus {
    whatsapp_contact_configured: boolean;
    optional_preference_controls_active: boolean;
    outbound_whatsapp_ready: boolean;
    marketing_enabled: boolean;
}

interface Props {
    customer: CustomerProfileData;
    pending_email_change: PendingEmailChange | null;
    channel_status: ChannelStatus;
}

export default function Profile({ customer, pending_email_change, channel_status }: Props) {
    const profileForm = useForm({
        name: customer.name || '',
        email: customer.email || '',
        phone: customer.phone || '',
        whatsapp_phone: customer.whatsapp_phone || '',
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const handleProfileSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        profileForm.patch('/customer/profile', { preserveScroll: true });
    };

    const handlePasswordSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        passwordForm.patch('/customer/profile/password', {
            preserveScroll: true,
            onSuccess: () => {
                passwordForm.reset('current_password', 'password', 'password_confirmation');
            },
        });
    };

    return (
        <CustomerLayout activeDestination="profile" title="Profile & Security">
            <Head title="Profile & Security | ASATECHUB" />

            {/* Header Box */}
            <div className="portal-card" style={{ marginBottom: '1.5rem' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '1rem' }}>
                    <div>
                        <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem' }}>
                            <Link href="/customer/dashboard" className="customer-back-link" style={{ fontSize: '13px', color: 'var(--color-blue)', textDecoration: 'none', fontWeight: 600 }}>
                                ← Back to Overview
                            </Link>
                        </div>
                        <h1 style={{ margin: '0.25rem 0 0.15rem 0', fontSize: '1.5rem', fontWeight: 800, color: 'var(--color-navy)' }}>
                            Profile &amp; Account Security
                        </h1>
                        <p style={{ margin: 0, fontSize: '0.875rem', color: 'var(--color-muted)' }}>
                            Update your contact details, confirm email changes, manage your password, and review notification policies
                        </p>
                    </div>

                    <div>
                        <Link href="/logout" className="btn btn-secondary" style={{ padding: '6px 14px', fontSize: '13px', color: 'var(--color-danger)', borderColor: '#FECACA', minHeight: 'var(--touch-target-min)' }}>
                            Sign Out
                        </Link>
                    </div>
                </div>
            </div>

            <div className="account-grid">
                {/* Left Column: Profile Form & Change Password Form */}
                <div>
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                <span>Profile Details</span>
                            </h2>
                            <span className={`portal-badge ${customer.is_verified ? 'badge-success' : 'badge-warning'}`}>
                                {customer.is_verified ? 'Verified Email' : 'Unverified Email'}
                            </span>
                        </div>

                        {pending_email_change && (
                            <div className="portal-advisory-banner" role="status" style={{ marginBottom: '1rem' }}>
                                <strong style={{ display: 'block', marginBottom: '0.25rem' }}>
                                    Pending Email Confirmation
                                </strong>
                                <span style={{ fontSize: '13px' }}>
                                    A confirmation link was sent to <strong>{pending_email_change.new_email}</strong>
                                    {pending_email_change.expires_at ? ` (expires ${pending_email_change.expires_at})` : ''}.
                                    Your active email remains <strong>{customer.email}</strong> until you open that link and explicitly confirm the change.
                                </span>
                            </div>
                        )}

                        <form onSubmit={handleProfileSubmit} className="portal-form-stack">
                            <div className="portal-form-field">
                                <label htmlFor="profile-name" className="portal-form-label">Full Name *</label>
                                <input
                                    id="profile-name"
                                    type="text"
                                    className="portal-form-input"
                                    value={profileForm.data.name}
                                    onChange={(e) => profileForm.setData('name', e.target.value)}
                                    required
                                />
                                {profileForm.errors.name && (
                                    <span className="portal-field-error">{profileForm.errors.name}</span>
                                )}
                            </div>

                            <div className="portal-form-field">
                                <label htmlFor="profile-email" className="portal-form-label">Email Address *</label>
                                <input
                                    id="profile-email"
                                    type="email"
                                    className="portal-form-input"
                                    value={profileForm.data.email}
                                    onChange={(e) => profileForm.setData('email', e.target.value)}
                                    required
                                />
                                {profileForm.errors.email && (
                                    <span className="portal-field-error">{profileForm.errors.email}</span>
                                )}
                                <span className="portal-field-hint">
                                    Changing your email requires confirming the new address. Your current email stays active until confirmation.
                                </span>
                            </div>

                            <div className="portal-form-grid-2">
                                <div className="portal-form-field">
                                    <label htmlFor="profile-phone" className="portal-form-label">Phone Number *</label>
                                    <input
                                        id="profile-phone"
                                        type="tel"
                                        className="portal-form-input"
                                        placeholder="e.g. 08012345678"
                                        value={profileForm.data.phone}
                                        onChange={(e) => profileForm.setData('phone', e.target.value)}
                                        required
                                    />
                                    {profileForm.errors.phone && (
                                        <span className="portal-field-error">{profileForm.errors.phone}</span>
                                    )}
                                </div>

                                <div className="portal-form-field">
                                    <label htmlFor="profile-whatsapp" className="portal-form-label">WhatsApp Number (Optional)</label>
                                    <input
                                        id="profile-whatsapp"
                                        type="tel"
                                        className="portal-form-input"
                                        placeholder="e.g. 08012345678"
                                        value={profileForm.data.whatsapp_phone}
                                        onChange={(e) => profileForm.setData('whatsapp_phone', e.target.value)}
                                    />
                                    {profileForm.errors.whatsapp_phone && (
                                        <span className="portal-field-error">{profileForm.errors.whatsapp_phone}</span>
                                    )}
                                </div>
                            </div>

                            <div className="portal-meta-strip">
                                <span>Customer ID: <strong>#{customer.id}</strong></span>
                                <span>Registered: <strong>{customer.created_at_formatted}</strong></span>
                            </div>

                            <div>
                                <button
                                    type="submit"
                                    disabled={profileForm.processing}
                                    className="btn btn-primary"
                                    style={{ minHeight: 'var(--touch-target-min)' }}
                                >
                                    {profileForm.processing ? 'Saving Profile...' : 'Save Profile'}
                                </button>
                            </div>
                        </form>
                    </div>

                    {/* Change Password Card */}
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-blue)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                                <span>Change Password</span>
                            </h2>
                            <span className="portal-badge badge-neutral">
                                Session Protected
                            </span>
                        </div>

                        <form onSubmit={handlePasswordSubmit} className="portal-form-stack">
                            <div className="portal-form-field">
                                <label htmlFor="current-password" className="portal-form-label">Current Password *</label>
                                <input
                                    id="current-password"
                                    type="password"
                                    className="portal-form-input"
                                    value={passwordForm.data.current_password}
                                    onChange={(e) => passwordForm.setData('current_password', e.target.value)}
                                    required
                                />
                                {passwordForm.errors.current_password && (
                                    <span className="portal-field-error">{passwordForm.errors.current_password}</span>
                                )}
                            </div>

                            <div className="portal-form-grid-2">
                                <div className="portal-form-field">
                                    <label htmlFor="new-password" className="portal-form-label">New Password (min 8 chars) *</label>
                                    <input
                                        id="new-password"
                                        type="password"
                                        className="portal-form-input"
                                        minLength={8}
                                        value={passwordForm.data.password}
                                        onChange={(e) => passwordForm.setData('password', e.target.value)}
                                        required
                                    />
                                    {passwordForm.errors.password && (
                                        <span className="portal-field-error">{passwordForm.errors.password}</span>
                                    )}
                                </div>

                                <div className="portal-form-field">
                                    <label htmlFor="confirm-password" className="portal-form-label">Confirm New Password *</label>
                                    <input
                                        id="confirm-password"
                                        type="password"
                                        className="portal-form-input"
                                        minLength={8}
                                        value={passwordForm.data.password_confirmation}
                                        onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)}
                                        required
                                    />
                                </div>
                            </div>

                            <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.5 }}>
                                ASATECHUB staff never ask for your password, and passwords are never logged or sent by email.
                            </p>

                            <div>
                                <button
                                    type="submit"
                                    disabled={passwordForm.processing}
                                    className="btn btn-secondary"
                                    style={{ minHeight: 'var(--touch-target-min)' }}
                                >
                                    {passwordForm.processing ? 'Updating Password...' : 'Change Password'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                {/* Right Column: Notification Policy & Channel Status */}
                <div>
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <span>Notification Policy &amp; Channels</span>
                            </h2>
                        </div>

                        <div style={{ display: 'flex', flexDirection: 'column', gap: '0.75rem' }}>
                            <div className="portal-info-box" style={{ margin: 0 }}>
                                <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem', gap: '0.5rem' }}>
                                    <span style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-navy)' }}>
                                        Mandatory Transactional Emails
                                    </span>
                                    <span className="portal-badge badge-success">
                                        Always Active
                                    </span>
                                </div>
                                <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.45, overflowWrap: 'anywhere' }}>
                                    Order confirmations, payment verification/rejection notices, paid receipts, 24-hour expiry alerts, repair estimates requiring approval, fulfilment updates, and refund updates to <code>{customer.email}</code> are mandatory and never suppresses payment, receipt, or expiry emails.
                                </p>
                            </div>

                            {!channel_status.optional_preference_controls_active && (
                                <div className="portal-info-box" style={{ margin: 0 }}>
                                    <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem', gap: '0.5rem' }}>
                                        <span style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-navy)' }}>
                                            Optional Status Alert Toggles
                                        </span>
                                        <span className="portal-badge badge-neutral">
                                            Pending Stage 5.2
                                        </span>
                                    </div>
                                    <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.45 }}>
                                        Granular email preference toggles for optional non-mandatory order or service bench updates are withheld until the Stage 5.2 notification-channel mapping is active.
                                    </p>
                                </div>
                            )}

                            <div className="portal-info-box" style={{ margin: 0 }}>
                                <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem', gap: '0.5rem' }}>
                                    <span style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-navy)' }}>
                                        Automated WhatsApp Alerts
                                    </span>
                                    <span className="portal-badge badge-neutral">
                                        Not Active
                                    </span>
                                </div>
                                <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.45 }}>
                                    {channel_status.outbound_whatsapp_ready
                                        ? 'Active'
                                        : 'Outbound WhatsApp notifications are disabled pending provider integration, template approval, and consent verification.'}
                                </p>
                            </div>

                            {!channel_status.marketing_enabled && (
                                <div className="portal-info-box" style={{ margin: 0 }}>
                                    <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem', gap: '0.5rem' }}>
                                        <span style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-navy)' }}>
                                            Marketing Newsletters
                                        </span>
                                        <span className="portal-badge badge-neutral">
                                            Not Supported in v1.0
                                        </span>
                                    </div>
                                    <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.45 }}>
                                        ASATECHUB v1.0 does not send promotional or marketing emails.
                                    </p>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </CustomerLayout>
    );
}
