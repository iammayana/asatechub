import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import CustomerLayout from '../../Layouts/CustomerLayout';

interface SavedAddress {
    id: number;
    label: string;
    full_address: string;
    delivery_phone: string;
    city: string;
    state: string;
    is_default: boolean;
    updated_at: string | null;
}

interface RecentAddress {
    order_reference: string;
    full_address: string;
    city: string;
    state: string;
    last_used_at: string;
}

interface Props {
    saved_addresses: SavedAddress[];
    default_phone: string;
    recent_addresses: RecentAddress[];
}

export default function Addresses({ saved_addresses, default_phone, recent_addresses }: Props) {
    const [editingId, setEditingId] = useState<number | null>(null);

    const createForm = useForm({
        label: '',
        full_address: '',
        delivery_phone: default_phone || '',
        city: 'Kaduna',
        state: 'Kaduna State',
        is_default: saved_addresses.length === 0,
    });

    const editForm = useForm({
        label: '',
        full_address: '',
        delivery_phone: '',
        city: '',
        state: 'Kaduna State',
        is_default: false,
    });

    const handleCreate = (e: React.FormEvent) => {
        e.preventDefault();
        createForm.post('/customer/addresses', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset('label', 'full_address');
                createForm.setData('is_default', false);
            },
        });
    };

    const startEditing = (addr: SavedAddress) => {
        setEditingId(addr.id);
        editForm.setData({
            label: addr.label,
            full_address: addr.full_address,
            delivery_phone: addr.delivery_phone,
            city: addr.city || '',
            state: addr.state || 'Kaduna State',
            is_default: addr.is_default,
        });
        editForm.clearErrors();
    };

    const handleUpdate = (e: React.FormEvent, id: number) => {
        e.preventDefault();
        editForm.patch(`/customer/addresses/${id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingId(null),
        });
    };

    const handleSetDefault = (id: number) => {
        router.post(`/customer/addresses/${id}/default`, {}, { preserveScroll: true });
    };

    const handleDelete = (addr: SavedAddress) => {
        if (addr.is_default && saved_addresses.length > 1) {
            return;
        }
        router.delete(`/customer/addresses/${addr.id}`, { preserveScroll: true });
    };

    return (
        <CustomerLayout activeDestination="addresses" title="Delivery Addresses">
            <Head title="Delivery Addresses | ASATECHUB" />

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
                            Delivery Address Book
                        </h1>
                        <p style={{ margin: 0, fontSize: '0.875rem', color: 'var(--color-muted)' }}>
                            Save delivery addresses for faster checkout. Your default destination pre-fills delivery checkout fields and can be edited per order.
                        </p>
                    </div>

                    <div>
                        <Link href="/shop" className="btn btn-primary" style={{ padding: '6px 14px', fontSize: '13px', minHeight: 'var(--touch-target-min)' }}>
                            Shop Catalog
                        </Link>
                    </div>
                </div>
            </div>

            {/* Delivery-only Integrity Notice */}
            <div className="portal-advisory-banner" style={{ background: '#F8FAFC', borderColor: 'var(--color-border)', color: 'var(--color-ink)' }}>
                <div style={{ display: 'flex', alignItems: 'flex-start', gap: '0.75rem' }}>
                    <svg style={{ width: '22px', height: '22px', color: 'var(--color-blue)', flexShrink: 0, marginTop: '2px' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div>
                        <strong style={{ color: 'var(--color-navy)', display: 'block', marginBottom: '0.25rem' }}>
                            Delivery-Only Address Book &amp; Order History Protection
                        </strong>
                        <p style={{ margin: 0, fontSize: '13px', color: 'var(--color-muted)', lineHeight: 1.5 }}>
                            ASATECHUB v1.0 uses manual bank transfer, so no billing addresses are collected. Editing or deleting a saved address here never modifies delivery destinations already recorded on past <code>ASH-...</code> orders.
                        </p>
                    </div>
                </div>
            </div>

            <div className="account-grid">
                {/* Saved Addresses Column */}
                <div>
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <svg style={{ width: '20px', height: '20px', color: 'var(--color-navy)' }} fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span>Saved Delivery Addresses ({saved_addresses.length})</span>
                            </h2>
                        </div>

                        {saved_addresses.length === 0 ? (
                            <div className="empty-state-box">
                                <h3>No saved delivery addresses yet</h3>
                                <p style={{ margin: '0 0 0.5rem 0', fontSize: '13px' }}>
                                    Add a delivery address using the form so it pre-fills automatically at checkout.
                                </p>
                            </div>
                        ) : (
                            <div className="portal-cards-grid">
                                {saved_addresses.map((addr) => {
                                    const isDefaultDeleteBlocked = addr.is_default && saved_addresses.length > 1;
                                    const isEditing = editingId === addr.id;

                                    return (
                                        <div key={addr.id} className="portal-info-box" style={{ margin: 0 }}>
                                            {isEditing ? (
                                                <form onSubmit={(e) => handleUpdate(e, addr.id)} className="portal-form-stack">
                                                    <div className="portal-form-field">
                                                        <label htmlFor={`edit-label-${addr.id}`} className="portal-form-label">Label *</label>
                                                        <input
                                                            id={`edit-label-${addr.id}`}
                                                            type="text"
                                                            className="portal-form-input"
                                                            value={editForm.data.label}
                                                            onChange={(e) => editForm.setData('label', e.target.value)}
                                                            required
                                                        />
                                                        {editForm.errors.label && <span className="portal-field-error">{editForm.errors.label}</span>}
                                                    </div>

                                                    <div className="portal-form-field">
                                                        <label htmlFor={`edit-address-${addr.id}`} className="portal-form-label">Full Delivery Address *</label>
                                                        <textarea
                                                            id={`edit-address-${addr.id}`}
                                                            rows={3}
                                                            className="portal-form-input"
                                                            value={editForm.data.full_address}
                                                            onChange={(e) => editForm.setData('full_address', e.target.value)}
                                                            required
                                                        />
                                                        {editForm.errors.full_address && <span className="portal-field-error">{editForm.errors.full_address}</span>}
                                                    </div>

                                                    <div className="portal-form-field">
                                                        <label htmlFor={`edit-phone-${addr.id}`} className="portal-form-label">Delivery Phone *</label>
                                                        <input
                                                            id={`edit-phone-${addr.id}`}
                                                            type="tel"
                                                            className="portal-form-input"
                                                            value={editForm.data.delivery_phone}
                                                            onChange={(e) => editForm.setData('delivery_phone', e.target.value)}
                                                            required
                                                        />
                                                        {editForm.errors.delivery_phone && <span className="portal-field-error">{editForm.errors.delivery_phone}</span>}
                                                    </div>

                                                    <div className="portal-form-grid-2">
                                                        <div className="portal-form-field">
                                                            <label htmlFor={`edit-city-${addr.id}`} className="portal-form-label">City</label>
                                                            <input
                                                                id={`edit-city-${addr.id}`}
                                                                type="text"
                                                                className="portal-form-input"
                                                                value={editForm.data.city}
                                                                onChange={(e) => editForm.setData('city', e.target.value)}
                                                            />
                                                        </div>
                                                        <div className="portal-form-field">
                                                            <label htmlFor={`edit-state-${addr.id}`} className="portal-form-label">State</label>
                                                            <input
                                                                id={`edit-state-${addr.id}`}
                                                                type="text"
                                                                className="portal-form-input"
                                                                value={editForm.data.state}
                                                                onChange={(e) => editForm.setData('state', e.target.value)}
                                                            />
                                                        </div>
                                                    </div>

                                                    <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap' }}>
                                                        <button type="submit" disabled={editForm.processing} className="btn btn-primary" style={{ minHeight: 'var(--touch-target-min)' }}>
                                                            {editForm.processing ? 'Saving...' : 'Save Changes'}
                                                        </button>
                                                        <button type="button" onClick={() => setEditingId(null)} className="btn btn-secondary" style={{ minHeight: 'var(--touch-target-min)' }}>
                                                            Cancel
                                                        </button>
                                                    </div>
                                                </form>
                                            ) : (
                                                <>
                                                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.5rem', gap: '0.5rem', flexWrap: 'wrap' }}>
                                                        <strong style={{ color: 'var(--color-navy)', fontSize: '0.9375rem' }}>
                                                            {addr.label}
                                                        </strong>
                                                        {addr.is_default && (
                                                            <span className="portal-badge badge-success">Default</span>
                                                        )}
                                                    </div>
                                                    <div style={{ fontSize: '14px', fontWeight: 600, color: 'var(--color-ink)', marginBottom: '0.35rem', lineHeight: 1.45 }}>
                                                        {addr.full_address}
                                                    </div>
                                                    <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginBottom: '0.35rem' }}>
                                                        {addr.city ? `${addr.city}, ` : ''}{addr.state}
                                                    </div>
                                                    <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginBottom: '0.75rem' }}>
                                                        Phone: <strong>{addr.delivery_phone}</strong>
                                                    </div>

                                                    <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap' }}>
                                                        <button
                                                            type="button"
                                                            onClick={() => startEditing(addr)}
                                                            className="btn btn-secondary"
                                                            style={{ fontSize: '12px', padding: '6px 12px', minHeight: 'var(--touch-target-min)' }}
                                                        >
                                                            Edit
                                                        </button>
                                                        {!addr.is_default && (
                                                            <button
                                                                type="button"
                                                                onClick={() => handleSetDefault(addr.id)}
                                                                className="btn btn-outline"
                                                                style={{ fontSize: '12px', padding: '6px 12px', minHeight: 'var(--touch-target-min)' }}
                                                            >
                                                                Set as Default
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDelete(addr)}
                                                            disabled={isDefaultDeleteBlocked}
                                                            title={isDefaultDeleteBlocked ? 'Select another address as default before deleting this default address.' : 'Delete address'}
                                                            className="btn btn-secondary"
                                                            style={{
                                                                fontSize: '12px',
                                                                padding: '6px 12px',
                                                                minHeight: 'var(--touch-target-min)',
                                                                color: 'var(--color-danger)',
                                                                borderColor: '#FECACA',
                                                                opacity: isDefaultDeleteBlocked ? 0.55 : 1,
                                                            }}
                                                        >
                                                            Delete
                                                        </button>
                                                    </div>
                                                    {isDefaultDeleteBlocked && (
                                                        <p style={{ margin: '0.5rem 0 0 0', fontSize: '11px', color: 'var(--color-muted)' }}>
                                                            Choose another default address first before deleting your default destination.
                                                        </p>
                                                    )}
                                                </>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    {/* Read-only Order Delivery Snapshot History */}
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <span>Past Order Delivery Destinations</span>
                            </h2>
                            <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                                Locked snapshots recorded on placed orders
                            </span>
                        </div>

                        {recent_addresses.length === 0 ? (
                            <div className="empty-state-box">
                                <h3>No past delivery orders recorded</h3>
                                <p style={{ margin: '0 0 1rem 0', fontSize: '13px' }}>
                                    When you place a delivery order, its immutable order delivery snapshot appears here.
                                </p>
                                <Link href="/shop" className="btn btn-primary" style={{ fontSize: '13px', minHeight: 'var(--touch-target-min)' }}>
                                    Browse Catalog
                                </Link>
                            </div>
                        ) : (
                            <div className="portal-cards-grid">
                                {recent_addresses.map((addr, idx) => (
                                    <div key={idx} className="portal-info-box" style={{ margin: 0 }}>
                                        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '0.45rem' }}>
                                            <span className="portal-badge badge-cyan">Order Snapshot</span>
                                            <span style={{ fontSize: '11px', color: 'var(--color-muted)' }}>{addr.last_used_at}</span>
                                        </div>
                                        <div style={{ fontSize: '14px', fontWeight: 700, color: 'var(--color-navy)', marginBottom: '0.25rem' }}>
                                            {addr.full_address}
                                        </div>
                                        <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginBottom: '0.5rem' }}>
                                            {addr.city ? `${addr.city}, ` : ''}{addr.state}
                                        </div>
                                        <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>
                                            Order:{' '}
                                            <Link href={`/orders/${addr.order_reference}`} style={{ color: 'var(--color-blue)', fontWeight: 700, textDecoration: 'none' }}>
                                                {addr.order_reference}
                                            </Link>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>

                {/* Add New Delivery Address Column */}
                <div>
                    <div className="portal-card">
                        <div className="portal-card-header">
                            <h2 className="portal-card-title">
                                <span>Add New Delivery Address</span>
                            </h2>
                        </div>

                        <form onSubmit={handleCreate} className="portal-form-stack">
                            <div className="portal-form-field">
                                <label htmlFor="new-addr-label" className="portal-form-label">Label (e.g., Home, Office, School) *</label>
                                <input
                                    id="new-addr-label"
                                    type="text"
                                    className="portal-form-input"
                                    placeholder="e.g. Home"
                                    value={createForm.data.label}
                                    onChange={(e) => createForm.setData('label', e.target.value)}
                                    required
                                />
                                {createForm.errors.label && <span className="portal-field-error">{createForm.errors.label}</span>}
                            </div>

                            <div className="portal-form-field">
                                <label htmlFor="new-addr-full" className="portal-form-label">Full Delivery Address *</label>
                                <textarea
                                    id="new-addr-full"
                                    rows={3}
                                    className="portal-form-input"
                                    placeholder="House number, street, area, landmark..."
                                    value={createForm.data.full_address}
                                    onChange={(e) => createForm.setData('full_address', e.target.value)}
                                    required
                                />
                                {createForm.errors.full_address && <span className="portal-field-error">{createForm.errors.full_address}</span>}
                            </div>

                            <div className="portal-form-field">
                                <label htmlFor="new-addr-phone" className="portal-form-label">Phone for Delivery *</label>
                                <input
                                    id="new-addr-phone"
                                    type="tel"
                                    className="portal-form-input"
                                    placeholder="e.g. 08012345678"
                                    value={createForm.data.delivery_phone}
                                    onChange={(e) => createForm.setData('delivery_phone', e.target.value)}
                                    required
                                />
                                {createForm.errors.delivery_phone && <span className="portal-field-error">{createForm.errors.delivery_phone}</span>}
                            </div>

                            <div className="portal-form-grid-2">
                                <div className="portal-form-field">
                                    <label htmlFor="new-addr-city" className="portal-form-label">City</label>
                                    <input
                                        id="new-addr-city"
                                        type="text"
                                        className="portal-form-input"
                                        value={createForm.data.city}
                                        onChange={(e) => createForm.setData('city', e.target.value)}
                                    />
                                </div>
                                <div className="portal-form-field">
                                    <label htmlFor="new-addr-state" className="portal-form-label">State</label>
                                    <input
                                        id="new-addr-state"
                                        type="text"
                                        className="portal-form-input"
                                        value={createForm.data.state}
                                        onChange={(e) => createForm.setData('state', e.target.value)}
                                    />
                                </div>
                            </div>

                            <label className="portal-checkbox-row" htmlFor="new-addr-default">
                                <input
                                    id="new-addr-default"
                                    type="checkbox"
                                    checked={createForm.data.is_default}
                                    onChange={(e) => createForm.setData('is_default', e.target.checked)}
                                />
                                <span>Set as my default delivery address</span>
                            </label>

                            <button
                                type="submit"
                                disabled={createForm.processing}
                                className="btn btn-primary"
                                style={{ width: '100%', minHeight: 'var(--touch-target-min)' }}
                            >
                                {createForm.processing ? 'Saving Address...' : 'Save Address'}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </CustomerLayout>
    );
}
