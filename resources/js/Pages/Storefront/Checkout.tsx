import React, { useState, useEffect } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import StorefrontLayout, { getLocalCart, saveLocalCart, CartItem } from '../../Layouts/StorefrontLayout';

interface SavedAddressItem {
  id: number;
  label: string;
  full_address: string;
  delivery_phone: string;
  city: string;
  state: string;
  is_default: boolean;
}

interface CheckoutProps {
  bankConfigured: boolean;
  deliveryAvailable: boolean;
  deliveryFeeKobo: number;
  deliveryFeeNaira: string;
  customerDefaults: {
    name: string;
    email: string;
    phone: string;
    delivery_address?: string;
    delivery_phone?: string;
    delivery_city?: string;
    delivery_state?: string;
  };
  savedAddresses?: SavedAddressItem[];
  defaultAddress?: SavedAddressItem | null;
  sessionId: string;
}

function formatSavedAddressText(address: SavedAddressItem | null | undefined): string {
  if (!address) return '';
  return [address.full_address, address.city, address.state]
    .map(part => (part || '').trim())
    .filter(Boolean)
    .join(', ');
}

export default function Checkout({
  bankConfigured,
  deliveryAvailable,
  deliveryFeeKobo,
  deliveryFeeNaira,
  customerDefaults,
  savedAddresses = [],
  defaultAddress = null,
  sessionId,
}: CheckoutProps) {
  const initialDefault = defaultAddress ?? savedAddresses.find(addr => addr.is_default) ?? savedAddresses[0] ?? null;
  const [cart, setCart] = useState<CartItem[]>([]);
  const [customerName, setCustomerName] = useState(customerDefaults.name);
  const [customerEmail, setCustomerEmail] = useState(customerDefaults.email);
  const [customerPhone, setCustomerPhone] = useState(
    initialDefault?.delivery_phone || customerDefaults.delivery_phone || customerDefaults.phone,
  );
  const [fulfilmentType, setFulfilmentType] = useState<'collection' | 'delivery'>('collection');
  const [selectedAddressId, setSelectedAddressId] = useState<string>(
    initialDefault ? String(initialDefault.id) : 'custom',
  );
  const [deliveryAddress, setDeliveryAddress] = useState(
    formatSavedAddressText(initialDefault) || customerDefaults.delivery_address || '',
  );

  const handleSelectFulfilment = (nextMethod: 'collection' | 'delivery') => {
    setFulfilmentType(nextMethod);
    if (nextMethod === 'delivery' && !deliveryAddress.trim()) {
      const targetAddress = savedAddresses.find(addr => String(addr.id) === selectedAddressId) ?? initialDefault;
      const prefilled = formatSavedAddressText(targetAddress) || customerDefaults.delivery_address || '';
      if (prefilled) {
        setDeliveryAddress(prefilled);
      }
      if (targetAddress?.delivery_phone && !customerPhone.trim()) {
        setCustomerPhone(targetAddress.delivery_phone);
      }
    }
  };

  const handleSelectSavedAddress = (addressValue: string) => {
    setSelectedAddressId(addressValue);
    if (addressValue === 'custom') {
      return;
    }
    const chosen = savedAddresses.find(addr => String(addr.id) === addressValue);
    if (chosen) {
      setDeliveryAddress(formatSavedAddressText(chosen));
      if (chosen.delivery_phone) {
        setCustomerPhone(chosen.delivery_phone);
      }
    }
  };
  const [idempotencyKey, setIdempotencyKey] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    setCart(getLocalCart());
    // Generate stable idempotency key for this checkout attempt
    if (!idempotencyKey) {
      setIdempotencyKey(`checkout-${Date.now()}-${Math.random().toString(36).substring(2, 9)}`);
    }
  }, []);

  const subtotalKobo = cart.reduce((acc, item) => acc + item.unit_price_kobo * item.quantity, 0);
  const activeDeliveryFeeKobo = fulfilmentType === 'delivery' ? deliveryFeeKobo : 0;
  const totalAmountKobo = subtotalKobo + activeDeliveryFeeKobo;

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setErrors({});

    if (cart.length === 0) {
      setErrors({ cart: 'Your cart is empty. Please add items before checking out.' });
      return;
    }

    if (!customerName.trim() || !customerEmail.trim() || !customerPhone.trim()) {
      setErrors({ customer: 'Full name, email address, and phone number are required.' });
      return;
    }

    if (fulfilmentType === 'delivery' && !deliveryAddress.trim()) {
      setErrors({ delivery_address: 'Please provide your full delivery address in Kaduna.' });
      return;
    }

    setSubmitting(true);

    const payload = {
      items: cart.map(i => ({ product_id: i.product_id, quantity: i.quantity })),
      customer_name: customerName,
      customer_email: customerEmail,
      customer_phone: customerPhone,
      fulfilment_type: fulfilmentType,
      delivery_address: fulfilmentType === 'delivery' ? deliveryAddress : null,
      idempotency_key: idempotencyKey,
      session_id: sessionId,
    };

    router.post('/checkout', payload, {
      onError: (err) => {
        setErrors(err as Record<string, string>);
        setSubmitting(false);
      },
      onSuccess: () => {
        // Clear local cart on verified checkout success
        saveLocalCart([]);
      },
    });
  };

  return (
    <StorefrontLayout>
      <Head title="Secure Checkout — Manual Bank Transfer — ASATECHUB" />

      <div className="storefront-container">
        <div style={{ marginBottom: '24px' }}>
          <h1 style={{ fontSize: '1.75rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 8px 0' }}>
            Checkout — Manual Bank Transfer
          </h1>
          <p style={{ color: 'var(--color-muted)', fontSize: '14px', margin: 0 }}>
            {customerDefaults.email ? (
              <span>Authenticated as <strong>{customerDefaults.name}</strong> ({customerDefaults.email}). Orders are confirmed upon independent verification of bank transfer.</span>
            ) : (
              <span>Orders are confirmed upon independent verification of funds in ASATECHUB's bank account.</span>
            )}
          </p>
        </div>

        {/* Global Error Banner */}
        {Object.keys(errors).length > 0 && (
          <div className="danger-box" style={{ marginBottom: '20px' }}>
            <h4 style={{ margin: '0 0 6px 0' }}>Please correct the following:</h4>
            <ul style={{ margin: 0, paddingLeft: '20px', fontSize: '14px' }}>
              {Object.entries(errors).map(([k, err]) => (
                <li key={k}>{err}</li>
              ))}
            </ul>
          </div>
        )}

        {/* Missing Bank Settings Guard */}
        {!bankConfigured && (
          <div className="notice-box" style={{ marginBottom: '24px' }}>
            <h3 style={{ margin: '0 0 8px 0', fontSize: '1.1rem' }}>⚠️ Direct Checkout Temporarily Unavailable</h3>
            <p style={{ margin: '0 0 8px 0', fontSize: '14px' }}>
              Official business bank details are currently being verified by management in accordance with launch governance.
              Order placement via direct bank transfer will open once bank setup is verified.
            </p>
            <p style={{ margin: 0, fontSize: '13px', fontWeight: 600 }}>
              For urgent equipment procurement, please contact ASATECHUB directly.
            </p>
          </div>
        )}

        {cart.length === 0 ? (
          <div style={{ textAlign: 'center', padding: '64px 20px', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-lg)', background: 'var(--color-surface)' }}>
            <div style={{ fontSize: '3rem', marginBottom: '16px' }}>🛒</div>
            <h2 style={{ fontSize: '1.25rem', color: 'var(--color-navy)', margin: '0 0 8px 0' }}>
              Your cart is empty
            </h2>
            <p style={{ color: 'var(--color-muted)', fontSize: '14px', margin: '0 0 20px 0' }}>
              Please add equipment from our shop before checking out.
            </p>
            <Link href="/shop" className="btn-primary" style={{ minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center' }}>
              Browse Available Products
            </Link>
          </div>
        ) : (
          <form onSubmit={handleSubmit} style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(320px, 100%), 1fr))', gap: '24px' }}>
            {/* Left Column: Customer & Fulfilment Inputs */}
            <div style={{ background: 'var(--color-surface)', padding: '24px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
              <h2 style={{ fontSize: '1.2rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 16px 0' }}>
                1. Customer Information
              </h2>

              <div style={{ marginBottom: '14px' }}>
                <label htmlFor="customer-name" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                  Full Name / Contact Person *
                </label>
                <input
                  id="customer-name"
                  type="text"
                  placeholder="e.g. Aisha Bello"
                  value={customerName}
                  onChange={e => setCustomerName(e.target.value)}
                  style={{ width: '100%', minHeight: '44px', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                  required
                />
              </div>

              <div style={{ marginBottom: '14px' }}>
                <label htmlFor="customer-email" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                  Email Address (for order tracking & receipts) *
                </label>
                <input
                  id="customer-email"
                  type="email"
                  placeholder="e.g. aisha@example.com"
                  value={customerEmail}
                  onChange={e => setCustomerEmail(e.target.value)}
                  style={{ width: '100%', minHeight: '44px', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                  required
                />
              </div>

              <div style={{ marginBottom: '24px' }}>
                <label htmlFor="customer-phone" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                  Phone / WhatsApp Number *
                </label>
                <input
                  id="customer-phone"
                  type="tel"
                  placeholder="e.g. 08031112222"
                  value={customerPhone}
                  onChange={e => setCustomerPhone(e.target.value)}
                  style={{ width: '100%', minHeight: '44px', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                  required
                />
              </div>

              <h2 style={{ fontSize: '1.2rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 16px 0' }}>
                2. Fulfilment Method
              </h2>

              <div style={{ display: 'flex', flexWrap: 'wrap', gap: '16px', marginBottom: '16px' }}>
                <label style={{ display: 'flex', alignItems: 'center', gap: '8px', cursor: 'pointer', fontSize: '14px', fontWeight: 600, minHeight: 'var(--touch-target-min)' }}>
                  <input
                    type="radio"
                    name="fulfilment_type"
                    value="collection"
                    checked={fulfilmentType === 'collection'}
                    onChange={() => handleSelectFulfilment('collection')}
                  />
                  <span>In-Store Collection — Kaduna (₦0)</span>
                </label>

                {deliveryAvailable ? (
                  <label style={{ display: 'flex', alignItems: 'center', gap: '8px', cursor: 'pointer', fontSize: '14px', fontWeight: 600, minHeight: 'var(--touch-target-min)' }}>
                    <input
                      type="radio"
                      name="fulfilment_type"
                      value="delivery"
                      checked={fulfilmentType === 'delivery'}
                      onChange={() => handleSelectFulfilment('delivery')}
                    />
                    <span>Standard Delivery — Kaduna (₦{deliveryFeeNaira})</span>
                  </label>
                ) : (
                  <span style={{ fontSize: '13px', color: 'var(--color-muted)' }}>
                    (Delivery unconfigured — Collection only)
                  </span>
                )}
              </div>

              {fulfilmentType === 'delivery' && (
                <div style={{ marginBottom: '16px' }}>
                  {savedAddresses.length > 0 && (
                    <div style={{ marginBottom: '12px', padding: '12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', backgroundColor: 'var(--color-surface-alt)' }}>
                      <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'space-between', alignItems: 'center', gap: '8px', marginBottom: '8px' }}>
                        <label htmlFor="saved-address-select" style={{ fontWeight: 700, fontSize: '13px', color: 'var(--color-navy)' }}>
                          Saved Delivery Address
                        </label>
                        <Link href="/customer/addresses" style={{ fontSize: '12px', fontWeight: 700, color: 'var(--color-blue)', minHeight: 'var(--touch-target-min)', display: 'inline-flex', alignItems: 'center' }}>
                          Manage Address Book
                        </Link>
                      </div>
                      <select
                        id="saved-address-select"
                        value={selectedAddressId}
                        onChange={e => handleSelectSavedAddress(e.target.value)}
                        style={{ width: '100%', minHeight: 'var(--touch-target-min)', padding: '8px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', backgroundColor: 'var(--color-surface)' }}
                      >
                        {savedAddresses.map(addr => (
                          <option key={addr.id} value={String(addr.id)}>
                            {addr.label}{addr.is_default ? ' (Default)' : ''} — {addr.full_address}, {addr.city}
                          </option>
                        ))}
                        <option value="custom">Enter a custom delivery address for this order</option>
                      </select>
                    </div>
                  )}

                  <label htmlFor="delivery-address" style={{ display: 'block', fontWeight: 700, fontSize: '13px', marginBottom: '4px' }}>
                    Delivery Street Address in Kaduna State *
                  </label>
                  <textarea
                    id="delivery-address"
                    rows={3}
                    placeholder="Enter street address, building, landmark..."
                    value={deliveryAddress}
                    onChange={e => setDeliveryAddress(e.target.value)}
                    style={{ width: '100%', minHeight: '88px', padding: '10px 12px', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)' }}
                    required={fulfilmentType === 'delivery'}
                  />
                  <p style={{ margin: '6px 0 0 0', fontSize: '12px', color: 'var(--color-muted)' }}>
                    You can edit the delivery street address or phone number for this order without affecting past orders or your saved address book.
                  </p>
                </div>
              )}
            </div>

            {/* Right Column: Order Summary & Place Order */}
            <div style={{ background: 'var(--color-surface)', padding: '24px', borderRadius: 'var(--radius-md)', border: '1px solid var(--color-border)' }}>
              <h2 style={{ fontSize: '1.2rem', fontWeight: 800, color: 'var(--color-navy)', margin: '0 0 16px 0' }}>
                Order Summary
              </h2>

              <div style={{ marginBottom: '20px' }}>
                {cart.map(item => (
                  <div key={item.product_id} style={{ display: 'flex', justifyContent: 'space-between', padding: '8px 0', borderBottom: '1px solid var(--color-border)', fontSize: '14px' }}>
                    <div>
                      <b>{item.name}</b> × {item.quantity}
                    </div>
                    <div>
                      ₦{((item.unit_price_kobo * item.quantity) / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}
                    </div>
                  </div>
                ))}
              </div>

              <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '8px', fontSize: '14px', color: 'var(--color-muted)' }}>
                <span>Subtotal:</span>
                <span>₦{(subtotalKobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}</span>
              </div>

              <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '16px', fontSize: '14px', color: 'var(--color-muted)' }}>
                <span>Fulfilment ({fulfilmentType}):</span>
                <span>₦{(activeDeliveryFeeKobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}</span>
              </div>

              <div style={{ display: 'flex', justifyContent: 'space-between', padding: '16px 0', borderTop: '2px solid var(--color-navy)', marginBottom: '20px', fontSize: '18px', fontWeight: 900, color: 'var(--color-navy)' }}>
                <span>Total to Pay:</span>
                <span>₦{(totalAmountKobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}</span>
              </div>

              <div className="notice-box" style={{ fontSize: '13px', margin: '0 0 20px 0' }}>
                <b>Payment Notice:</b> After placing your order, an official <code>ASH-YYYY-XXXX</code> reference and verified bank transfer instructions will be presented.
                You will have <b>24 hours</b> to transfer funds and submit your transaction reference.
              </div>

              <button
                type="submit"
                className="btn-accent"
                style={{ width: '100%', minHeight: '48px', fontSize: '16px', fontWeight: 800 }}
                disabled={!bankConfigured || submitting}
              >
                {submitting ? 'Reserving Stock & Placing Order...' : 'Place Order & View Bank Details →'}
              </button>
            </div>
          </form>
        )}
      </div>
    </StorefrontLayout>
  );
}
