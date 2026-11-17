import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';

interface WorkshopPartItem {
  id: number;
  part_number: string;
  name: string;
  compatibility_notes: string | null;
  category: string;
  unit_of_measure: string;
  on_hand: number;
  allocated: number;
  available: number;
  low_stock_threshold: number;
  cost_price_kobo?: number;
  selling_price_kobo: number;
  location: string | null;
  is_active: boolean;
  is_low_stock: boolean;
}

interface Props {
  parts: WorkshopPartItem[];
  categories: string[];
  filters: {
    category?: string;
    search?: string;
    low_stock_only?: boolean;
  };
  isOwner: boolean;
  canManageThresholds: boolean;
}

export default function PartsCatalog({
  parts,
  categories,
  filters,
  isOwner,
  canManageThresholds,
}: Props) {
  const [showAddModal, setShowAddModal] = useState(false);
  const [editingThresholdPart, setEditingThresholdPart] = useState<WorkshopPartItem | null>(null);

  // Form for adding a new part
  const addForm = useForm({
    name: '',
    part_number: '',
    category: categories[0] || 'laptops',
    unit_of_measure: 'pcs',
    on_hand: 0,
    low_stock_threshold: 2,
    cost_price_kobo: 0,
    selling_price_kobo: 0,
    location: '',
    compatibility_notes: '',
  });

  // Form for updating low-stock threshold (Owner only)
  const thresholdForm = useForm({
    low_stock_threshold: 2,
  });

  const handleSearch = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const formData = new FormData(e.currentTarget);
    router.get(
      '/admin/workshop/parts',
      {
        search: formData.get('search') as string,
        category: formData.get('category') as string,
        low_stock_only: formData.get('low_stock_only') === '1' ? '1' : undefined,
      },
      { preserveState: true }
    );
  };

  const handleAddSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    addForm.post('/admin/workshop/parts', {
      onSuccess: () => {
        setShowAddModal(false);
        addForm.reset();
      },
    });
  };

  const handleThresholdSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingThresholdPart) return;

    thresholdForm.post(
      `/admin/workshop/parts/${editingThresholdPart.id}/threshold`,
      {
        onSuccess: () => {
          setEditingThresholdPart(null);
        },
      }
    );
  };

  const formatNaira = (kobo: number) => {
    return '₦' + (kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 });
  };

  const totalOnHand = parts.reduce((acc, p) => acc + p.on_hand, 0);
  const totalAllocated = parts.reduce((acc, p) => acc + p.allocated, 0);
  const lowStockCount = parts.filter((p) => p.is_low_stock).length;

  return (
    <AdminLayout>
      <Head title="Workshop Parts Catalog & Inventory — ASATECHUB" />

      <div className="workshop-container">
        {/* Header Bar */}
        <div className="workshop-header">
          <div>
            <h1 className="workshop-title">Workshop Parts Catalog</h1>
            <p className="workshop-subtitle">
              Manage stocked components, allocations, thresholds, and receiving inspection
            </p>
          </div>
          <div style={{ display: 'flex', gap: '8px' }}>
            <button
              type="button"
              className="workshop-btn workshop-btn-primary"
              onClick={() => setShowAddModal(true)}
            >
              + Add Catalog Part
            </button>
          </div>
        </div>

        {/* Counter Summary Cards */}
        <div className="workshop-stats-row">
          <div className="workshop-stat-card">
            <div className="workshop-stat-label">Total SKUs</div>
            <div className="workshop-stat-value">{parts.length}</div>
            <div className="workshop-stat-subtext">Active catalog components</div>
          </div>
          <div className="workshop-stat-card">
            <div className="workshop-stat-label">Physical On Hand</div>
            <div className="workshop-stat-value">{totalOnHand}</div>
            <div className="workshop-stat-subtext">Units in workshop stock</div>
          </div>
          <div className="workshop-stat-card">
            <div className="workshop-stat-label">Allocated to Jobs</div>
            <div className="workshop-stat-value" style={{ color: '#0369A1' }}>
              {totalAllocated}
            </div>
            <div className="workshop-stat-subtext">Reserved for bench repairs</div>
          </div>
          <div className="workshop-stat-card">
            <div className="workshop-stat-label">Low Stock Warnings</div>
            <div
              className="workshop-stat-value"
              style={{ color: lowStockCount > 0 ? '#B45309' : 'inherit' }}
            >
              {lowStockCount}
            </div>
            <div className="workshop-stat-subtext">POL-3.3-02 on-hand breaches</div>
          </div>
        </div>

        {/* Filters Toolbar */}
        <form onSubmit={handleSearch} className="workshop-toolbar">
          <input
            type="text"
            name="search"
            placeholder="Search part name, SKU, compatibility..."
            defaultValue={filters.search || ''}
            style={{ flex: 1, minWidth: '220px' }}
          />

          <select name="category" defaultValue={filters.category || ''}>
            <option value="">All Categories</option>
            {categories.map((c) => (
              <option key={c} value={c}>
                {c.replace('_', ' ').toUpperCase()}
              </option>
            ))}
          </select>

          <label
            style={{
              display: 'inline-flex',
              alignItems: 'center',
              gap: '6px',
              fontSize: '0.875rem',
              fontWeight: 500,
              cursor: 'pointer',
            }}
          >
            <input
              type="checkbox"
              name="low_stock_only"
              value="1"
              defaultChecked={Boolean(filters.low_stock_only)}
            />
            Low Stock Only
          </label>

          <button type="submit" className="workshop-btn workshop-btn-secondary">
            Filter
          </button>
        </form>

        {/* Data Table */}
        <div className="workshop-table-wrapper">
          <table className="workshop-table">
            <thead>
              <tr>
                <th>Part SKU</th>
                <th>Part Name &amp; Category</th>
                <th>Compatibility Notes</th>
                <th>On Hand</th>
                <th>Allocated</th>
                <th>Available</th>
                <th>Threshold</th>
                {isOwner && <th>Cost Price</th>}
                <th>Selling Price</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {parts.length === 0 ? (
                <tr>
                  <td colSpan={isOwner ? 11 : 10} style={{ textAlign: 'center', padding: '2rem' }}>
                    <div style={{ color: 'var(--color-muted)' }}>
                      No workshop parts match the selected filters.
                    </div>
                  </td>
                </tr>
              ) : (
                parts.map((part) => (
                  <tr key={part.id}>
                    <td>
                      <code style={{ fontWeight: 700, color: 'var(--color-navy)' }}>
                        {part.part_number}
                      </code>
                    </td>
                    <td>
                      <div style={{ fontWeight: 600 }}>{part.name}</div>
                      <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                        {part.category.toUpperCase()} • {part.unit_of_measure}
                      </div>
                    </td>
                    <td style={{ maxWidth: '240px', fontSize: '0.8125rem' }}>
                      {part.compatibility_notes || '—'}
                    </td>
                    <td>
                      <b>{part.on_hand}</b>
                    </td>
                    <td>
                      <span style={{ color: part.allocated > 0 ? '#0369A1' : 'inherit' }}>
                        {part.allocated}
                      </span>
                    </td>
                    <td>
                      <b>{part.available}</b>
                    </td>
                    <td>
                      <span>{part.low_stock_threshold}</span>
                    </td>
                    {isOwner && (
                      <td>
                        {part.cost_price_kobo !== undefined && part.cost_price_kobo !== null
                          ? formatNaira(part.cost_price_kobo)
                          : '—'}
                      </td>
                    )}
                    <td>{formatNaira(part.selling_price_kobo)}</td>
                    <td>
                      {part.is_low_stock ? (
                        <span className="stock-pill stock-pill-low">Low Stock</span>
                      ) : (
                        <span className="stock-pill stock-pill-ok">Adequate</span>
                      )}
                    </td>
                    <td>
                      {canManageThresholds && (
                        <button
                          type="button"
                          className="workshop-btn workshop-btn-secondary workshop-btn-sm"
                          onClick={() => {
                            setEditingThresholdPart(part);
                            thresholdForm.setData('low_stock_threshold', part.low_stock_threshold);
                          }}
                        >
                          Threshold
                        </button>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {/* Modal: Add New Workshop Part */}
        {showAddModal && (
          <div
            style={{
              position: 'fixed',
              inset: 0,
              backgroundColor: 'rgba(15, 23, 42, 0.6)',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              zIndex: 50,
              padding: '1rem',
            }}
          >
            <div
              style={{
                background: 'var(--color-surface)',
                borderRadius: 'var(--radius-md)',
                padding: '1.5rem',
                maxWidth: '520px',
                width: '100%',
                maxHeight: '90vh',
                overflowY: 'auto',
                boxShadow: '0 20px 25px -5px rgba(0, 0, 0, 0.1)',
              }}
            >
              <h3 style={{ marginTop: 0, color: 'var(--color-navy)' }}>Add Workshop Part</h3>

              <form onSubmit={handleAddSubmit} className="workshop-modal-form">
                <div className="workshop-form-group">
                  <label>Part Name *</label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. 15.6 Inch FHD 30-Pin Slim LED Screen"
                    value={addForm.data.name}
                    onChange={(e) => addForm.setData('name', e.target.value)}
                  />
                  {addForm.errors.name && (
                    <div className="workshop-form-error">{addForm.errors.name}</div>
                  )}
                </div>

                <div className="workshop-form-group">
                  <label>Category *</label>
                  <select
                    value={addForm.data.category}
                    onChange={(e) => addForm.setData('category', e.target.value)}
                  >
                    {categories.map((c) => (
                      <option key={c} value={c}>
                        {c.replace('_', ' ').toUpperCase()}
                      </option>
                    ))}
                  </select>
                </div>

                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
                  <div className="workshop-form-group">
                    <label>Initial On Hand Units</label>
                    <input
                      type="number"
                      min="0"
                      value={addForm.data.on_hand}
                      onChange={(e) => addForm.setData('on_hand', parseInt(e.target.value) || 0)}
                    />
                  </div>
                  <div className="workshop-form-group">
                    <label>Low-Stock Threshold (POL-3.3-02)</label>
                    <input
                      type="number"
                      min="0"
                      value={addForm.data.low_stock_threshold}
                      onChange={(e) =>
                        addForm.setData('low_stock_threshold', parseInt(e.target.value) || 2)
                      }
                    />
                  </div>
                </div>

                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0.75rem' }}>
                  <div className="workshop-form-group">
                    <label>Selling Price (₦)</label>
                    <input
                      type="number"
                      min="0"
                      step="500"
                      placeholder="e.g. 35000"
                      onChange={(e) =>
                        addForm.setData(
                          'selling_price_kobo',
                          Math.round((parseFloat(e.target.value) || 0) * 100)
                        )
                      }
                    />
                  </div>
                  {isOwner && (
                    <div className="workshop-form-group">
                      <label>Supplier Cost Price (₦) [Owner Only]</label>
                      <input
                        type="number"
                        min="0"
                        step="500"
                        placeholder="e.g. 25000"
                        onChange={(e) =>
                          addForm.setData(
                            'cost_price_kobo',
                            Math.round((parseFloat(e.target.value) || 0) * 100)
                          )
                        }
                      />
                    </div>
                  )}
                </div>

                <div className="workshop-form-group">
                  <label>Compatibility &amp; Specifications</label>
                  <textarea
                    rows={3}
                    placeholder="Model compatibility, voltage, connector pins, dimensions..."
                    value={addForm.data.compatibility_notes}
                    onChange={(e) => addForm.setData('compatibility_notes', e.target.value)}
                  />
                </div>

                <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '8px', marginTop: '1rem' }}>
                  <button
                    type="button"
                    className="workshop-btn workshop-btn-secondary"
                    onClick={() => setShowAddModal(false)}
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    className="workshop-btn workshop-btn-primary"
                    disabled={addForm.processing}
                  >
                    {addForm.processing ? 'Saving...' : 'Save Part'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}

        {/* Modal: Owner Threshold Configuration */}
        {editingThresholdPart && (
          <div
            style={{
              position: 'fixed',
              inset: 0,
              backgroundColor: 'rgba(15, 23, 42, 0.6)',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              zIndex: 50,
              padding: '1rem',
            }}
          >
            <div
              style={{
                background: 'var(--color-surface)',
                borderRadius: 'var(--radius-md)',
                padding: '1.5rem',
                maxWidth: '420px',
                width: '100%',
                boxShadow: '0 20px 25px -5px rgba(0, 0, 0, 0.1)',
              }}
            >
              <h3 style={{ marginTop: 0, color: 'var(--color-navy)' }}>
                Configure Low-Stock Threshold
              </h3>
              <p style={{ fontSize: '0.875rem', color: 'var(--color-muted)', marginBottom: '1rem' }}>
                Set minimum on-hand stock alert trigger for{' '}
                <b>{editingThresholdPart.name}</b> (SKU: {editingThresholdPart.part_number})
              </p>

              <form onSubmit={handleThresholdSubmit} className="workshop-modal-form">
                <div className="workshop-form-group">
                  <label>Low-Stock Threshold Units *</label>
                  <input
                    type="number"
                    min="0"
                    required
                    value={thresholdForm.data.low_stock_threshold}
                    onChange={(e) =>
                      thresholdForm.setData('low_stock_threshold', parseInt(e.target.value) || 0)
                    }
                  />
                  <div style={{ fontSize: '0.75rem', color: 'var(--color-muted)' }}>
                    POL-3.3-02: Alert triggers automatically when on-hand falls to or below this figure.
                  </div>
                </div>

                <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '8px', marginTop: '1rem' }}>
                  <button
                    type="button"
                    className="workshop-btn workshop-btn-secondary"
                    onClick={() => setEditingThresholdPart(null)}
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    className="workshop-btn workshop-btn-primary"
                    disabled={thresholdForm.processing}
                  >
                    {thresholdForm.processing ? 'Updating...' : 'Save Threshold'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        )}
      </div>
    </AdminLayout>
  );
}
