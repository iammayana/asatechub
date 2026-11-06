import React, { useState, useEffect, useRef } from 'react';
import { router } from '@inertiajs/react';

interface ProductInventoryOption {
    id: number;
    name: string;
    sku?: string;
    on_hand?: number | null;
    reserved?: number | null;
    available?: number | null;
}

interface RecordDamageModalProps {
    isOpen: boolean;
    onClose: () => void;
    products: ProductInventoryOption[];
    selectedProductId?: number;
}

export default function RecordDamageModal({
    isOpen,
    onClose,
    products,
    selectedProductId,
}: RecordDamageModalProps) {
    const [productId, setProductId] = useState<number | ''>(selectedProductId || '');
    const [quantity, setQuantity] = useState<string>('1');
    const [reason, setReason] = useState<string>('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isSubmitting, setIsSubmitting] = useState<boolean>(false);

    const dialogRef = useRef<HTMLDivElement>(null);
    const selectRef = useRef<HTMLSelectElement>(null);

    useEffect(() => {
        if (selectedProductId) {
            setProductId(selectedProductId);
        } else if (products.length > 0 && productId === '') {
            setProductId(products[0].id);
        }
        setErrors({});
        setQuantity('1');
        setReason('');
    }, [isOpen, selectedProductId, products]);

    useEffect(() => {
        if (!isOpen) return;

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                onClose();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        setTimeout(() => selectRef.current?.focus(), 50);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, onClose]);

    if (!isOpen) return null;

    const selectedProduct = products.find((p) => p.id === Number(productId));
    const onHand = selectedProduct?.on_hand ?? 0;
    const reserved = selectedProduct?.reserved ?? 0;
    const available = Math.max(0, onHand - reserved);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setErrors({});

        if (!productId) {
            setErrors({ product_id: 'Please select a product.' });
            return;
        }

        const qtyNum = parseInt(quantity, 10);
        if (isNaN(qtyNum) || qtyNum < 1) {
            setErrors({ quantity: 'Write-off quantity must be at least 1 unit.' });
            return;
        }

        if (qtyNum > available) {
            setErrors({
                quantity: `Cannot write off ${qtyNum} units. Available stock is ${available} (${reserved} units currently reserved for customer orders).`,
            });
            return;
        }

        if (reason.trim().length < 3) {
            setErrors({ reason: 'Please provide a detailed auditable reason note.' });
            return;
        }

        setIsSubmitting(true);

        router.post(
            '/admin/inventory/damage',
            {
                product_id: productId,
                quantity: qtyNum,
                reason: reason.trim(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsSubmitting(false);
                    onClose();
                },
                onError: (errs) => {
                    setIsSubmitting(false);
                    setErrors(errs);
                },
            }
        );
    };

    return (
        <div
            className="modal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="damage-modal-title"
            style={{
                position: 'fixed',
                inset: 0,
                backgroundColor: 'rgba(5, 11, 80, 0.65)',
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                zIndex: 1000,
                padding: 'var(--space-4)',
                backdropFilter: 'blur(2px)',
            }}
        >
            <div
                ref={dialogRef}
                style={{
                    backgroundColor: 'var(--color-surface)',
                    borderRadius: 'var(--radius-md)',
                    border: '1px solid var(--color-border)',
                    boxShadow: 'var(--shadow-xl, 0 20px 25px -5px rgba(0, 0, 0, 0.1))',
                    width: '100%',
                    maxWidth: '520px',
                    maxHeight: '90vh',
                    overflowY: 'auto',
                    padding: 'var(--space-6)',
                }}
            >
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: 'var(--space-4)' }}>
                    <div>
                        <div style={{ display: 'inline-flex', alignItems: 'center', gap: '6px', color: 'var(--color-danger)', fontWeight: 700, fontSize: 'var(--font-size-xs)', textTransform: 'uppercase', marginBottom: '4px' }}>
                            <span>⚠️</span> Owner Stock Adjustment
                        </div>
                        <h2 id="damage-modal-title" style={{ fontSize: 'var(--font-size-xl)', fontWeight: 700, color: 'var(--color-ink)', margin: 0 }}>
                            Record Damage / Loss Write-Off
                        </h2>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="btn btn-outline"
                        style={{ minHeight: '36px', minWidth: '36px', padding: '0 8px' }}
                        aria-label="Close dialog"
                    >
                        ✕
                    </button>
                </div>

                <div style={{ padding: 'var(--space-3)', backgroundColor: '#FEF2F2', border: '1px solid #FECACA', borderRadius: 'var(--radius-sm)', marginBottom: 'var(--space-4)', fontSize: 'var(--font-size-xs)', color: '#991B1B' }}>
                    <strong>Financial Invariant:</strong> Write-offs directly reduce physical on-hand stock and cannot breach active customer order reservations. An immutable audit record is logged.
                </div>

                <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-4)' }}>
                    <div>
                        <label htmlFor="damage-product-id" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                            Product <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <select
                            id="damage-product-id"
                            ref={selectRef}
                            value={productId}
                            onChange={(e) => setProductId(Number(e.target.value))}
                            className="form-input"
                            style={{ width: '100%', minHeight: 'var(--touch-target-min)' }}
                            required
                        >
                            <option value="">— Select Catalog Product —</option>
                            {products.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name} {p.sku ? `(${p.sku})` : ''}
                                </option>
                            ))}
                        </select>
                        {errors.product_id && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: 'var(--space-1)' }}>{errors.product_id}</p>
                        )}
                    </div>

                    {selectedProduct && (
                        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(3, 1fr)', gap: 'var(--space-2)', padding: 'var(--space-3)', backgroundColor: 'var(--color-surface-alt)', borderRadius: 'var(--radius-sm)', border: '1px solid var(--color-border)', textAlign: 'center' }}>
                            <div>
                                <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', display: 'block' }}>On-Hand</span>
                                <strong style={{ fontSize: 'var(--font-size-lg)', color: 'var(--color-ink)' }}>{onHand}</strong>
                            </div>
                            <div>
                                <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', display: 'block' }}>Reserved</span>
                                <strong style={{ fontSize: 'var(--font-size-lg)', color: 'var(--color-warning)' }}>{reserved}</strong>
                            </div>
                            <div>
                                <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', display: 'block' }}>Available</span>
                                <strong style={{ fontSize: 'var(--font-size-lg)', color: available > 0 ? 'var(--color-success)' : 'var(--color-danger)' }}>{available}</strong>
                            </div>
                        </div>
                    )}

                    <div>
                        <label htmlFor="damage-quantity" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                            Quantity to Write Off (Units) <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <input
                            id="damage-quantity"
                            type="number"
                            min="1"
                            max={available > 0 ? available : 1}
                            value={quantity}
                            onChange={(e) => setQuantity(e.target.value)}
                            disabled={available <= 0}
                            className="form-input"
                            style={{ width: '100%', minHeight: 'var(--touch-target-min)' }}
                            required
                        />
                        {available <= 0 && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: 'var(--space-1)' }}>
                                Zero available stock for write-off (all on-hand units are reserved or stock is 0).
                            </p>
                        )}
                        {errors.quantity && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: 'var(--space-1)' }}>{errors.quantity}</p>
                        )}
                    </div>

                    <div>
                        <label htmlFor="damage-reason" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                            Auditable Reason / Cause <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <textarea
                            id="damage-reason"
                            rows={3}
                            placeholder="e.g. Unrepairable cracked display during workshop bench testing. Scrapped for components."
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            className="form-input"
                            style={{ width: '100%', resize: 'vertical' }}
                            required
                        />
                        {errors.reason && (
                            <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: 'var(--space-1)' }}>{errors.reason}</p>
                        )}
                    </div>

                    <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 'var(--space-3)', marginTop: 'var(--space-2)' }}>
                        <button
                            type="button"
                            onClick={onClose}
                            className="btn btn-outline"
                            disabled={isSubmitting}
                            style={{ minHeight: 'var(--touch-target-min)' }}
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            className="btn btn-danger"
                            disabled={isSubmitting || available <= 0}
                            style={{ minHeight: 'var(--touch-target-min)', backgroundColor: 'var(--color-danger)', color: '#fff' }}
                        >
                            {isSubmitting ? 'Writing Off...' : 'Confirm Damage Write-Off'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
