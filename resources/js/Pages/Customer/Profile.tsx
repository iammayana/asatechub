import React from 'react';
import { Head, Link } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface CustomerProfileData {
    id: number;
    name: string;
    email: string;
    phone: string;
    is_verified: boolean;
    email_verified_at: string | null;
    member_since: string;
    created_at_formatted: string;
}

interface Props {
    customer: CustomerProfileData;
}

export default function Profile({ customer }: Props) {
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
                            Review registered account credentials, security status, and notification policies
                        </p>
                    </div>

                    <div>
                        <Link href="/logout" className="btn btn-secondary" style={{ padding: '6px 14px', fontSize: '13px', color: 'var(--color-danger)', borderColor: '#FECACA' }}>
                            Sign Out
                        </Link>
                    </div>
                </div>
            </div>

            <div className="account-grid">
                {/* Left Column: Customer Credentials & Password Guidance */}
                <div>
                    {/* Customer Account Details Card */}
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                <span>Verified Customer Credentials</span>
                            </h2>
                            <span className={`portal-badge ${customer.is_verified ? 'badge-success' : 'badge-warning'}`}>
                                {customer.is_verified ? 'Verified Account' : 'Unverified Email'}
                            </span>
                        </div>

                        <div className="profile-field-row">
                            <span className="profile-field-label">Customer ID</span>
                            <span className="profile-field-value">#{customer.id}</span>
                        </div>
                        <div className="profile-field-row">
                            <span className="profile-field-label">Full Legal Name</span>
                            <span className="profile-field-value">{customer.name}</span>
                        </div>
                        <div className="profile-field-row">
                            <span className="profile-field-label">Registered Email Address</span>
                            <span className="profile-field-value">{customer.email}</span>
                        </div>
                        <div className="profile-field-row">
                            <span className="profile-field-label">Telephone / WhatsApp</span>
                            <span className="profile-field-value">{customer.phone || 'Not provided'}</span>
                        </div>
                        <div className="profile-field-row">
                            <span className="profile-field-label">Email Verification</span>
                            <span className="profile-field-value">
                                {customer.is_verified ? `Verified on ${customer.email_verified_at}` : 'Awaiting confirmation'}
                            </span>
                        </div>
                        <div className="profile-field-row" style={{ borderBottom: 'none' }}>
                            <span className="profile-field-label">Member Tenure</span>
                            <span className="profile-field-value">Registered {customer.created_at_formatted}</span>
                        </div>

                        <div style={{ marginTop: '1.25rem', paddingTop: '1rem', borderTop: '1px solid var(--color-border)', fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.5 }}>
                            <strong>Profile Integrity Note:</strong> To maintain strict audit separation across historical invoices, bank verification receipts, and repair warranties, changes to your registered name or email address require administrative confirmation. Staff will never ask for your password.
                        </div>
                    </div>

                    {/* Security & Password Guidance Card */}
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-blue)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                                <span>Security &amp; Password Management</span>
                            </h2>
                            <span className="portal-badge badge-neutral">
                                Session Protected
                            </span>
                        </div>

                        <div style={{ fontSize: '13px', color: 'var(--color-ink)', lineHeight: 1.5, marginBottom: '1rem' }}>
                            <p style={{ margin: '0 0 0.5rem 0' }}>
                                Your ASATECHUB account is authenticated using encrypted password hashing and secure, role-isolated session tokens.
                            </p>
                        </div>

                        <div className="portal-info-box" style={{ margin: 0 }}>
                            <div style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', marginBottom: '0.35rem' }}>
                                <svg style={{ width: '16px', height: '16px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <strong style={{ fontSize: '13px', color: 'var(--color-navy)' }}>
                                    Self-Service Password Reset
                                </strong>
                                <span className="portal-badge badge-neutral" style={{ fontSize: '11px' }}>
                                    Phase 5 Feature
                                </span>
                            </div>
                            <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.5 }}>
                                Direct in-app self-service password updates and credential resets are scheduled for Phase 5. If you suspect unauthorized access or need to update your password, please sign out and contact the ASATECHUB administrative desk.
                            </p>
                        </div>
                    </div>
                </div>

                {/* Right Column: Notification Policies & Operational Transparency */}
                <div>
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                                <span>Notification Policies</span>
                            </h2>
                        </div>

                        <div style={{ display: 'flex', flexDirection: 'column', gap: '0.75rem' }}>
                            {/* Transactional Emails */}
                            <div className="portal-info-box" style={{ margin: 0 }}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem' }}>
                                    <span style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-navy)' }}>
                                        Order &amp; Payment Receipts
                                    </span>
                                    <span className="portal-badge badge-success">
                                        Mandatory
                                    </span>
                                </div>
                                <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.4 }}>
                                    Official payment transfer instructions, verification confirmations, and payment receipts are transactional and cannot be disabled. Sent to <code>{customer.email}</code>.
                                </p>
                            </div>

                            {/* Service Repair Milestones */}
                            <div className="portal-info-box" style={{ margin: 0 }}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem' }}>
                                    <span style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-navy)' }}>
                                        Repair Estimates &amp; Status
                                    </span>
                                    <span className="portal-badge badge-success">
                                        Mandatory
                                    </span>
                                </div>
                                <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.4 }}>
                                    Intake records, diagnostic estimates, supplement authorizations, and ready-for-collection alerts are sent automatically to keep you informed.
                                </p>
                            </div>

                            {/* WhatsApp Updates */}
                            <div className="portal-info-box" style={{ margin: 0 }}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem' }}>
                                    <span style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-navy)' }}>
                                        WhatsApp Status Alerts
                                    </span>
                                    <span className="portal-badge badge-neutral">
                                        Inactive
                                    </span>
                                </div>
                                <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.4 }}>
                                    Automated dispatch alerts via WhatsApp are pending business channel activation in launch setup.
                                </p>
                            </div>

                            {/* Marketing Emails */}
                            <div className="portal-info-box" style={{ margin: 0 }}>
                                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.25rem' }}>
                                    <span style={{ fontSize: '13px', fontWeight: 700, color: 'var(--color-navy)' }}>
                                        Promotional Broadcasts
                                    </span>
                                    <span className="portal-badge badge-neutral">
                                        Disabled
                                    </span>
                                </div>
                                <p style={{ margin: 0, fontSize: '12px', color: 'var(--color-muted)', lineHeight: 1.4 }}>
                                    ASATECHUB v1.0 strictly avoids unrequested promotional marketing emails.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </CustomerLayout>
    );
}
