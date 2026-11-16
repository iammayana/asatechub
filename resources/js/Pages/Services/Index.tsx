import React from 'react';
import { Head, Link } from '@inertiajs/react';
import StorefrontLayout from '../../Layouts/StorefrontLayout';

interface CategoryItem {
  id: string;
  name: string;
  description: string;
  icon: string;
}

interface ServiceTypeItem {
  id: string;
  name: string;
}

interface ServicesIndexProps {
  categories: CategoryItem[];
  serviceTypes: ServiceTypeItem[];
  diagnosisFeeNaira: string | null;
  storeAddress: string;
  supportPhone: string;
}

const CATEGORY_EMOJIS: Record<string, string> = {
  laptop: '💻',
  desktop: '🖥️',
  projector: '📽️',
  printer: '🖨️',
  accessories: '⌨️',
  network: '🌐',
};

export default function ServicesIndex({
  categories,
  serviceTypes,
  diagnosisFeeNaira,
  storeAddress,
  supportPhone,
}: ServicesIndexProps) {
  return (
    <StorefrontLayout>
      <Head title="Computer Products Repairs & ICT Solutions — ASATECHUB" />

      <div className="wrap" style={{ maxWidth: '1200px', margin: '0 auto', padding: '24px 16px 48px' }}>
        {/* Hero Section */}
        <div className="services-hero">
          <h1>
            Expert Computer Products &amp; <span>ICT Solutions</span>
          </h1>
          <p>
            Your trusted technical partner in Kaduna State. Certified component-level repairs, preventive
            maintenance, diagnostic troubleshooting, and enterprise hardware servicing.
          </p>
          <div className="services-hero-actions">
            <Link href="/services/book" className="btn btn-n" style={{ backgroundColor: 'var(--color-cyan)', color: 'var(--color-navy)', fontWeight: 700 }}>
              Book a Service Request
            </Link>
            <Link href="/services/track" className="btn btn-s" style={{ backgroundColor: 'rgba(255, 255, 255, 0.1)', color: '#FFFFFF', borderColor: 'rgba(255, 255, 255, 0.3)' }}>
              Track Existing Service
            </Link>
          </div>
        </div>

        {/* Categories Section */}
        <div style={{ marginBottom: '40px' }}>
          <h2 style={{ color: 'var(--color-navy)', marginBottom: '8px', fontSize: '1.5rem' }}>
            Supported Hardware Categories
          </h2>
          <p style={{ color: 'var(--color-muted)', marginBottom: '24px' }}>
            We service all six primary computer and ICT equipment categories with genuine parts and verified diagnostic protocols.
          </p>

          <div className="services-grid">
            {categories.map((cat) => (
              <div key={cat.id} className="service-category-card">
                <div style={{ fontSize: '2rem', marginBottom: '12px' }}>
                  {CATEGORY_EMOJIS[cat.icon] || '🔧'}
                </div>
                <h3>{cat.name}</h3>
                <p>{cat.description}</p>
                <div style={{ marginTop: 'auto' }}>
                  <Link
                    href={`/services/book?category=${cat.id}`}
                    className="btn btn-s"
                    style={{ width: '100%', textAlign: 'center', minHeight: '44px' }}
                  >
                    Book for {cat.name.split(' ')[0]}
                  </Link>
                </div>
              </div>
            ))}
          </div>
        </div>

        {/* Service Policy & Workflow Highlights */}
        <div
          style={{
            background: 'var(--color-surface)',
            border: '1px solid var(--color-border)',
            borderRadius: 'var(--radius-lg)',
            padding: '32px 24px',
            marginBottom: '40px',
          }}
        >
          <h2 style={{ color: 'var(--color-navy)', marginTop: 0, marginBottom: '16px' }}>
            Our Service Commitment &amp; Diagnostic Policy
          </h2>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 240px), 1fr))', gap: '24px' }}>
            <div>
              <h4 style={{ color: 'var(--color-blue)', marginBottom: '6px' }}>
                1. Nonchargeable Online Booking
              </h4>
              <p style={{ color: 'var(--color-ink)', fontSize: '0.9rem', lineHeight: 1.5 }}>
                Reserve your bench queue slot online at zero cost. No advance payment or card is required to submit a booking.
              </p>
            </div>
            <div>
              <h4 style={{ color: 'var(--color-blue)', marginBottom: '6px' }}>
                2. Fee Credited Toward Repair (DEC-02)
              </h4>
              <p style={{ color: 'var(--color-ink)', fontSize: '0.9rem', lineHeight: 1.5 }}>
                {diagnosisFeeNaira ? (
                  <>Our standard diagnostic inspection fee of ₦{diagnosisFeeNaira} is 100% credited toward your final repair cost when you approve the estimate.</>
                ) : (
                  <>Diagnostic fees are fully credited toward final repair costs upon customer estimate approval.</>
                )}
              </p>
            </div>
            <div>
              <h4 style={{ color: 'var(--color-blue)', marginBottom: '6px' }}>
                3. Privacy &amp; Non-Intrusive Testing
              </h4>
              <p style={{ color: 'var(--color-ink)', fontSize: '0.9rem', lineHeight: 1.5 }}>
                We test devices using bootable external diagnostic media. Staff will never solicit, write down, or retain your master passwords on paper.
              </p>
            </div>
          </div>
        </div>

        {/* Location & Contact Callout */}
        <div
          style={{
            textAlign: 'center',
            padding: '24px',
            background: 'var(--color-surface-alt)',
            borderRadius: 'var(--radius-md)',
            border: '1px solid var(--color-border)',
          }}
        >
          <h3 style={{ color: 'var(--color-navy)', margin: '0 0 8px' }}>
            ASATECHUB Service Center — Kaduna Store
          </h3>
          <p style={{ color: 'var(--color-muted)', margin: 0, fontSize: '0.95rem' }}>
            {storeAddress} • Helpline: {supportPhone}
          </p>
        </div>
      </div>
    </StorefrontLayout>
  );
}
