import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface CustomerMini {
  id: number;
  name: string;
}

interface TechnicianJobItem {
  id: number;
  reference: string;
  category: string;
  device_brand: string;
  device_model: string;
  service_type: string;
  priority: string;
  status: string;
  created_at: string;
  customer: CustomerMini | null;
}

interface PaginatedTechnicianJobs {
  data: TechnicianJobItem[];
  current_page: number;
  last_page: number;
  total: number;
  links: { url: string | null; label: string; active: boolean }[];
}

interface TechnicianJobsProps {
  jobs: PaginatedTechnicianJobs;
  statusCounts: Record<string, number>;
  filters: {
    status?: string;
    category?: string;
  };
  categories: string[];
}

export default function TechnicianJobs({
  jobs,
  statusCounts,
  filters,
  categories,
}: TechnicianJobsProps) {
  const handleFilter = (key: string, val: string) => {
    router.get(
      '/admin/technician/jobs',
      { ...filters, [key]: val || undefined },
      { preserveState: true, replace: true }
    );
  };

  return (
    <AdminLayout title="Technician Bench">
      <Head title="Assigned Jobs — Technician Bench — ASATECHUB" />

      <div style={{ marginBottom: '24px' }}>
        <h1 style={{ color: 'var(--color-navy)', margin: '0 0 4px', fontSize: '1.75rem' }}>
          Technician Bench Workbench
        </h1>
        <p style={{ color: 'var(--color-muted)', margin: 0, fontSize: '0.9rem' }}>
          Restricted assigned hardware queue. Diagnose faults, update bench progress, and record repair notes.
        </p>
      </div>

      {/* KPI Chips */}
      <div className="service-kpi-bar">
        {[
          { key: '', label: 'All My Jobs', count: statusCounts.all },
          { key: 'diagnosing', label: 'Under Diagnosis', count: statusCounts.diagnosing },
          { key: 'in_repair', label: 'In Repair', count: statusCounts.in_repair },
          { key: 'awaiting_parts', label: 'Awaiting Parts', count: statusCounts.awaiting_parts },
          { key: 'ready', label: 'Ready for Release', count: statusCounts.ready },
        ].map((chip) => {
          const isActive = (filters.status || '') === chip.key;
          return (
            <button
              key={chip.key}
              type="button"
              className={`service-kpi-chip ${isActive ? 'is-active' : ''}`}
              onClick={() => handleFilter('status', chip.key)}
            >
              <span>{chip.label}</span>
              <span className="badge" style={{ padding: '2px 8px', borderRadius: '999px', fontSize: '0.75rem' }}>
                {chip.count ?? 0}
              </span>
            </button>
          );
        })}
      </div>

      {/* Category Filter */}
      <div style={{ marginBottom: '16px', display: 'flex', gap: '12px' }}>
        <select
          className="input"
          style={{ minHeight: '40px' }}
          value={filters.category || ''}
          onChange={(e) => handleFilter('category', e.target.value)}
        >
          <option value="">All Categories</option>
          {categories.map((c) => (
            <option key={c} value={c}>{c.replace('_', ' ').toUpperCase()}</option>
          ))}
        </select>
        {(filters.status || filters.category) && (
          <Link href="/admin/technician/jobs" className="btn btn-s" style={{ minHeight: '40px' }}>
            Reset
          </Link>
        )}
      </div>

      {/* Table */}
      <div
        style={{
          background: 'var(--color-surface)',
          border: '1px solid var(--color-border)',
          borderRadius: 'var(--radius-md)',
          overflow: 'hidden',
        }}
      >
        <div style={{ overflowX: 'auto' }}>
          <table className="table" style={{ width: '100%', margin: 0 }}>
            <thead>
              <tr style={{ background: 'var(--color-surface-alt)' }}>
                <th>Reference</th>
                <th>Customer</th>
                <th>Hardware Equipment</th>
                <th>Priority</th>
                <th>Current Status</th>
                <th>Date Received</th>
                <th style={{ textAlign: 'right' }}>Action</th>
              </tr>
            </thead>
            <tbody>
              {jobs.data.length === 0 ? (
                <tr>
                  <td colSpan={7} style={{ textAlign: 'center', padding: '32px', color: 'var(--color-muted)' }}>
                    No service jobs currently assigned to your bench under the selected filter.
                  </td>
                </tr>
              ) : (
                jobs.data.map((job) => (
                  <tr key={job.id}>
                    <td>
                      <Link
                        href={`/admin/technician/jobs/${job.reference}`}
                        style={{ fontWeight: 700, color: 'var(--color-blue)', textDecoration: 'none' }}
                      >
                        {job.reference}
                      </Link>
                    </td>
                    <td>{job.customer?.name || 'Customer'}</td>
                    <td>
                      <div>{job.device_brand} {job.device_model}</div>
                      <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)', textTransform: 'capitalize' }}>
                        {job.category.replace('_', ' ')}
                      </div>
                    </td>
                    <td>
                      {job.priority === 'urgent' ? (
                        <span style={{ background: '#FEF2F2', color: '#B91C1C', padding: '2px 8px', borderRadius: '4px', fontSize: '0.75rem', fontWeight: 700 }}>
                          URGENT
                        </span>
                      ) : (
                        <span style={{ color: 'var(--color-muted)', fontSize: '0.8rem' }}>Standard</span>
                      )}
                    </td>
                    <td>
                      <span className={`status-pill status-pill-${job.status}`}>
                        {job.status.replace('_', ' ')}
                      </span>
                    </td>
                    <td style={{ fontSize: '0.85rem', color: 'var(--color-muted)' }}>
                      {new Date(job.created_at).toLocaleDateString()}
                    </td>
                    <td style={{ textAlign: 'right' }}>
                      <Link
                        href={`/admin/technician/jobs/${job.reference}`}
                        className="btn btn-s"
                        style={{ minHeight: '32px', padding: '0 12px', fontSize: '0.8rem' }}
                      >
                        Bench Work →
                      </Link>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </AdminLayout>
  );
}
