import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import StorefrontLayout, { addToLocalCart } from '../../Layouts/StorefrontLayout';

interface ProductImageItem {
  id: number;
  image_url: string;
  alt_text: string;
  is_primary: boolean;
  display_order: number;
}

interface ProductDetailProps {
  product: {
    id: number;
    name: string;
    slug: string;
    brand: string;
    category_name: string;
    category_slug: string;
    spec_summary: string;
    specifications: Record<string, string>;
    base_price_kobo: number;
    price_naira: string;
    compare_at_price_naira: string | null;
    stock_badge: 'in_stock' | 'low_stock' | 'out_of_stock';
    is_available: boolean;
    is_featured?: boolean;
    primary_image_url?: string | null;
    primary_image_alt?: string | null;
    images?: ProductImageItem[];
  };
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

export default function ProductDetail({ product }: ProductDetailProps) {
  const [quantity, setQuantity] = useState(1);
  const images = product.images ?? [];
  const primaryIdx = images.findIndex(img => img.is_primary);
  const [selectedIndex, setSelectedIndex] = useState(primaryIdx >= 0 ? primaryIdx : 0);
  const [failedImages, setFailedImages] = useState<Record<number, boolean>>({});

  const handleImageError = (id: number) => {
    setFailedImages(prev => ({ ...prev, [id]: true }));
  };

  const activeImage = images[selectedIndex] ?? null;
  const isCurrentActiveValid = activeImage && !failedImages[activeImage.id];
  const fallbackToPrimary = !isCurrentActiveValid && product.primary_image_url && !failedImages[-1];

  const handleAddToCart = () => {
    addToLocalCart(product, quantity);
    window.dispatchEvent(new Event('asatechub:open-cart-drawer'));
  };

  const handleBuyNow = () => {
    addToLocalCart(product, quantity);
    router.visit('/checkout');
  };

  return (
    <StorefrontLayout>
      <Head title={`${product.name} — ASATECHUB Kaduna`} />

      <div className="storefront-container">
        {/* Navigation Breadcrumb */}
        <div style={{ marginBottom: '20px', fontSize: '14px' }}>
          <Link href="/shop" style={{ color: 'var(--color-blue)', textDecoration: 'none', fontWeight: 600 }}>
            ← Back to Shop Catalog
          </Link>
          <span style={{ margin: '0 8px', color: 'var(--color-muted)' }}>/</span>
          <span style={{ color: 'var(--color-muted)' }}>{product.category_name}</span>
        </div>

        {/* Product Details Layout */}
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: '40px', background: 'var(--color-surface)', padding: 'clamp(20px, 4vw, 36px)', borderRadius: 'var(--radius-lg)', border: '1px solid var(--color-border)' }}>
          {/* Visual Showcase / Gallery */}
          <div className="gallery-container">
            <div className="gallery-main">
              {isCurrentActiveValid ? (
                <img
                  src={activeImage.image_url}
                  alt={activeImage.alt_text || product.name}
                  className="gallery-main-img"
                  onError={() => handleImageError(activeImage.id)}
                />
              ) : fallbackToPrimary ? (
                <img
                  src={product.primary_image_url!}
                  alt={product.primary_image_alt || product.name}
                  className="gallery-main-img"
                  onError={() => handleImageError(-1)}
                />
              ) : (
                <div className="gallery-fallback">
                  <span className="gallery-fallback-icon" aria-hidden="true">
                    {CATEGORY_ICONS[product.category_slug] ?? '💻'}
                  </span>
                  <h3 className="gallery-fallback-title">{product.name}</h3>
                  <p className="gallery-fallback-desc">
                    Tested hardware in Kaduna • Visual preview coming soon
                  </p>
                </div>
              )}
              {product.is_featured && (
                <span className="badge-featured-pill">Featured</span>
              )}
            </div>

            {images.length > 1 && (
              <div className="gallery-thumbnails" role="tablist" aria-label="Product photography thumbnails">
                {images.map((img, idx) => {
                  const isFailed = Boolean(failedImages[img.id]);
                  return (
                    <button
                      key={img.id}
                      type="button"
                      role="tab"
                      aria-selected={idx === selectedIndex}
                      aria-label={`Photo ${idx + 1} of ${images.length}: ${img.alt_text || product.name}`}
                      className={`gallery-thumb-btn ${idx === selectedIndex ? 'active' : ''}`}
                      onClick={() => setSelectedIndex(idx)}
                      onKeyDown={(e) => {
                        if (e.key === 'ArrowRight') {
                          e.preventDefault();
                          setSelectedIndex((idx + 1) % images.length);
                        } else if (e.key === 'ArrowLeft') {
                          e.preventDefault();
                          setSelectedIndex((idx - 1 + images.length) % images.length);
                        }
                      }}
                    >
                      {isFailed ? (
                        <span style={{ fontSize: '1.25rem' }}>{CATEGORY_ICONS[product.category_slug] ?? '📦'}</span>
                      ) : (
                        <img
                          src={img.image_url}
                          alt=""
                          className="gallery-thumb-img"
                          loading="lazy"
                          onError={() => handleImageError(img.id)}
                        />
                      )}
                    </button>
                  );
                })}
              </div>
            )}

