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
  fulfilment_cycle: string;
  is_delayed: boolean;
  delay_reason: string | null;
  delay_new_eta: string | null;
  open_problems_count: number;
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
    delayed: number;
    problems: number;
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

      <div className="admin-page-header" style={{ flexWrap: 'wrap', gap: '12px' }}>
        <div>
          <h1 className="admin-page-title">Fulfilment Queue</h1>
          <p className="admin-page-subtitle">
            Warehouse picking, packing, dispatch, delays, problem triage, and secure collection counter.
          </p>
        </div>

        <div className="admin-header-actions" style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', alignItems: 'center' }}>
          <Link href="/admin/fulfilment/problems" className="btn btn-outline" style={{ minHeight: '44px' }}>
            Delayed / Problems ({counts.delayed + counts.problems})
          </Link>
          <Link href="/admin/fulfilment/reports" className="btn btn-secondary" style={{ minHeight: '44px' }}>
            Fulfilment Reports
          </Link>
          <select
            className="filter-select"
            aria-label="Filter fulfilment type"
            style={{ minHeight: '44px' }}
            value={filters.type || ''}
            onChange={(e) => handleTypeFilter(e.target.value)}
          >
            <option value="">All Types (Delivery &amp; Collection)</option>
            <option value="delivery">Delivery Only</option>
            <option value="collection">Collection Only</option>
          </select>
        </div>
      </div>

      {/* Tabs */}
      <div className="filter-tabs-container" style={{ marginBottom: '24px', display: 'flex', flexWrap: 'wrap', gap: '8px' }}>
        <button type="button" className={`filter-tab ${filters.tab === 'all' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('all')}>
          All Paid ({counts.all})
        </button>
        <button type="button" className={`filter-tab ${filters.tab === 'processing' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('processing')}>
          Processing ({counts.processing})
        </button>
        <button type="button" className={`filter-tab ${filters.tab === 'picking' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('picking')}>
          Picking ({counts.picking})
        </button>
        <button type="button" className={`filter-tab ${filters.tab === 'packed' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('packed')}>
          Packed ({counts.packed})
        </button>
        <button type="button" className={`filter-tab ${filters.tab === 'ready' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('ready')}>
          Ready / Pickup ({counts.ready})
        </button>
        <button type="button" className={`filter-tab ${filters.tab === 'shipped' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('shipped')}>
          Dispatched ({counts.shipped})
        </button>
        <button type="button" className={`filter-tab ${filters.tab === 'delayed' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('delayed')}>
          Delayed ({counts.delayed})
        </button>
        <button type="button" className={`filter-tab ${filters.tab === 'problems' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('problems')}>
          Problems ({counts.problems})
        </button>
        <button type="button" className={`filter-tab ${filters.tab === 'completed' ? 'active' : ''}`} style={{ minHeight: '44px' }} onClick={() => handleTabChange('completed')}>
          Completed ({counts.completed})
        </button>
      </div>

      {/* Search Bar */}
      <div className="admin-search-bar" style={{ marginBottom: '20px' }}>
        <form onSubmit={handleSearchSubmit} style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', maxWidth: '460px' }}>
          <input
            type="text"
            className="search-input"
            style={{ minHeight: '44px', flex: '1 1 200px' }}
            placeholder="Search by order ref, customer name, phone..."
            aria-label="Search fulfilment orders"
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
          />
          <button type="submit" className="btn-secondary" style={{ padding: '0 16px', minHeight: '44px' }}>
            Search
          </button>
          {filters.search && (
            <button
              type="button"
              className="btn-outline"
              style={{ minHeight: '44px' }}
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
      <div className="admin-table-container table-container">
        {orders.data.length === 0 ? (
          <div className="empty-state-card" style={{ padding: '48px', textAlign: 'center' }}>
            <h3 style={{ color: 'var(--color-navy)', fontWeight: 800 }}>No orders in this fulfilment view</h3>
            <p style={{ color: 'var(--color-muted)', fontSize: '14px', maxWidth: '420px', margin: '0 auto' }}>
              Paid orders appear here once bank transfers are verified by Owner or Sales staff.
            </p>
          </div>
        ) : (
          <table className="admin-data-table table">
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
                      style={{ fontWeight: 800, color: 'var(--color-blue)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', minHeight: '44px' }}
                    >
                      {order.reference}
                    </Link>
                    {order.fulfilment_cycle === 'redelivery' && (
                      <div>
                        <span className="badge" style={{ background: '#E0F2FE', color: '#0369A1', fontSize: '11px' }}>
                          Redelivery Cycle
                        </span>
                      </div>
                    )}
                  </td>
                  <td>
                    <div style={{ fontWeight: 700, color: 'var(--color-ink)' }}>{order.customer_name}</div>
                    <div style={{ fontSize: '12px', color: 'var(--color-muted)' }}>{order.customer_phone}</div>
                  </td>
                  <td>
                    {order.fulfilment_type === 'collection' ? (
                      <span className="badge badge-waiting" style={{ background: '#FEF3C7', color: '#92400E' }}>
                        Pickup
                      </span>
                    ) : (
                      <span className="badge badge-pending" style={{ background: '#E0F2FE', color: '#0369A1' }}>
                        Delivery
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
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '4px', alignItems: 'flex-start' }}>
                      {getStatusBadge(order.fulfilment_status)}
                      {order.is_delayed && (
                        <span className="badge" style={{ background: '#FEF3C7', color: '#92400E', border: '1px solid #FDE68A', fontSize: '11px' }}>
                          Delayed {order.delay_new_eta ? `• ETA ${order.delay_new_eta}` : ''}
                        </span>
                      )}
                      {order.open_problems_count > 0 && (
                        <span className="badge" style={{ background: '#FEE2E2', color: '#991B1B', border: '1px solid #FECACA', fontSize: '11px' }}>
                          {order.open_problems_count} Open Problem
                        </span>
                      )}
                    </div>
                  </td>
                  <td style={{ fontSize: '13px', color: 'var(--color-muted)' }}>
                    {order.paid_at || 'Verified'}
                  </td>
                  <td style={{ textAlign: 'right' }}>
                    <Link
                      href={`/admin/fulfilment/${order.reference}`}
                      className="btn-primary"
                      style={{ padding: '10px 14px', fontSize: '13px', minHeight: '44px', display: 'inline-flex', alignItems: 'center' }}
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
        <div className="pagination-container" style={{ marginTop: '24px', display: 'flex', justifyContent: 'center', gap: '6px', flexWrap: 'wrap' }}>
          {orders.links.map((link, idx) => (
            <Link
              key={idx}
              href={link.url || '#'}
              className={`pagination-btn ${link.active ? 'active' : ''} ${!link.url ? 'disabled' : ''}`}
              style={{ minHeight: '44px', display: 'inline-flex', alignItems: 'center', padding: '0 14px' }}
              dangerouslySetInnerHTML={{ __html: link.label }}
            />
          ))}
        </div>
      )}
    </AdminLayout>
  );
}
