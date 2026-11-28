import React, { useState, useEffect } from 'react';
import { Link, usePage } from '@inertiajs/react';

export interface CartItem {
  product_id: number;
  name: string;
  brand: string;
  unit_price_kobo: number;
  quantity: number;
  slug: string;
}

interface StorefrontLayoutProps {
  children: React.ReactNode;
  title?: string;
}

export function getLocalCart(): CartItem[] {
  if (typeof window === 'undefined') return [];
  try {
    const raw = localStorage.getItem('asatechub_cart_v1');
    return raw ? JSON.parse(raw) : [];
  } catch {
    return [];
  }
}

export function saveLocalCart(items: CartItem[]): void {
  if (typeof window === 'undefined') return;
  try {
    localStorage.setItem('asatechub_cart_v1', JSON.stringify(items));
    window.dispatchEvent(new Event('asatechub:cart-updated'));
  } catch (e) {
    console.error('Failed to save cart to localStorage', e);
  }
}

export function addToLocalCart(item: { id: number; name: string; brand: string; base_price_kobo: number; slug: string }, qty = 1): void {
  const current = getLocalCart();
  const index = current.findIndex(c => c.product_id === item.id);
  if (index >= 0) {
    current[index].quantity += qty;
  } else {
    current.push({
      product_id: item.id,
      name: item.name,
      brand: item.brand,
      unit_price_kobo: item.base_price_kobo,
      quantity: qty,
      slug: item.slug,
    });
  }
  saveLocalCart(current);
}

