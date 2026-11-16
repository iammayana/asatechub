import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface TechnicianItem {
  id: number;
  name: string;
}

interface ServiceJobItem {
  id: number;
  reference: string;
  customer_name: string;
  customer_phone: string;
  customer_email: string;
  category: string;
  device_brand: string;
  device_model: string;
  service_type: string;
  priority: string;
  status: string;
  created_at: string;
  assigned_technician: TechnicianItem | null;
}

interface PaginatedJobs {
  data: ServiceJobItem[];
  current_page: number;
  last_page: number;
  total: number;
  links: { url: string | null; label: string; active: boolean }[];
}

interface ServicesIndexProps {
  jobs: PaginatedJobs;
  technicians: TechnicianItem[];
  statusCounts: Record<string, number>;
  filters: {
    status?: string;
    category?: string;
    priority?: string;
    technician_id?: string;
    search?: string;
  };
  categories: string[];
  statuses: string[];
}

export default function ServicesIndex({
  jobs,
  technicians,
  statusCounts,
  filters,
  categories,
  statuses,
}: ServicesIndexProps) {
  const handleFilterChange = (key: string, value: string) => {
    router.get(
      '/admin/services',
      { ...filters, [key]: value || undefined },
      { preserveState: true, replace: true }
    );
  };

  return (
    <AdminLayout title="Services Workbench">
      <Head title="Services Workbench — ASATECHUB" />

      <div style={{ marginBottom: '24px', display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '16px' }}>
        <div>
          <h1 style={{ color: 'var(--color-navy)', margin: '0 0 4px', fontSize: '1.75rem' }}>
            Services &amp; Repairs Workbench
          </h1>
          <p style={{ color: 'var(--color-muted)', margin: 0, fontSize: '0.9rem' }}>
            Manage diagnostic bookings, counter intake custody, and technician bench assignments.
          </p>
        </div>
        <div>
          <Link
            href="/admin/services/create"
            className="btn btn-n"
            style={{
              backgroundColor: 'var(--color-blue)',
              color: '#FFFFFF',
              fontWeight: 600,
              minHeight: '44px',
              padding: '0 20px',
              display: 'inline-flex',
              alignItems: 'center',
              gap: '8px',
            }}
          >
            <span>+</span> Physical Counter Intake
          </Link>
        </div>
      </div>

      {/* KPI Chips */}
      <div className="service-kpi-bar">
        {[
          { key: '', label: 'All Jobs', count: statusCounts.all },
          { key: 'booked', label: 'Booked', count: statusCounts.booked },
          { key: 'received', label: 'Received (Counter)', count: statusCounts.received },
          { key: 'diagnosing', label: 'Under Diagnosis', count: statusCounts.diagnosing },
          { key: 'in_repair', label: 'In Repair', count: statusCounts.in_repair },
          { key: 'awaiting_parts', label: 'Awaiting Parts', count: statusCounts.awaiting_parts },
          { key: 'ready', label: 'Ready for Release', count: statusCounts.ready },
          { key: 'completed', label: 'Completed', count: statusCounts.completed },
        ].map((chip) => {
          const isActive = (filters.status || '') === chip.key;
          return (
            <button
              key={chip.key}
              type="button"
              className={`service-kpi-chip ${isActive ? 'is-active' : ''}`}
              onClick={() => handleFilterChange('status', chip.key)}
            >
              <span>{chip.label}</span>
              <span className="badge" style={{ padding: '2px 8px', borderRadius: '999px', fontSize: '0.75rem' }}>
                {chip.count ?? 0}
              </span>
            </button>
          );
        })}
      </div>

      {/* Filters Bar */}
      <div
        style={{
          background: 'var(--color-surface)',
          border: '1px solid var(--color-border)',
          borderRadius: 'var(--radius-md)',
          padding: '16px',
          marginBottom: '20px',
          display: 'flex',
          gap: '12px',
          flexWrap: 'wrap',
          alignItems: 'center',
        }}
      >
        <div style={{ flex: '1 1 240px' }}>
          <input
            type="text"
            className="input"
            placeholder="Search ref, customer, phone, brand..."
            style={{ width: '100%', minHeight: '40px' }}
            defaultValue={filters.search || ''}
            onKeyDown={(e) => {
              if (e.key === 'Enter') {
                handleFilterChange('search', (e.target as HTMLInputElement).value);
              }
            }}
          />
        </div>

        <div>
          <select
            className="input"
            style={{ minHeight: '40px' }}
            value={filters.category || ''}
            onChange={(e) => handleFilterChange('category', e.target.value)}
          >
            <option value="">All Categories</option>
            {categories.map((c) => (
              <option key={c} value={c}>{c.replace('_', ' ').toUpperCase()}</option>
            ))}
          </select>
        </div>

        <div>
          <select
            className="input"
            style={{ minHeight: '40px' }}
            value={filters.priority || ''}
            onChange={(e) => handleFilterChange('priority', e.target.value)}
          >
            <option value="">All Priorities</option>
            <option value="standard">Standard</option>
            <option value="urgent">Urgent</option>
          </select>
        </div>

        <div>
          <select
            className="input"
            style={{ minHeight: '40px' }}
            value={filters.technician_id || ''}
            onChange={(e) => handleFilterChange('technician_id', e.target.value)}
          >
            <option value="">All Technicians</option>
            {technicians.map((t) => (
              <option key={t.id} value={t.id}>{t.name}</option>
            ))}
          </select>
        </div>

        {(filters.status || filters.category || filters.priority || filters.technician_id || filters.search) && (
          <div>
            <Link
              href="/admin/services"
              className="btn btn-s"
              style={{ minHeight: '40px', fontSize: '0.85rem' }}
            >
              Reset Filters
            </Link>
          </div>
        )}
      </div>

      {/* Jobs Data Table */}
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
                <th>Technician</th>
                <th>Status</th>
                <th>Date</th>
                <th style={{ textAlign: 'right' }}>Action</th>
              </tr>
            </thead>
            <tbody>
              {jobs.data.length === 0 ? (
                <tr>
                  <td colSpan={8} style={{ textAlign: 'center', padding: '32px', color: 'var(--color-muted)' }}>
                    No service jobs match the selected filter criteria.
                  </td>
                </tr>
              ) : (
                jobs.data.map((job) => (
                  <tr key={job.id}>
                    <td>
                      <Link
                        href={`/admin/services/${job.reference}`}
                        style={{ fontWeight: 700, color: 'var(--color-blue)', textDecoration: 'none' }}
                      >
                        {job.reference}
                      </Link>
                    </td>
                    <td>
                      <div style={{ fontWeight: 600 }}>{job.customer_name}</div>
                      <div style={{ fontSize: '0.8rem', color: 'var(--color-muted)' }}>{job.customer_phone}</div>
                    </td>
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
                      {job.assigned_technician ? (
                        <span style={{ fontWeight: 500 }}>{job.assigned_technician.name}</span>
                      ) : (
                        <span style={{ color: '#C2410C', fontSize: '0.8rem', fontStyle: 'italic' }}>Unassigned</span>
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
                        href={`/admin/services/${job.reference}`}
                        className="btn btn-s"
                        style={{ minHeight: '32px', padding: '0 12px', fontSize: '0.8rem' }}
                      >
                        Manage
                      </Link>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination */}
        {jobs.last_page > 1 && (
          <div style={{ padding: '16px', display: 'flex', justifyContent: 'center', gap: '6px' }}>
            {jobs.links.map((link, idx) => (
              <Link
                key={idx}
                href={link.url || '#'}
                className={`btn btn-s ${link.active ? 'btn-active' : ''}`}
                style={{
                  minHeight: '36px',
                  padding: '0 12px',
                  pointerEvents: link.url ? 'auto' : 'none',
                  opacity: link.url ? 1 : 0.5,
                }}
                dangerouslySetInnerHTML={{ __html: link.label }}
              />
            ))}
          </div>
        )}
      </div>
    </AdminLayout>
  );
}
