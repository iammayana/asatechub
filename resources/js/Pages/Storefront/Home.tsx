import React from 'react';
import { Head, Link } from '@inertiajs/react';
import StorefrontLayout, { addToLocalCart } from '../../Layouts/StorefrontLayout';

interface ProductItem {
  id: number;
  name: string;
  slug: string;
  brand: string;
  category_name: string;
  category_slug: string;
  spec_summary: string;
  base_price_kobo: number;
  price_naira: string;
  compare_at_price_naira: string | null;
  stock_badge: 'in_stock' | 'low_stock' | 'out_of_stock';
  is_available: boolean;
  is_featured?: boolean;
  primary_image_url?: string | null;
  primary_image_alt?: string | null;
}

interface CategoryItem {
  id: number;
  name: string;
  slug: string;
  description: string;
}

interface HomeProps {
  categories: CategoryItem[];
  featuredProducts: ProductItem[];
  bankConfigured: boolean;
}

const CATEGORY_ICONS: Record<string, string> = {
  laptops: '💻',
  desktops: '🖥️',
  projectors: '📽️',
  printers: '🖨️',
  accessories: '⌨️',
  equipment: '🔌',
};

function ProductCardThumb({ product }: { product: ProductItem }) {
  const [imgError, setImgError] = React.useState(false);
  const hasImage = Boolean(product.primary_image_url) && !imgError;

  return (
    <div className={`product-thumb ${!hasImage ? 'product-thumb-fallback' : ''}`}>
      {hasImage ? (
        <img
          src={product.primary_image_url!}
          alt={product.primary_image_alt || product.name}
          className="product-thumb-img"
          loading="lazy"
          onError={() => setImgError(true)}
        />
      ) : (
        <div className="product-fallback-content">
          <span className="product-fallback-icon" aria-hidden="true">
            {CATEGORY_ICONS[product.category_slug] ?? '💻'}
          </span>
          <span className="product-fallback-label">Photo coming soon</span>
        </div>
      )}
      {product.is_featured && (
        <span className="badge-featured-pill">Featured</span>
      )}
    </div>
  );
}

