import React, { useState } from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import StorefrontLayout from '../../Layouts/StorefrontLayout';

interface PrefilledCustomer {
  name: string;
  email: string;
  phone: string;
}

interface ServiceBookProps {
  initialCategory: string;
  categories: string[];
  serviceTypes: string[];
  prefilledCustomer: PrefilledCustomer | null;
  storeAddress: string;
  supportPhone: string;
}

export default function ServiceBook({
  initialCategory,
  categories,
  serviceTypes,
  prefilledCustomer,
  storeAddress,
  supportPhone,
}: ServiceBookProps) {
  const [idempotencyKey] = useState(() => 'srv_' + Math.random().toString(36).substring(2) + Date.now().toString(36));

  const { data, setData, post, processing, errors } = useForm({
    category: initialCategory,
    service_type: 'repair',
    device_brand: '',
    device_model: '',
    serial_number: '',
    reported_fault: '',
    accessories_included: '',
    priority: 'standard',
    customer_name: prefilledCustomer?.name || '',
    customer_email: prefilledCustomer?.email || '',
    customer_phone: prefilledCustomer?.phone || '',
    idempotency_key: idempotencyKey,
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/services/book');
  };

  const formatCategoryLabel = (cat: string) => {
    switch (cat) {
      case 'laptops':
        return 'Laptops & Notebooks';
      case 'desktops':
        return 'Desktops & All-in-Ones';
      case 'projectors':
        return 'Projectors & AV Systems';
      case 'printers':
        return 'Printers & Plotters';
      case 'accessories':
        return 'Accessories & Peripherals';
      case 'other_ict':
        return 'Other ICT & Networking';
      default:
        return cat.replace('_', ' ');
    }
  };

  const formatServiceTypeLabel = (type: string) => {
    switch (type) {
      case 'repair':
        return 'Hardware Repair';
      case 'maintenance':
        return 'Preventive Maintenance';
      case 'troubleshooting':
        return 'Diagnostic Troubleshooting';
      case 'software_setup':
        return 'Software & OS Installation';
      default:
        return type.replace('_', ' ');
    }
  };

  return (
    <StorefrontLayout>
      <Head title="Book a Service Request — ASATECHUB" />

      <div className="wrap" style={{ maxWidth: '1200px', margin: '0 auto', padding: '24px 16px 48px' }}>
        <div style={{ marginBottom: '20px' }}>
          <Link href="/services" style={{ color: 'var(--color-blue)', textDecoration: 'none', fontSize: '0.9rem' }}>
            ← Back to Services Overview
          </Link>
        </div>

        <div className="service-booking-wrapper">
          <h2>Book a Repair or ICT Service</h2>
          <p style={{ color: 'var(--color-muted)', marginBottom: '24px', fontSize: '0.95rem' }}>
            Submit your hardware details to reserve a bench diagnostic slot. This online reservation is completely nonchargeable.
          </p>

          <div
            style={{
              background: '#EFF6FF',
              border: '1px solid #BFDBFE',
              borderRadius: 'var(--radius-sm)',
              padding: '14px 16px',
              marginBottom: '24px',
              fontSize: '0.9rem',
              color: '#1E40AF',
            }}
          >
            <strong>Zero Advance Fee Policy:</strong> Online booking reserves your diagnostic slot at our Kaduna store. No payment or debit card is required until repair estimate approval.
          </div>

          <form onSubmit={handleSubmit}>
            {/* 1. Equipment Category & Service Type */}
            <h3 style={{ color: 'var(--color-navy)', fontSize: '1.1rem', marginBottom: '12px' }}>
              1. Equipment &amp; Service Classification
            </h3>
            <div className="service-form-grid service-form-grid-2">
              <div>
                <label htmlFor="category" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                  Hardware Category <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <select
                  id="category"
                  className="input"
                  style={{ width: '100%', minHeight: '44px' }}
                  value={data.category}
                  onChange={(e) => setData('category', e.target.value)}
                >
                  {categories.map((cat) => (
                    <option key={cat} value={cat}>
                      {formatCategoryLabel(cat)}
                    </option>
                  ))}
                </select>
                {errors.category && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.category}</p>}
              </div>

              <div>
                <label htmlFor="service_type" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                  Requested Service <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <select
                  id="service_type"
                  className="input"
                  style={{ width: '100%', minHeight: '44px' }}
                  value={data.service_type}
                  onChange={(e) => setData('service_type', e.target.value)}
                >
                  {serviceTypes.map((type) => (
                    <option key={type} value={type}>
                      {formatServiceTypeLabel(type)}
                    </option>
                  ))}
                </select>
                {errors.service_type && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.service_type}</p>}
              </div>
            </div>

            {/* 2. Device Hardware Details */}
            <h3 style={{ color: 'var(--color-navy)', fontSize: '1.1rem', marginTop: '24px', marginBottom: '12px' }}>
              2. Device Specifications
            </h3>
            <div className="service-form-grid service-form-grid-2">
              <div>
                <label htmlFor="device_brand" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                  Brand / Manufacturer <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <input
                  id="device_brand"
                  type="text"
                  className="input"
                  placeholder="e.g. HP, Dell, Lenovo, Epson, Cisco"
                  style={{ width: '100%', minHeight: '44px' }}
                  value={data.device_brand}
                  onChange={(e) => setData('device_brand', e.target.value)}
                  required
                />
                {errors.device_brand && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.device_brand}</p>}
              </div>

              <div>
                <label htmlFor="device_model" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                  Model / Series <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <input
                  id="device_model"
                  type="text"
                  className="input"
                  placeholder="e.g. ProBook 450 G8, EB-X51, LaserJet M110w"
                  style={{ width: '100%', minHeight: '44px' }}
                  value={data.device_model}
                  onChange={(e) => setData('device_model', e.target.value)}
                  required
                />
                {errors.device_model && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.device_model}</p>}
              </div>
            </div>

            <div className="service-form-grid service-form-grid-2">
              <div>
                <label htmlFor="serial_number" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                  Serial Number (Optional)
                </label>
                <input
                  id="serial_number"
                  type="text"
                  className="input"
                  placeholder="e.g. 5CD1234XYZ"
                  style={{ width: '100%', minHeight: '44px' }}
                  value={data.serial_number}
                  onChange={(e) => setData('serial_number', e.target.value)}
                />
              </div>

              <div>
                <label htmlFor="priority" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                  Priority Level
                </label>
                <select
                  id="priority"
                  className="input"
                  style={{ width: '100%', minHeight: '44px' }}
                  value={data.priority}
                  onChange={(e) => setData('priority', e.target.value)}
                >
                  <option value="standard">Standard Bench Queue</option>
                  <option value="urgent">Urgent / Critical ICT Need</option>
                </select>
              </div>
            </div>

            <div style={{ marginTop: '16px' }}>
              <label htmlFor="reported_fault" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                Reported Fault or Request Details <span style={{ color: 'var(--color-danger)' }}>*</span>
              </label>
              <textarea
                id="reported_fault"
                className="input"
                rows={4}
                placeholder="Describe the issue: What happens? When did it start? Are there error codes or physical signs?"
                style={{ width: '100%', padding: '10px' }}
                value={data.reported_fault}
                onChange={(e) => setData('reported_fault', e.target.value)}
                required
              />
              {errors.reported_fault && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.reported_fault}</p>}
            </div>

            <div style={{ marginTop: '16px' }}>
              <label htmlFor="accessories_included" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                Accessories Included With Device (Optional)
              </label>
              <input
                id="accessories_included"
                type="text"
                className="input"
                placeholder="e.g. AC adapter/charger, power cord, protective sleeve, USB dongle"
                style={{ width: '100%', minHeight: '44px' }}
                value={data.accessories_included}
                onChange={(e) => setData('accessories_included', e.target.value)}
              />
            </div>

            {/* 3. Customer Contact Information */}
            <h3 style={{ color: 'var(--color-navy)', fontSize: '1.1rem', marginTop: '24px', marginBottom: '12px' }}>
              3. Customer Contact Details
            </h3>
            <div className="service-form-grid service-form-grid-2">
              <div>
                <label htmlFor="customer_name" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                  Full Name <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <input
                  id="customer_name"
                  type="text"
                  className="input"
                  style={{ width: '100%', minHeight: '44px' }}
                  value={data.customer_name}
                  onChange={(e) => setData('customer_name', e.target.value)}
                  required
                />
                {errors.customer_name && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.customer_name}</p>}
              </div>

              <div>
                <label htmlFor="customer_phone" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                  Phone Number <span style={{ color: 'var(--color-danger)' }}>*</span>
                </label>
                <input
                  id="customer_phone"
                  type="tel"
                  className="input"
                  placeholder="e.g. 08012345678"
                  style={{ width: '100%', minHeight: '44px' }}
                  value={data.customer_phone}
                  onChange={(e) => setData('customer_phone', e.target.value)}
                  required
                />
                {errors.customer_phone && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.customer_phone}</p>}
              </div>
            </div>

            <div style={{ marginTop: '16px' }}>
              <label htmlFor="customer_email" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                Email Address <span style={{ color: 'var(--color-danger)' }}>*</span>
              </label>
              <input
                id="customer_email"
                type="email"
                className="input"
                style={{ width: '100%', minHeight: '44px' }}
                value={data.customer_email}
                onChange={(e) => setData('customer_email', e.target.value)}
                required
              />
              {errors.customer_email && <p style={{ color: 'var(--color-danger)', fontSize: '0.8rem', marginTop: '4px' }}>{errors.customer_email}</p>}
            </div>

            <div style={{ marginTop: '32px' }}>
              <button
                type="submit"
                disabled={processing}
                className="btn btn-n"
                style={{
                  width: '100%',
                  minHeight: '48px',
                  fontSize: '1rem',
                  fontWeight: 700,
                  backgroundColor: 'var(--color-blue)',
                  color: '#FFFFFF',
                }}
              >
                {processing ? 'Registering Booking...' : 'Submit Service Booking Request'}
              </button>
            </div>
          </form>
        </div>
      </div>
    </StorefrontLayout>
  );
}
