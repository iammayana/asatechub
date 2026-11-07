import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

interface Props {
    flash?: {
        error?: string;
        success?: string;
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

    const fillCredentials = (email: string) => {
        setData({
            email,
            password: 'Password123!',
        });
    };

    return (
        <div style={{ minHeight: '100vh', display: 'flex', flexDirection: 'column', backgroundColor: 'var(--surface-page)' }}>
            <Head title="Sign In" />

            <div className="container" style={{ flex: '1 0 auto', display: 'flex', alignItems: 'center', justifyContent: 'center', paddingBlock: '3rem' }}>
                <div className="card" style={{ width: '100%', maxWidth: '440px' }}>
                    <div className="card-header" style={{ flexDirection: 'column', alignItems: 'flex-start', gap: '0.25rem' }}>
                        <Link href="/" className="brand-wordmark brand-wordmark-light" style={{ fontSize: '1.5rem' }}>
                            ASATECH<span className="brand-accent">UB</span>
                        </Link>
                        <span className="text-small text-muted">Sign in to access staff portals and services</span>
                    </div>

                    <div className="card-body">
                        {flash?.success && (
                            <div className="alert alert-success" role="status" style={{ marginBottom: 'var(--space-4)' }}>
                                {flash.success}
                            </div>
                        )}

                        {flash?.error && (
                            <div className="alert alert-danger" role="alert">
                                {flash.error}
                            </div>
                        )}

                        <form onSubmit={handleSubmit} className="stack">
                            <div className={`form-group ${errors.email ? 'has-error' : ''}`}>
                                <label className="form-label required" htmlFor="email">
                                    Email Address
                                </label>
                                <input
                                    id="email"
                                    type="email"
                                    name="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    className="form-input"
                                    required
                                    autoFocus
                                />
                                {errors.email && <span className="form-error">{errors.email}</span>}
                            </div>

                            <div className={`form-group ${errors.password ? 'has-error' : ''}`}>
                                <label className="form-label required" htmlFor="password">
                                    Password
                                </label>
                                <input
                                    id="password"
                                    type="password"
                                    name="password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    className="form-input"
                                    required
                                />
                                {errors.password && <span className="form-error">{errors.password}</span>}
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="btn btn-primary btn-block"
                                style={{ marginTop: '0.5rem' }}
                            >
                                {processing ? 'Signing In...' : 'Sign In'}
                            </button>
                        </form>

                        <div style={{ marginTop: '1.5rem', paddingTop: '1rem', borderTop: '1px solid var(--border-default)' }}>
                            <span className="text-small text-muted" style={{ display: 'block', marginBottom: '0.5rem' }}>
                                Phase 0 Synthetic Test Accounts (Password: <code>Password123!</code>):
                            </span>
                            <div className="cluster" style={{ gap: '0.25rem' }}>
                                <button
                                    type="button"
                                    onClick={() => fillCredentials('owner@asatechub.local')}
                                    className="btn btn-secondary btn-sm"
                                    style={{ fontSize: '0.75rem', padding: '4px 8px', minHeight: '32px' }}
                                >
                                    Owner
                                </button>
                                <button
                                    type="button"
                                    onClick={() => fillCredentials('sales@asatechub.local')}
                                    className="btn btn-secondary btn-sm"
                                    style={{ fontSize: '0.75rem', padding: '4px 8px', minHeight: '32px' }}
                                >
                                    Sales
                                </button>
                                <button
                                    type="button"
                                    onClick={() => fillCredentials('technician@asatechub.local')}
                                    className="btn btn-secondary btn-sm"
                                    style={{ fontSize: '0.75rem', padding: '4px 8px', minHeight: '32px' }}
                                >
                                    Technician
                                </button>
                                <button
                                    type="button"
                                    onClick={() => fillCredentials('customer@asatechub.local')}
                                    className="btn btn-secondary btn-sm"
                                    style={{ fontSize: '0.75rem', padding: '4px 8px', minHeight: '32px' }}
                                >
                                    Customer
                                </button>
                            </div>
                        </div>
                    </div>

                    <div className="card-footer" style={{ textAlign: 'center' }}>
                        <Link href="/" className="text-small">
                            ← Return to Foundation Overview
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    );
}