export default function Home({ categories, featuredProducts, bankConfigured }: HomeProps) {
  const handleAddToCart = (product: ProductItem) => {
    addToLocalCart(product, 1);
    window.dispatchEvent(new Event('asatechub:open-cart-drawer'));
  };

  return (
    <StorefrontLayout>
      <Head title="Your Partner for Computer Products and ICT Solutions — Kaduna, Nigeria" />

      <div className="storefront-container">
        {/* Hero Section */}
        <section className="hero-banner">
          <div className="hero-pill">📍 Kaduna State, Nigeria</div>
          <h1 className="hero-title">Your Partner for Computer Products and ICT Solutions</h1>
          <p className="hero-subtitle">
            Shop quality laptops, desktops, projectors, printers and accessories — and book expert repairs, software installation and maintenance with confidence.
          </p>
          <div className="hero-actions">
            <Link href="/shop" className="btn-accent">
              Shop All Products →
            </Link>
            <Link href="/orders/track" className="btn-secondary">
              Track Order Status
            </Link>
          </div>
          <div style={{ color: '#93C5FD', fontSize: '13px', marginTop: '16px' }}>
            Serving Individuals • Students • Schools • SMEs • Corporate Organisations
          </div>
        </section>

        {/* Shop by Category Section */}
        <section style={{ marginBottom: '48px' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', marginBottom: '20px' }}>
            <h2 style={{ fontSize: '1.5rem', fontWeight: 800, color: 'var(--color-navy)', margin: 0 }}>
              Shop by Category
            </h2>
            <Link href="/shop" style={{ color: 'var(--color-blue)', fontSize: '14px', fontWeight: 700, textDecoration: 'none' }}>
              View All Categories →
            </Link>
          </div>

          <div className="category-grid">
            {categories.map(cat => (
              <Link
                key={cat.id}
                href={`/shop?category=${cat.slug}`}
                className="category-card"
              >
                <div className="category-icon">{CATEGORY_ICONS[cat.slug] ?? '📦'}</div>
                <h3 className="category-name">{cat.name}</h3>
                <p className="category-desc">{cat.description}</p>
              </Link>
            ))}
          </div>
        </section>

        {/* Featured Products Section */}
        <section style={{ marginBottom: '48px' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', marginBottom: '20px' }}>
            <div>
              <h2 style={{ fontSize: '1.5rem', fontWeight: 800, color: 'var(--color-navy)', margin: 0 }}>
                Featured Products
              </h2>
              <p style={{ margin: '4px 0 0 0', color: 'var(--color-muted)', fontSize: '14px' }}>
                Tested hardware in Kaduna, ready for in-store collection or standard delivery.
              </p>
            </div>
            <Link href="/shop" style={{ color: 'var(--color-blue)', fontSize: '14px', fontWeight: 700, textDecoration: 'none' }}>
              Browse Catalog →
            </Link>
          </div>

          <div className="product-grid">
            {featuredProducts.map(product => (
              <div key={product.id} className="product-card">
                <div>
                  <ProductCardThumb product={product} />

                  <div className="product-info">
                    <div className="product-brand">{product.brand}</div>
                    <Link href={`/products/${product.slug}`} className="product-title">
                      {product.name}
                    </Link>
                    <div className="product-specs">{product.spec_summary}</div>
                  </div>
                </div>

                <div>
                  <div className="product-badges">
                    {product.stock_badge === 'in_stock' && (
                      <span className="badge badge-in-stock">In Stock</span>
                    )}
                    {product.stock_badge === 'low_stock' && (
                      <span className="badge badge-low-stock">Low Stock</span>
                    )}
                    {product.stock_badge === 'out_of_stock' && (
                      <span className="badge badge-out-of-stock">Out of Stock</span>
                    )}
                  </div>

                  <div className="product-pricing">
                    <span className="price-main">₦{product.price_naira}</span>
                    {product.compare_at_price_naira && (
                      <span className="price-old">₦{product.compare_at_price_naira}</span>
                    )}
                  </div>

                  <div style={{ display: 'flex', gap: '8px' }}>
                    <Link
                      href={`/products/${product.slug}`}
                      className="btn-secondary"
                      style={{ flex: 1, textAlign: 'center', fontSize: '13px' }}
                    >
                      View Details
                    </Link>
                    {product.is_available && (
                      <button
                        type="button"
                        className="btn-accent"
                        style={{ padding: '8px 12px', fontSize: '13px' }}
                        onClick={() => handleAddToCart(product)}
                        title="Add to Cart"
                      >
                        + Cart
                      </button>
                    )}
                  </div>
                </div>
              </div>
            ))}
          </div>
        </section>

        {/* Our Services Section */}
        <section id="services" style={{ marginBottom: '48px' }}>
          <h2 style={{ fontSize: '1.5rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 8px 0' }}>
            Our Technical Services
          </h2>
          <p style={{ margin: '0 0 24px 0', color: 'var(--color-muted)', fontSize: '14px' }}>
            Professional workshop diagnostics, honest technical estimates, and reliable component maintenance.
          </p>

          <div className="services-grid">
            <div className="service-card">
              <h3>🔧 Computer Repairs</h3>
              <p>Hardware diagnostics, screen replacements, motherboard troubleshooting, power issues, and component servicing.</p>
            </div>
            <div className="service-card">
              <h3>💿 Software Installation</h3>
              <p>Operating system setup, driver configuration, office productivity suites, antivirus deployment, and system tune-ups.</p>
            </div>
            <div className="service-card">
              <h3>🛠️ Maintenance & ICT Support</h3>
              <p>Preventative cleaning, thermal repasting, network troubleshooting, and scheduled support for schools and offices.</p>
            </div>
          </div>
        </section>

        {/* Why Choose ASATECHUB */}
        <section style={{ border: '1px solid var(--color-border)', borderRadius: 'var(--radius-lg)', padding: '32px', background: 'var(--color-surface)' }}>
          <h2 style={{ fontSize: '1.25rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 12px 0' }}>
            Why Choose ASATECHUB?
          </h2>
          <p style={{ color: 'var(--color-ink)', lineHeight: 1.6, margin: '0 0 16px 0' }}>
            <b>Integrity • Quality • Professionalism • Customer Satisfaction • Continuous Improvement.</b><br />
            We stand behind every laptop, desktop, printer, and projector we supply. Clear technical specifications, transparent condition reporting, and fair local pricing without surprises.
          </p>
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: '16px', fontSize: '13px', color: 'var(--color-muted)' }}>
            <span>✓ Verified Manual Bank Transfers</span>
            <span>✓ Transparent Status Tracking</span>
            <span>✓ Official Printed Receipts</span>
            <span>✓ Kaduna In-Store Collection</span>
          </div>
        </section>
      </div>
    </StorefrontLayout>
  );
}