export default function StorefrontLayout({ children }: StorefrontLayoutProps) {
  const { flash, auth } = usePage<{
    flash?: { success?: string; error?: string };
    auth?: {
      user?: { id: number; name: string; email: string } | null;
      role_slug?: string;
      is_owner?: boolean;
      is_sales?: boolean;
      is_technician?: boolean;
      is_staff?: boolean;
      is_customer?: boolean;
    };
  }>().props;
  const [cart, setCart] = useState<CartItem[]>([]);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  useEffect(() => {
    setCart(getLocalCart());

    const onCartUpdated = () => setCart(getLocalCart());
    const onOpenDrawer = () => setDrawerOpen(true);

    window.addEventListener('asatechub:cart-updated', onCartUpdated);
    window.addEventListener('asatechub:open-cart-drawer', onOpenDrawer);

    return () => {
      window.removeEventListener('asatechub:cart-updated', onCartUpdated);
      window.removeEventListener('asatechub:open-cart-drawer', onOpenDrawer);
    };
  }, []);

  const totalCartCount = cart.reduce((acc, item) => acc + item.quantity, 0);
  const subtotalKobo = cart.reduce((acc, item) => acc + item.unit_price_kobo * item.quantity, 0);

  const updateQuantity = (productId: number, delta: number) => {
    const updated = cart
      .map(item => {
        if (item.product_id === productId) {
          const newQty = item.quantity + delta;
          return newQty > 0 ? { ...item, quantity: newQty } : null;
        }
        return item;
      })
      .filter((item): item is CartItem => item !== null);

    saveLocalCart(updated);
  };

  const removeItem = (productId: number) => {
    const updated = cart.filter(item => item.product_id !== productId);
    saveLocalCart(updated);
  };

  return (
    <div style={{ minHeight: '100vh', display: 'flex', flexDirection: 'column', backgroundColor: 'var(--color-surface-alt)' }}>
      {/* Main Navigation */}
      <nav className="main-nav" aria-label="Main Navigation">
        <div className="main-nav-container">
          <div className="nav-brand">
            <Link href="/" className="brand-logo-link" aria-label="ASATECHUB Home">
              <picture>
                <source srcSet="/images/brand/asatechub-horizontal-no-tagline.webp" type="image/webp" />
                <img
                  src="/images/brand/asatechub-horizontal-no-tagline.png"
                  alt="ASATECHUB"
                  className="brand-logo-img"
                  width={190}
                  height={36}
                  loading="eager"
                />
              </picture>
            </Link>
          </div>

          <div className="nav-links">
            <Link href="/" className="nav-link">Home</Link>
            <Link href="/shop" className="nav-link">Shop Catalog</Link>
            <Link href="/orders/track" className="nav-link">Track Order</Link>
            {auth?.user ? (
              auth.is_staff ? (
                <>
                  <Link
                    href={
                      auth.is_owner
                        ? '/admin/dashboard'
                        : auth.is_sales
                        ? '/admin/sales/dashboard'
                        : auth.is_technician
                        ? '/admin/technician/jobs'
                        : '/admin/dashboard'
                    }
                    className="nav-link"
                    style={{ color: 'var(--color-blue)', fontWeight: 700 }}
                  >
                    Staff Portal ({auth.role_slug})
                  </Link>
                  <Link href="/logout" className="nav-link" style={{ color: 'var(--color-muted)' }}>
                    Sign Out
                  </Link>
                </>
              ) : (
                <>
                  <Link href="/customer/orders" className="nav-link">My Orders</Link>
                  <Link href="/customer/dashboard" className="nav-link" style={{ color: 'var(--color-blue)', fontWeight: 700 }}>
                    My Account ({auth.user.name.split(' ')[0]})
                  </Link>
                  <Link href="/logout" className="nav-link" style={{ color: 'var(--color-muted)' }}>
                    Sign Out
                  </Link>
                </>
              )
            ) : (
              <>
                <Link href="/login" className="nav-link">Sign In</Link>
                <Link href="/register" className="nav-link" style={{ color: 'var(--color-blue)', fontWeight: 700 }}>
                  Register
                </Link>
              </>
            )}
          </div>

          <div className="nav-actions">
            <button
              type="button"
              className="nav-cart-btn"
              onClick={() => setDrawerOpen(true)}
              aria-label={`View cart with ${totalCartCount} items`}
            >
              <span>🛒 Cart</span>
              {totalCartCount > 0 && <span className="nav-cart-count">{totalCartCount}</span>}
            </button>

            <button
              type="button"
              className="nav-mobile-toggle"
              onClick={() => setMobileMenuOpen(prev => !prev)}
              aria-label={mobileMenuOpen ? "Close navigation menu" : "Open navigation menu"}
              aria-expanded={mobileMenuOpen}
              aria-controls="mobile-nav-menu"
            >
              <span aria-hidden="true">{mobileMenuOpen ? '✕' : '☰'}</span>
            </button>
          </div>
        </div>

        {/* Mobile Navigation Drawer / Dropdown */}
        {mobileMenuOpen && (
          <div id="mobile-nav-menu" className="mobile-nav-drawer" role="navigation" aria-label="Mobile Navigation">
            <Link href="/" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)}>Home</Link>
            <Link href="/shop" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)}>Shop Catalog</Link>
            <Link href="/orders/track" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)}>Track Order</Link>
            {auth?.user ? (
              auth.is_staff ? (
                <>
                  <Link
                    href={
                      auth.is_owner
                        ? '/admin/dashboard'
                        : auth.is_sales
                        ? '/admin/sales/dashboard'
                        : auth.is_technician
                        ? '/admin/technician/jobs'
                        : '/admin/dashboard'
                    }
                    className="mobile-nav-link"
                    onClick={() => setMobileMenuOpen(false)}
                    style={{ color: 'var(--color-blue)', fontWeight: 700 }}
                  >
                    Staff Portal ({auth.role_slug})
                  </Link>
                  <Link href="/logout" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)} style={{ color: 'var(--color-danger)' }}>
                    Sign Out
                  </Link>
                </>
              ) : (
                <>
                  <Link href="/customer/orders" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)}>My Orders</Link>
                  <Link href="/customer/dashboard" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)} style={{ color: 'var(--color-blue)', fontWeight: 700 }}>
                    My Account ({auth.user.name.split(' ')[0]})
                  </Link>
                  <Link href="/logout" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)} style={{ color: 'var(--color-danger)' }}>
                    Sign Out
                  </Link>
                </>
              )
            ) : (
              <>
                <Link href="/login" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)}>Sign In</Link>
                <Link href="/register" className="mobile-nav-link" onClick={() => setMobileMenuOpen(false)} style={{ color: 'var(--color-blue)', fontWeight: 700 }}>
                  Create Customer Account
                </Link>
              </>
            )}
          </div>
        )}
      </nav>

      {/* Flash Messages */}
      <div className="storefront-container" style={{ paddingBottom: 0 }}>
        {flash?.success && (
          <div className="success-box" role="alert">
            <b>Success:</b> {flash.success}
          </div>
        )}
        {flash?.error && (
          <div className="danger-box" role="alert">
            <b>Notice:</b> {flash.error}
          </div>
        )}
      </div>

      {/* Main Content Area */}
      <main style={{ flexGrow: 1 }}>
        {children}
      </main>

      {/* Cart Slide-out Drawer */}
      {drawerOpen && (
        <div className="cart-drawer-backdrop" onClick={() => setDrawerOpen(false)}>
          <div className="cart-drawer" onClick={e => e.stopPropagation()}>
            <div className="cart-drawer-header">
              <h2 style={{ margin: 0, fontSize: '1.25rem', color: 'var(--color-navy)' }}>Your Shopping Cart</h2>
              <button
                type="button"
                className="btn-secondary"
                style={{ padding: '4px 12px', minHeight: 'var(--touch-target-min)' }}
                onClick={() => setDrawerOpen(false)}
              >
                Close
              </button>
            </div>

            <div className="cart-drawer-body">
              {cart.length === 0 ? (
                <div style={{ textAlign: 'center', padding: '40px 20px', color: 'var(--color-muted)' }}>
                  <h3 style={{ margin: '0 0 8px 0', color: 'var(--color-ink)' }}>Your cart is empty</h3>
                  <p style={{ margin: '0 0 16px 0', fontSize: '14px' }}>Explore quality laptops, computers, and accessories.</p>
                  <Link
                    href="/shop"
                    className="btn-primary"
                    style={{ minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center' }}
                    onClick={() => setDrawerOpen(false)}
                  >
                    Start Shopping
                  </Link>
                </div>
              ) : (
                <div>
                  {cart.map(item => (
                    <div key={item.product_id} className="cart-item-row">
                      <div style={{ flexGrow: 1, paddingRight: '12px' }}>
                        <div style={{ fontSize: '11px', textTransform: 'uppercase', color: 'var(--color-muted)', fontWeight: 700 }}>
                          {item.brand}
                        </div>
                        <div style={{ fontWeight: 700, fontSize: '14px', color: 'var(--color-ink)' }}>
                          {item.name}
                        </div>
                        <div style={{ fontWeight: 800, color: 'var(--color-blue)', fontSize: '14px', marginTop: '2px' }}>
                          ₦{(item.unit_price_kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}
                        </div>
                      </div>

                      <div style={{ display: 'flex', alignItems: 'center', gap: '6px' }}>
                        <button
                          type="button"
                          className="btn-secondary"
                          style={{ padding: '2px 8px', minHeight: '32px' }}
                          onClick={() => updateQuantity(item.product_id, -1)}
                          aria-label="Decrease quantity"
                        >
                          −
                        </button>
                        <span style={{ minWidth: '24px', textAlign: 'center', fontWeight: 700 }}>
                          {item.quantity}
                        </span>
                        <button
                          type="button"
                          className="btn-secondary"
                          style={{ padding: '2px 8px', minHeight: '32px' }}
                          onClick={() => updateQuantity(item.product_id, 1)}
                          aria-label="Increase quantity"
                        >
                          +
                        </button>
                        <button
                          type="button"
                          style={{ background: 'none', border: 'none', color: 'var(--color-danger)', cursor: 'pointer', padding: '4px', marginLeft: '6px' }}
                          onClick={() => removeItem(item.product_id)}
                          aria-label="Remove item"
                        >
                          🗑️
                        </button>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>

            {cart.length > 0 && (
              <div className="cart-drawer-footer">
                <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '12px', fontSize: '16px' }}>
                  <span style={{ color: 'var(--color-muted)' }}>Estimated Subtotal:</span>
                  <span style={{ fontWeight: 900, color: 'var(--color-navy)', fontSize: '18px' }}>
                    ₦{(subtotalKobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}
                  </span>
                </div>
                <div style={{ fontSize: '12px', color: 'var(--color-muted)', marginBottom: '16px' }}>
                  Delivery fees are selected and calculated at checkout. Prices are re-verified on server.
                </div>
                <div style={{ display: 'flex', flexDirection: 'column', gap: '8px' }}>
                  <Link
                    href="/checkout"
                    className="btn-accent"
                    style={{ width: '100%', textAlign: 'center' }}
                    onClick={() => setDrawerOpen(false)}
                  >
                    Proceed to Checkout →
                  </Link>
                  <button
                    type="button"
                    className="btn-secondary"
                    style={{ width: '100%' }}
                    onClick={() => setDrawerOpen(false)}
                  >
                    Continue Shopping
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* Footer */}
      <footer className="storefront-footer">
        <div className="storefront-container" style={{ padding: 0 }}>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: '32px', marginBottom: '32px' }}>
            <div>
              <div className="footer-brand-logo-container" style={{ marginBottom: '12px' }}>
                <Link href="/" className="brand-logo-link" aria-label="ASATECHUB Home">
                  <picture>
                    <source srcSet="/images/brand/asatechub-horizontal-no-tagline.webp" type="image/webp" />
                    <img
                      src="/images/brand/asatechub-horizontal-no-tagline.png"
                      alt="ASATECHUB"
                      className="brand-logo-img"
                      width={190}
                      height={36}
                      loading="eager"
                    />
                  </picture>
                </Link>
              </div>
              <p style={{ color: 'var(--color-muted)', fontSize: '14px', lineHeight: 1.5, margin: 0 }}>
                Your Partner for Computer Products and ICT Solutions in Kaduna State, Nigeria. Quality equipment, genuine components, and honest technical service.
              </p>
            </div>

            <div>
              <h4 style={{ color: 'var(--color-navy)', margin: '0 0 12px 0' }}>Shop Categories</h4>
              <ul style={{ listStyle: 'none', padding: 0, margin: 0, display: 'flex', flexDirection: 'column', gap: '2px', fontSize: '14px' }}>
                <li><Link href="/shop?category=laptops" style={{ color: 'var(--color-ink)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}>Laptops</Link></li>
                <li><Link href="/shop?category=desktops" style={{ color: 'var(--color-ink)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}>Desktop Computers</Link></li>
                <li><Link href="/shop?category=projectors" style={{ color: 'var(--color-ink)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}>Projectors</Link></li>
                <li><Link href="/shop?category=printers" style={{ color: 'var(--color-ink)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}>Printers</Link></li>
                <li><Link href="/shop?category=accessories" style={{ color: 'var(--color-ink)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}>Computer Accessories</Link></li>
              </ul>
            </div>

            <div>
              <h4 style={{ color: 'var(--color-navy)', margin: '0 0 12px 0' }}>Customer Service</h4>
              <ul style={{ listStyle: 'none', padding: 0, margin: 0, display: 'flex', flexDirection: 'column', gap: '2px', fontSize: '14px' }}>
                <li><Link href="/orders/track" style={{ color: 'var(--color-ink)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}>Track My Order</Link></li>
                <li><a href="#services" style={{ color: 'var(--color-ink)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', minHeight: 'var(--touch-target-min)', minWidth: 'var(--touch-target-min)' }}>Repair & Maintenance</a></li>
                <li><span style={{ color: 'var(--color-muted)', display: 'inline-flex', alignItems: 'center', minHeight: 'var(--touch-target-min)' }}>Manual Bank Transfer Verification</span></li>
              </ul>
            </div>

            <div>
              <h4 style={{ color: 'var(--color-navy)', margin: '0 0 12px 0' }}>Official Location</h4>
              <p style={{ color: 'var(--color-muted)', fontSize: '14px', lineHeight: 1.5, margin: 0 }}>
                Kaduna State, Nigeria<br />
                Domain: <code>asatechub.com</code>
              </p>
            </div>
          </div>

          <div style={{ borderTop: '1px solid var(--color-border)', paddingTop: '16px', display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', fontSize: '12px', color: 'var(--color-muted)' }}>
            <div>
              © 2026 ASATECHUB. Technology • Reliability • Customer Satisfaction.
            </div>
            <div>
              ASATECHUB v1.0 • Built with Vanilla CSS & React
            </div>
          </div>
        </div>
      </footer>
    </div>
  );
}
