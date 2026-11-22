import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface BankSettingsProps {
  settings: {
    bank_name: string;
    account_name: string;
    account_number: string;
    payment_instructions: string;
    is_configured: boolean;
  };
  changeoverStatus: {
    is_blocked: boolean;
    pending_service_evidence: number;
    unsettled_service_jobs: number;
    unresolved_legacy_orders: number;
    active_snapshotted_orders: number;
    total_blocking_obligations: number;
  };
}

export default function BankSettings({ settings, changeoverStatus }: BankSettingsProps) {
  const [showAccountNumber, setShowAccountNumber] = useState(false);

  const form = useForm({
    bank_name: settings.bank_name || '',
    account_name: settings.account_name || '',
    account_number: settings.account_number || '',
    payment_instructions: settings.payment_instructions || '',
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    form.put('/admin/settings/bank', {
      preserveScroll: true,
    });
  };

  const isInitialSetup = !settings.is_configured;
  const isBlocked = changeoverStatus.is_blocked && !isInitialSetup;

  return (
    <AdminLayout activeHref="/admin/settings/bank">
      <Head title="Receiving Bank Settings — ASATECHUB Admin" />

      <div className="admin-page-container">
        {/* Breadcrumb Header */}
        <div className="admin-page-header">
          <div>
            <div className="admin-breadcrumb">
              <Link href="/admin/dashboard">Admin</Link>
              <span>/</span>
              <span>Settings</span>
              <span>/</span>
              <span>Bank Account</span>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: '10px', marginTop: '4px' }}>
              <h1 className="admin-page-title" style={{ margin: 0 }}>
                Official Receiving Bank Settings
              </h1>
              <span className="role-badge role-owner">Owner Only</span>
            </div>
            <p className="admin-page-subtitle">
              Manage ASATECHUB's official corporate receiving account. All customer bank-transfer checkouts and quote payments draw from this active configuration.
            </p>
          </div>
        </div>

        {/* Changeover Status Banners */}
        {isBlocked && (
          <div className="bank-block-banner">
            <span style={{ fontSize: '1.5rem' }}>🚫</span>
            <div>
              <div style={{ fontWeight: 800, color: 'var(--color-danger)', fontSize: '1rem' }}>
                Bank Account Replacement Locked by Unsettled Obligations
              </div>
              <div style={{ fontSize: '0.85rem', color: 'var(--color-ink)', marginTop: '4px', lineHeight: 1.5 }}>
                Cannot replace the corporate bank account while <b>{changeoverStatus.total_blocking_obligations}</b> unsettled payment obligations exist:
                <ul style={{ margin: '4px 0 0 18px', padding: 0 }}>
                  {changeoverStatus.unsettled_service_jobs > 0 && (
                    <li><b>{changeoverStatus.unsettled_service_jobs}</b> service job(s) are ready awaiting payment</li>
                  )}
                  {changeoverStatus.pending_service_evidence > 0 && (
                    <li><b>{changeoverStatus.pending_service_evidence}</b> service payment evidence submission(s) are pending review</li>
                  )}
                  {changeoverStatus.unresolved_legacy_orders > 0 && (
                    <li><b>{changeoverStatus.unresolved_legacy_orders}</b> legacy retail order(s) remain pending payment without an immutable snapshot</li>
                  )}
                </ul>
                All outstanding service obligations and legacy retail orders must be verified or settled before replacing the active account.
              </div>
            </div>
          </div>
        )}

        {/* Snapshot Protection Notice */}
        <div className="bank-info-banner">
          <span style={{ fontSize: '1.25rem' }}>🛡️</span>
          <div>
            <div style={{ fontWeight: 800, color: 'var(--color-navy)', fontSize: '0.9rem' }}>
              Per-Order Snapshot Protection (Option B Active)
            </div>
            <div style={{ fontSize: '0.85rem', color: 'var(--color-muted)', marginTop: '2px' }}>
              Newly placed retail orders permanently capture a receiving-bank snapshot at checkout. There are currently <b>{changeoverStatus.active_snapshotted_orders}</b> active snapshotted orders in progress. When you update the corporate account, existing snapshotted orders remain 100% protected and will verify against their original account.
            </div>
          </div>
        </div>

        {/* Bank Settings Form */}
        <div className="admin-card" style={{ maxWidth: '720px' }}>
          <form onSubmit={handleSubmit}>
            {/* Bank Name */}
            <div className="form-group" style={{ marginBottom: '18px' }}>
              <label className="form-label">
                Official Receiving Bank Name <span style={{ color: 'var(--color-danger)' }}>*</span>
              </label>
              <input
                type="text"
                className="form-input"
                placeholder="e.g. First Bank of Nigeria, Zenith Bank"
                value={form.data.bank_name}
                onChange={(e) => form.setData('bank_name', e.target.value)}
                required
              />
              <span className="form-help-text">
                Full official registered bank name. Matches staff verification checks.
              </span>
              {form.errors.bank_name && <div className="form-error">{form.errors.bank_name}</div>}
            </div>

            {/* Account Name */}
            <div className="form-group" style={{ marginBottom: '18px' }}>
              <label className="form-label">
                Official Corporate Account Name <span style={{ color: 'var(--color-danger)' }}>*</span>
              </label>
              <input
                type="text"
                className="form-input"
                placeholder="e.g. ASATECHUB ENTERPRISES"
                value={form.data.account_name}
                onChange={(e) => form.setData('account_name', e.target.value)}
                required
              />
              <span className="form-help-text">
                Exact corporate account name displayed to customers on checkout and payment pages.
              </span>
              {form.errors.account_name && <div className="form-error">{form.errors.account_name}</div>}
            </div>

            {/* Account Number */}
            <div className="form-group" style={{ marginBottom: '18px' }}>
              <label className="form-label">
                10-Digit NUBAN Account Number <span style={{ color: 'var(--color-danger)' }}>*</span>
              </label>
              <div style={{ display: 'flex', gap: '8px' }}>
                <input
                  type={showAccountNumber ? 'text' : 'password'}
                  className="form-input"
                  placeholder="e.g. 0123456789"
                  maxLength={10}
                  value={form.data.account_number}
                  onChange={(e) => form.setData('account_number', e.target.value.replace(/[^0-9]/g, ''))}
                  required
                  style={{ fontFamily: 'monospace', fontSize: '1rem', letterSpacing: '1px' }}
                />
                <button
                  type="button"
                  className="btn-secondary"
                  style={{ minHeight: '42px', padding: '0 16px', fontSize: '0.85rem' }}
                  onClick={() => setShowAccountNumber(!showAccountNumber)}
                >
                  {showAccountNumber ? 'Hide 🔒' : 'Show 👁️'}
                </button>
              </div>
              <span className="form-help-text">
                Must be exactly 10 digits. Masked in audit logs and staff view outside this screen.
              </span>
              {form.errors.account_number && <div className="form-error">{form.errors.account_number}</div>}
            </div>

            {/* Transfer Instructions */}
            <div className="form-group" style={{ marginBottom: '24px' }}>
              <label className="form-label">Customer Payment Instructions / Transfer Advice (Optional)</label>
              <textarea
                className="form-input"
                rows={3}
                placeholder="e.g. Please use your ASH order reference as transfer narration. Transfers from commercial banks typically clear within 15 minutes."
                value={form.data.payment_instructions}
                onChange={(e) => form.setData('payment_instructions', e.target.value)}
              />
              <span className="form-help-text">
                Additional guidance rendered on checkout and tracking screens.
              </span>
              {form.errors.payment_instructions && <div className="form-error">{form.errors.payment_instructions}</div>}
            </div>

            {/* Submit Button */}
            <div style={{ display: 'flex', alignItems: 'center', gap: '16px' }}>
              <button
                type="submit"
                className="btn-primary"
                disabled={form.processing}
                style={{ minHeight: '44px', padding: '0 24px', fontWeight: 800 }}
              >
                {form.processing ? 'Saving Changes...' : 'Save Receiving Bank Details'}
              </button>
              {form.isDirty && (
                <span style={{ fontSize: '0.85rem', color: 'var(--color-warning)', fontWeight: 600 }}>
                  ● Unsaved changes
                </span>
              )}
            </div>
          </form>
        </div>
      </div>
    </AdminLayout>
  );
}
