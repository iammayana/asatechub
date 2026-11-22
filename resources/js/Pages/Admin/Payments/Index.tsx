import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface OrderItemSummary {
  id: number;
  reference: string;
  customer_name: string;
  customer_email: string;
  total_amount_kobo: number;
  total_amount_naira: string;
  payment_status: string;
  evidence_review_status: string;
  is_legacy: boolean;
  transfer_reference?: string | null;
  amount_declared_naira?: string | null;
  uploaded_at?: string | null;
  created_at: string;
}

interface IndexProps {
  orders: {
    data: OrderItemSummary[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  filters: {
    status: string;
    search: string;
  };
  counts: {
    pending: number;
    verified: number;
    rejected: number;
    total: number;
  };
}

export default function Index({ orders, filters, counts }: IndexProps) {
  const [search, setSearch] = useState(filters.search || '');

  const handleSearch = (e: React.FormEvent) => {
    e.preventDefault();
    router.get(
      '/admin/payment-verification',
      { status: filters.status, search },
      { preserveState: true, replace: true }
    );
  };

  const handleTabChange = (status: string) => {
    router.get(
      '/admin/payment-verification',
      { status, search: filters.search },
      { preserveState: true }
    );
  };

  const getStatusBadge = (order: OrderItemSummary) => {
    if (order.payment_status === 'paid') {
      return <span className="status-badge status-paid">Verified Paid</span>;
    }
    if (order.evidence_review_status === 'rejected') {
      return <span className="status-badge status-danger">Evidence Rejected</span>;
    }
    if (order.payment_status === 'verification_pending') {
      return <span className="status-badge status-warning">Verification Pending</span>;
    }
    return <span className="status-badge status-muted">{order.payment_status}</span>;
  };

  return (
    <AdminLayout activeHref="/admin/payment-verification">
      <Head title="Order Payment Verification — ASATECHUB Admin" />

      <div className="admin-page-container">
        {/* Header */}
        <div className="admin-page-header">
          <div>
            <div className="admin-breadcrumb">
              <Link href="/admin/dashboard">Admin</Link>
              <span>/</span>
              <span>Commerce Controls</span>
              <span>/</span>
              <span>Payment Verification</span>
            </div>
            <h1 className="admin-page-title">Order Payment Verification</h1>
            <p className="admin-page-subtitle">
              Independently inspect bank-transfer evidence, confirm credits in official bank accounts, and verify orders into production.
            </p>
          </div>
        </div>

        {/* Tab Navigation & Search */}
        <div className="payment-queue-controls">
          <div className="payment-filter-tabs">
            <button
              type="button"
              className={`payment-tab-btn ${filters.status === 'pending' ? 'active' : ''}`}
              onClick={() => handleTabChange('pending')}
            >
              Pending Review
              <span className="tab-count-pill">{counts.pending}</span>
            </button>
            <button
              type="button"
              className={`payment-tab-btn ${filters.status === 'verified' ? 'active' : ''}`}
              onClick={() => handleTabChange('verified')}
            >
              Verified Paid
              <span className="tab-count-pill">{counts.verified}</span>
            </button>
            <button
              type="button"
              className={`payment-tab-btn ${filters.status === 'rejected' ? 'active' : ''}`}
              onClick={() => handleTabChange('rejected')}
            >
              Rejected
              <span className="tab-count-pill">{counts.rejected}</span>
            </button>
            <button
              type="button"
              className={`payment-tab-btn ${filters.status === 'all' ? 'active' : ''}`}
              onClick={() => handleTabChange('all')}
            >
              All Records
              <span className="tab-count-pill">{counts.total}</span>
            </button>
          </div>

          <form onSubmit={handleSearch} className="payment-search-form">
            <input
              type="text"
              placeholder="Search reference, customer, or narration..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="payment-search-input"
            />
            <button type="submit" className="btn-secondary" style={{ minHeight: '38px', padding: '0 14px' }}>
              Search
            </button>
            {filters.search && (
              <button
                type="button"
                className="btn-outline"
                style={{ minHeight: '38px', padding: '0 10px' }}
                onClick={() => {
                  setSearch('');
                  router.get('/admin/payment-verification', { status: filters.status });
                }}
              >
                Clear
              </button>
            )}
          </form>
        </div>

        {/* Orders Table */}
        <div className="admin-card">
          {orders.data.length === 0 ? (
            <div className="payment-empty-state">
              <span style={{ fontSize: '2.5rem' }}>📋</span>
              <h3 style={{ fontSize: '1.1rem', color: 'var(--color-navy)', margin: '8px 0 4px' }}>
                No orders match the selected queue
              </h3>
              <p style={{ color: 'var(--color-muted)', fontSize: '0.9rem', margin: 0 }}>
                {filters.status === 'pending'
                  ? 'All submitted bank-transfer evidence has been reviewed. Check back when customers submit new transfers.'
                  : 'Try adjusting your search criteria or switching to a different status tab.'}
              </p>
            </div>
          ) : (
            <div className="admin-table-wrapper">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Order Reference</th>
                    <th>Customer</th>
                    <th>Order Total</th>
                    <th>Customer Narration / Proof</th>
                    <th>Status</th>
                    <th>Snapshot</th>
                    <th style={{ textAlign: 'right' }}>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {orders.data.map((order) => (
                    <tr key={order.id}>
                      <td>
                        <div style={{ fontWeight: 800, color: 'var(--color-navy)' }}>{order.reference}</div>
                        <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>{order.created_at}</div>
                      </td>
                      <td>
                        <div style={{ fontWeight: 600 }}>{order.customer_name}</div>
                        <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>{order.customer_email}</div>
                      </td>
                      <td>
                        <div style={{ fontWeight: 800, color: 'var(--color-ink)' }}>₦{order.total_amount_naira}</div>
                      </td>
                      <td>
                        {order.transfer_reference ? (
                          <div>
                            <code style={{ fontSize: '0.8rem', fontWeight: 700 }}>{order.transfer_reference}</code>
                            {order.amount_declared_naira && (
                              <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                                Declared: ₦{order.amount_declared_naira}
                              </div>
                            )}
                          </div>
                        ) : (
                          <span style={{ color: 'var(--color-muted)', fontSize: '0.8rem' }}>No evidence submitted</span>
                        )}
                      </td>
                      <td>{getStatusBadge(order)}</td>
                      <td>
                        {order.is_legacy ? (
                          <span className="snapshot-badge snapshot-legacy" title="Pre-snapshot order">Legacy Order</span>
                        ) : (
                          <span className="snapshot-badge snapshot-active" title="Immutable per-order bank snapshot recorded">Snapshotted</span>
                        )}
                      </td>
                      <td style={{ textAlign: 'right' }}>
                        <Link
                          href={`/admin/payments/${order.reference}`}
                          className="btn-primary"
                          style={{ padding: '4px 12px', minHeight: '32px', fontSize: '0.8rem' }}
                        >
                          Review Evidence
                        </Link>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {/* Pagination */}
          {orders.last_page > 1 && (
            <div className="admin-pagination">
              {orders.links.map((link, idx) => (
                <Link
                  key={idx}
                  href={link.url || '#'}
                  className={`admin-page-link ${link.active ? 'active' : ''} ${!link.url ? 'disabled' : ''}`}
                  dangerouslySetInnerHTML={{ __html: link.label }}
                />
              ))}
            </div>
          )}
        </div>
      </div>
    </AdminLayout>
  );
}
