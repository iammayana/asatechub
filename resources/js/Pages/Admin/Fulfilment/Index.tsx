import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '../../../Layouts/AdminLayout';

interface FulfilmentOrderSummary {
  id: number;
  reference: string;
  customer_name: string;
  customer_phone: string;
  fulfilment_type: 'delivery' | 'collection';
  fulfilment_status: string;
  stock_reservation_status: string;
  total_amount_naira: string;
  items_count: number;
  total_units: number;
  picked_units: number;
  paid_at: string | null;
  created_at: string;
  is_fully_picked: boolean;
  has_active_code: boolean;
}

interface FulfilmentQueueProps {
  orders: {
    data: FulfilmentOrderSummary[];
    links: Array<{
      url: string | null;
      label: string;
      active: boolean;
    }>;
    current_page: number;
    last_page: number;
    total: number;
  };
  filters: {
    tab: string;
    type?: string;
    search?: string;
  };
  counts: {
    all: number;
    processing: number;
    picking: number;
    packed: number;
    ready: number;
    shipped: number;
    completed: number;
  };
}

export default function FulfilmentIndex({ orders, filters, counts }: FulfilmentQueueProps) {
  const [searchTerm, setSearchTerm] = useState(filters.search || '');

  const handleTabChange = (tab: string) => {
    router.get('/admin/fulfilment', { ...filters, tab, page: 1 }, { preserveState: true });
  };

  const handleTypeFilter = (type: string) => {
    router.get('/admin/fulfilment', { ...filters, type: type || undefined, page: 1 }, { preserveState: true });
  };

  const handleSearchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/admin/fulfilment', { ...filters, search: searchTerm || undefined, page: 1 }, { preserveState: true });
  };

  const getStatusBadge = (status: string) => {
    const formatted = status.replace(/_/g, ' ').toUpperCase();
    switch (status) {
      case 'processing':
        return <span className="status-badge status-awaiting-diagnosis">Processing</span>;
      case 'picking':
        return <span className="status-badge status-in-repair">Picking</span>;
      case 'packed':
        return <span className="status-badge status-approved">Packed</span>;
      case 'ready':
      case 'ready_for_collection':
        return <span className="status-badge status-ready">Ready</span>;
      case 'shipped':
        return <span className="status-badge status-collected">Dispatched</span>;
      case 'delivered':
      case 'collected':
        return <span className="status-badge status-completed">Completed</span>;
      default:
        return <span className="status-badge status-received">{formatted}</span>;
    }
  };

  return (
    <AdminLayout title="Fulfilment Queue — ASATECHUB Admin">
      <Head title="Fulfilment Queue — ASATECHUB Admin" />

      <div className="admin-page-header">
        <div>
          <h1 className="admin-page-title">Fulfilment Queue</h1>
          <p className="admin-page-subtitle">
            Warehouse picking, packing, dispatch, and secure product collection counter.
          </p>
        </div>

        <div className="admin-header-actions">
          <select
            className="filter-select"
            value={filters.type || ''}
            onChange={(e) => handleTypeFilter(e.target.value)}
          >
            <option value="">All Types (Delivery & Collection)</option>
            <option value="delivery">Delivery Only</option>
            <option value="collection">Collection Only</option>
          </select>
        </div>
      </div>

      {/* Tabs */}
      <div className="filter-tabs-container" style={{ marginBottom: '24px' }}>
        <button
          type="button"
          className={`filter-tab ${filters.tab === 'all' ? 'active' : ''}`}
          onClick={() => handleTabChange('all')}
        >
          All Paid Orders ({counts.all})
        </button>
        <button
          type="button"
          className={`filter-tab ${filters.tab === 'processing' ? 'active' : ''}`}
          onClick={() => handleTabChange('processing')}
        >
          Processing ({counts.processing})
        </button>
        <button
          type="button"
          className={`filter-tab ${filters.tab === 'picking' ? 'active' : ''}`}
          onClick={() => handleTabChange('picking')}
        >
          Picking ({counts.picking})
        </button>
        <button
          type="button"
          className={`filter-tab ${filters.tab === 'packed' ? 'active' : ''}`}
          onClick={() => handleTabChange('packed')}
        >
          Packed ({counts.packed})
        </button>
        <button
          type="button"
          className={`filter-tab ${filters.tab === 'ready' ? 'active' : ''}`}
          onClick={() => handleTabChange('ready')}
        >
          Ready / Pickup ({counts.ready})
        </button>
        <button
          type="button"
          className={`filter-tab ${filters.tab === 'shipped' ? 'active' : ''}`}
          onClick={() => handleTabChange('shipped')}
        >
          Dispatched ({counts.shipped})
        </button>
        <button
          type="button"
          className={`filter-tab ${filters.tab === 'completed' ? 'active' : ''}`}
          onClick={() => handleTabChange('completed')}
        >
          Completed ({counts.completed})
        </button>
      </div>

      {/* Search Bar */}
      <div className="admin-search-bar" style={{ marginBottom: '20px' }}>
        <form onSubmit={handleSearchSubmit} style={{ display: 'flex', gap: '8px', maxWidth: '400px' }}>
          <input
            type="text"
            className="search-input"
            placeholder="Search by order ref, customer name, phone..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
          />
          <button type="submit" className="btn-secondary" style={{ padding: '0 16px' }}>
            Search
          </button>
          {filters.search && (
            <button
              type="button"
              className="btn-outline"
              onClick={() => {
                setSearchTerm('');
                router.get('/admin/fulfilment', { ...filters, search: undefined });
              }}
            >
              Clear
            </button>
          )}
        </form>
      </div>

      {/* Queue Table */}
      <div className="admin-table-container">
        {orders.data.length === 0 ? (
          <div className="empty-state-card" style={{ padding: '48px', textAlign: 'center' }}>
            <div style={{ fontSize: '2.5rem', marginBottom: '12px' }}>📦</div>
            <h3 style={{ color: 'var(--color-navy)', fontWeight: 800 }}>No orders in this fulfilment queue</h3>
            <p style={{ color: 'var(--color-muted)', fontSize: '14px', maxWidth: '400px', margin: '0 auto' }}>
              Orders appear here automatically once payment transfer is verified by Owner or Sales.
            </p>
          </div>
        ) : (
          <table className="admin-data-table">
            <thead>
              <tr>
                <th>Order Ref</th>
                <th>Customer</th>
                <th>Type</th>
                <th>Items / Pick Progress</th>
                <th>Fulfilment Status</th>
                <th>Paid At</th>
                <th style={{ textAlign: 'right' }}>Actions</th>
              </tr>
            </thead>
            <tbody>
              {orders.data.map((order) => (
                <tr key={order.id}>
                  <td>
                    <Link
                      href={`/admin/fulfilment/${order.reference}`}
                      style={{ fontWeight: 800, color: 'var(--color-blue)', textDecoration: 'none' }}
                    >
                      {order.reference}
                    </Link>
                  </td>
                  <td>
                    <div style={{ fontWeight: 700, color: 'var(--color-ink)' }}>{order.customer_name}</div>
                    <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>{order.customer_phone}</div>
                  </td>
                  <td>
                    {order.fulfilment_type === 'collection' ? (
                      <span className="badge badge-waiting" style={{ background: '#FEF3C7', color: '#92400E' }}>
                        🏢 Pickup
                      </span>
                    ) : (
                      <span className="badge badge-pending" style={{ background: '#E0F2FE', color: '#0369A1' }}>
                        🚚 Delivery
                      </span>
                    )}
                  </td>
                  <td>
                    <div style={{ fontSize: '13px', fontWeight: 600 }}>
                      {order.items_count} item(s) • {order.total_units} unit(s)
                    </div>
                    <div style={{ fontSize: '11px', color: order.is_fully_picked ? 'var(--color-success)' : 'var(--color-muted)' }}>
                      Picked: {order.picked_units} / {order.total_units} units
                    </div>
                  </td>
                  <td>
                    {getStatusBadge(order.fulfilment_status)}
                  </td>
                  <td style={{ fontSize: '13px', color: 'var(--color-muted)' }}>
                    {order.paid_at || 'Verified'}
                  </td>
                  <td style={{ textAlign: 'right' }}>
                    <Link
                      href={`/admin/fulfilment/${order.reference}`}
                      className="btn-primary"
                      style={{ padding: '6px 14px', fontSize: '12px', minHeight: '32px' }}
                    >
                      Workspace →
                    </Link>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>

      {/* Pagination */}
      {orders.last_page > 1 && (
        <div className="pagination-container" style={{ marginTop: '24px', display: 'flex', justifyContent: 'center', gap: '6px' }}>
          {orders.links.map((link, idx) => (
            <Link
              key={idx}
              href={link.url || '#'}
              className={`pagination-btn ${link.active ? 'active' : ''} ${!link.url ? 'disabled' : ''}`}
              dangerouslySetInnerHTML={{ __html: link.label }}
            />
          ))}
        </div>
      )}
    </AdminLayout>
  );
}