            <div style={{ marginTop: '8px', padding: '12px', background: 'var(--color-surface-alt)', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', fontSize: '12px', color: 'var(--color-muted)' }}>
              📍 <b>Pickup in Kaduna:</b> Available for in-store collection or standard dispatch.
            </div>
          </div>

          {/* Product Purchasing Info */}
          <div>
            <div style={{ display: 'flex', alignItems: 'center', gap: '8px', marginBottom: '8px' }}>
              <span style={{ fontSize: '12px', fontWeight: 700, textTransform: 'uppercase', color: 'var(--color-muted)', letterSpacing: '0.5px' }}>
                {product.brand}
              </span>
              <span style={{ color: 'var(--color-border)' }}>•</span>
              {product.stock_badge === 'in_stock' && (
                <span className="badge badge-in-stock">In Stock</span>
              )}
              {product.stock_badge === 'low_stock' && (
                <span className="badge badge-low-stock">Low Stock — Few Units Left</span>
              )}
              {product.stock_badge === 'out_of_stock' && (
                <span className="badge badge-out-of-stock">Currently Out of Stock</span>
              )}
            </div>

            <h1 style={{ fontSize: 'clamp(1.5rem, 3vw, 2rem)', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 12px 0', lineHeight: 1.2 }}>
              {product.name}
            </h1>

            <p style={{ color: 'var(--color-muted)', fontSize: '14px', lineHeight: 1.5, margin: '0 0 20px 0' }}>
              {product.spec_summary}
            </p>

            <div style={{ display: 'flex', alignItems: 'baseline', gap: '12px', marginBottom: '24px' }}>
              <span style={{ fontSize: '2rem', fontWeight: 900, color: 'var(--color-ink)' }}>
                ₦{product.price_naira}
              </span>
              {product.compare_at_price_naira && (
                <span style={{ fontSize: '1.1rem', color: 'var(--color-muted)', textDecoration: 'line-through' }}>
                  ₦{product.compare_at_price_naira}
                </span>
              )}
            </div>

            {/* Purchasing Controls */}
            {product.is_available ? (
              <div style={{ marginBottom: '32px' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: '12px', marginBottom: '16px' }}>
                  <label htmlFor="qty-select" style={{ fontWeight: 700, fontSize: '14px', margin: 0 }}>
                    Quantity:
                  </label>
                  <select
                    id="qty-select"
                    value={quantity}
                    onChange={e => setQuantity(Math.max(1, parseInt(e.target.value, 10)))}
                    style={{ width: '80px', minHeight: '44px', padding: '6px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                  >
                    {[1, 2, 3, 4, 5].map(n => (
                      <option key={n} value={n}>{n}</option>
                    ))}
                  </select>
                </div>

                <div style={{ display: 'flex', flexWrap: 'wrap', gap: '12px' }}>
                  <button
                    type="button"
                    className="btn-accent"
                    style={{ flex: 1, minWidth: '160px' }}
                    onClick={handleAddToCart}
                  >
                    Add to Cart
                  </button>
                  <button
                    type="button"
                    className="btn-primary"
                    style={{ flex: 1, minWidth: '160px' }}
                    onClick={handleBuyNow}
                  >
                    Buy Now — Bank Transfer
                  </button>
                </div>
              </div>
            ) : (
              <div className="danger-box" style={{ marginBottom: '24px' }}>
                <div style={{ marginBottom: '12px' }}>
                  <b>Out of Stock:</b> This item is currently out of stock in our Kaduna inventory. Check similar models in{' '}
                  {product.category_name} or browse our full catalog.
                </div>
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: '10px' }}>
                  {product.category_slug && (
                    <Link
                      href={`/shop?category=${encodeURIComponent(product.category_slug)}`}
                      className="btn-outline"
                      style={{ minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center', padding: '0 14px', fontSize: '13px' }}
                    >
                      Browse Similar {product.category_name}
                    </Link>
                  )}
                  <Link
                    href="/shop"
                    className="btn-outline"
                    style={{ minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center', padding: '0 14px', fontSize: '13px' }}
                  >
                    Browse Full Catalog
                  </Link>
                </div>
              </div>
            )}

            {/* Structured Specifications Table */}
            <div>
              <h3 style={{ fontSize: '1.1rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 12px 0' }}>
                Technical Specifications
              </h3>
              <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: '13px' }}>
                <tbody>
                  {Object.entries(product.specifications).map(([key, val]) => (
                    <tr key={key} style={{ borderBottom: '1px solid var(--color-border)' }}>
                      <th style={{ textAlign: 'left', padding: '10px 8px', color: 'var(--color-muted)', width: '38%', fontWeight: 600 }}>
                        {key}
                      </th>
                      <td style={{ textAlign: 'left', padding: '10px 8px', color: 'var(--color-ink)', fontWeight: 500 }}>
                        {val}
                      </td>
                    </tr>
                  ))}
                  <tr style={{ borderBottom: '1px solid var(--color-border)' }}>
                    <th style={{ textAlign: 'left', padding: '10px 8px', color: 'var(--color-muted)', width: '38%', fontWeight: 600 }}>
                      Payment Method
                    </th>
                    <td style={{ textAlign: 'left', padding: '10px 8px', color: 'var(--color-ink)', fontWeight: 500 }}>
                      Manual Bank Transfer (Verified by staff)
                    </td>
                  </tr>
                  <tr>
                    <th style={{ textAlign: 'left', padding: '10px 8px', color: 'var(--color-muted)', width: '38%', fontWeight: 600 }}>
                      Fulfilment
                    </th>
                    <td style={{ textAlign: 'left', padding: '10px 8px', color: 'var(--color-ink)', fontWeight: 500 }}>
                      Collection in Kaduna / Delivery by area
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </StorefrontLayout>
  );
}
