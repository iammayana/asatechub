import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import StorefrontLayout from '../../Layouts/StorefrontLayout';

export default function TrackLookup() {
  const [reference, setReference] = useState('');
  const [error, setError] = useState('');

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const cleanRef = reference.trim().toUpperCase();

    if (!cleanRef) {
      setError('Please enter your order reference (e.g. ASH-2026-0001).');
      return;
    }

    if (!cleanRef.startsWith('ASH-')) {
      setError('Order references must start with "ASH-" (e.g. ASH-2026-0001).');
      return;
    }

    router.visit(`/orders/${cleanRef}`);
  };

  return (
    <StorefrontLayout>
      <Head title="Track Your Order — ASATECHUB" />

      <div className="storefront-container" style={{ maxWidth: '640px' }}>
        <div style={{ textAlign: 'center', marginBottom: '32px' }}>
          <div style={{ fontSize: '3rem', marginBottom: '12px' }}>📦</div>
          <h1 style={{ fontSize: '1.75rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 8px 0' }}>
            Track Your Order
          </h1>
          <p style={{ color: 'var(--color-muted)', fontSize: '14px', margin: 0 }}>
            Enter your official ASATECHUB order reference to check verification, payment, and fulfilment status.
          </p>
        </div>

        <div style={{ background: 'var(--color-surface)', padding: '32px', borderRadius: 'var(--radius-lg)', border: '1px solid var(--color-border)' }}>
          {error && (
            <div className="danger-box" style={{ margin: '0 0 16px 0' }}>
              {error}
            </div>
          )}

          <form onSubmit={handleSubmit}>
            <div style={{ marginBottom: '20px' }}>
              <label htmlFor="order-ref" style={{ display: 'block', fontWeight: 700, fontSize: '14px', marginBottom: '6px' }}>
                Order Reference *
              </label>
              <input
                id="order-ref"
                type="text"
                placeholder="e.g. ASH-2026-0001"
                value={reference}
                onChange={e => {
                  setReference(e.target.value);
                  setError('');
                }}
                style={{ width: '100%', minHeight: '48px', padding: '10px 14px', fontSize: '16px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', textTransform: 'uppercase' }}
                required
              />
              <small style={{ color: 'var(--color-muted)', display: 'block', marginTop: '6px' }}>
                Format: <code>ASH-YYYY-XXXX</code> (provided upon checkout)
              </small>
            </div>

            <button type="submit" className="btn-primary" style={{ width: '100%', minHeight: '48px', fontSize: '16px' }}>
              Track Order Status →
            </button>
          </form>

          <div style={{ marginTop: '24px', paddingTop: '20px', borderTop: '1px solid var(--color-border)', textAlign: 'center', fontSize: '13px', color: 'var(--color-muted)' }}>
            Are you a registered customer? <a href="/login" style={{ color: 'var(--color-blue)', fontWeight: 600 }}>Log in to view all your orders</a>
          </div>
        </div>
      </div>
    </StorefrontLayout>
  );
}
