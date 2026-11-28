import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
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
}

interface PaginationLinks {
  url: string | null;
  label: string;
  active: boolean;
}

interface ShopProps {
  categories: CategoryItem[];
  products: {
    data: ProductItem[];
    links: PaginationLinks[];
    total: number;
    current_page: number;
    last_page: number;
  };
  filters: {
    category: string | null;
    search: string;
    sort: string;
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

export default function Shop({ categories, products, filters }: ShopProps) {
  const [searchTerm, setSearchTerm] = useState(filters.search || '');

  const applyFilters = (newCategory?: string | null, newSort?: string, newSearch?: string) => {
    const category = newCategory !== undefined ? newCategory : filters.category;
    const sort = newSort !== undefined ? newSort : filters.sort;
    const search = newSearch !== undefined ? newSearch : searchTerm;

    router.get('/shop', {
      category: category || undefined,
      sort: sort !== 'featured' ? sort : undefined,
      search: search || undefined,
    }, {
      preserveState: true,
      replace: true,
    });
  };

  const handleSearchSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    applyFilters(undefined, undefined, searchTerm);
  };

  const handleAddToCart = (product: ProductItem) => {
    addToLocalCart(product, 1);
    window.dispatchEvent(new Event('asatechub:open-cart-drawer'));
  };

  return (
    <StorefrontLayout>
      <Head title="Shop Computer Products & ICT Equipment — ASATECHUB" />

      <div className="storefront-container">
        {/* Page Header */}
        <div style={{ marginBottom: '24px' }}>
          <h1 style={{ fontSize: '1.75rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 8px 0' }}>
            Product Catalog
          </h1>
          <p style={{ color: 'var(--color-muted)', fontSize: '14px', margin: 0 }}>
            Quality laptops, desktops, printers, projectors, and ICT accessories available in Kaduna State.
          </p>
        </div>

        {/* Filter & Search Bar */}
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(240px, 100%), 1fr))', gap: '16px', marginBottom: '20px' }}>
          <form onSubmit={handleSearchSubmit} style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', minWidth: 0 }}>
            <input
              type="text"
              placeholder="Search by model, brand, or specs..."
              value={searchTerm}
              onChange={e => setSearchTerm(e.target.value)}
              style={{ minHeight: 'var(--touch-target-min)', minWidth: 0, flexBasis: '160px', padding: '8px 14px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', flexGrow: 1, boxSizing: 'border-box' }}
            />
            <button type="submit" className="btn-primary" style={{ minHeight: 'var(--touch-target-min)' }}>
              Search
            </button>
          </form>

          <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'flex-end', gap: '12px' }}>
            <label htmlFor="sort-select" style={{ fontSize: '13px', fontWeight: 700, margin: 0, whiteSpace: 'nowrap' }}>
              Sort By:
            </label>
            <select
              id="sort-select"
              value={filters.sort || 'featured'}
              onChange={e => applyFilters(undefined, e.target.value, undefined)}
              style={{ minHeight: 'var(--touch-target-min)', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', width: 'auto', minWidth: '160px', maxWidth: '100%' }}
            >
              <option value="featured">Featured / Default</option>
              <option value="price_low">Price: Low to High</option>
              <option value="price_high">Price: High to Low</option>
              <option value="newest">Newest Added</option>
            </select>
          </div>
        </div>

        {/* Category Filter Pills */}
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', marginBottom: '28px' }}>
          <button
            type="button"
            className={filters.category === null || filters.category === '' ? 'btn-primary' : 'btn-secondary'}
            style={{ borderRadius: '999px', padding: '6px 14px', minHeight: 'var(--touch-target-min)', fontSize: '13px' }}
            onClick={() => applyFilters(null, undefined, undefined)}
          >
            All Products
          </button>
          {categories.map(cat => (
            <button
              key={cat.id}
              type="button"
              className={filters.category === cat.slug ? 'btn-primary' : 'btn-secondary'}
              style={{ borderRadius: '999px', padding: '6px 14px', minHeight: 'var(--touch-target-min)', fontSize: '13px' }}
              onClick={() => applyFilters(cat.slug, undefined, undefined)}
            >
              {CATEGORY_ICONS[cat.slug] ?? '📦'} {cat.name}
            </button>
          ))}
        </div>

        {/* Products Grid */}
        {products.data.length === 0 ? (
          <div style={{ textAlign: 'center', padding: '48px 20px', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-lg)', background: 'var(--color-surface)', maxWidth: '100%', boxSizing: 'border-box' }}>
            <h2 style={{ fontSize: '1.25rem', color: 'var(--color-navy)', margin: '0 0 8px 0', overflowWrap: 'anywhere' }}>
              {filters.search
                ? `No products found matching "${filters.search}"`
                : 'No products found'}
            </h2>
            <p style={{ color: 'var(--color-muted)', fontSize: '14px', margin: '0 0 20px 0', maxWidth: '520px', marginInline: 'auto' }}>
              Check your spelling, try a broader keyword, or browse our main product categories below.
            </p>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: '10px', justifyContent: 'center', marginBottom: categories.length > 0 ? '20px' : '0' }}>
              <button
                type="button"
                className="btn-accent"
                style={{ minHeight: 'var(--touch-target-min)' }}
                onClick={() => {
                  setSearchTerm('');
                  applyFilters(null, 'featured', '');
                }}
              >
                Clear All Filters
              </button>
              <Link
                href="/shop"
                className="btn-outline"
                style={{ minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center', padding: '0 16px' }}
              >
                Browse Full Catalog
              </Link>
            </div>
            {categories.length > 0 && (
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', justifyContent: 'center' }}>
                {categories.map(cat => (
                  <Link
                    key={cat.id}
                    href={`/shop?category=${encodeURIComponent(cat.slug)}`}
                    className="btn-outline"
                    style={{
                      minHeight: 'var(--touch-target-min)',
                      display: 'inline-flex',
                      alignItems: 'center',
                      padding: '0 14px',
                      fontSize: '13px',
                    }}
                  >
                    {cat.name}
                  </Link>
                ))}
              </div>
            )}
          </div>
        ) : (
          <div>
            <div className="product-grid">
              {products.data.map(product => (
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

            {/* Pagination */}
            {products.last_page > 1 && (
              <div style={{ display: 'flex', justifyContent: 'center', gap: '6px', marginTop: '32px' }}>
                {products.links.map((link, idx) => (
                  link.url ? (
                    <Link
                      key={idx}
                      href={link.url}
                      className={link.active ? 'btn-primary' : 'btn-secondary'}
                      style={{ padding: '6px 12px', minHeight: '36px', fontSize: '13px' }}
                      dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                  ) : (
                    <span
                      key={idx}
                      className="btn-secondary"
                      style={{ opacity: 0.5, padding: '6px 12px', minHeight: '36px', fontSize: '13px', cursor: 'not-allowed' }}
                      dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                  )
                ))}
              </div>
            )}
          </div>
        )}
      </div>
    </StorefrontLayout>
  );
}
