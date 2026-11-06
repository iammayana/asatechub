import React, { useState, useEffect, useRef } from 'react';
import { router } from '@inertiajs/react';

interface ProductOption {
    id: number;
    name: string;
    sku?: string;
}

interface ReceiveStockModalProps {
    isOpen: boolean;
    onClose: () => void;
    products: ProductOption[];
    selectedProductId?: number;
    isOwner: boolean;
}

export default function ReceiveStockModal({
    isOpen,
    onClose,
    products,
    selectedProductId,
    isOwner,
}: ReceiveStockModalProps) {
    const [mode, setMode] = useState<'immediate' | 'pending'>(isOwner ? 'immediate' : 'pending');
    const [productId, setProductId] = useState<number | ''>(selectedProductId || '');
    const [quantity, setQuantity] = useState<string>('1');
    const [supplierName, setSupplierName] = useState<string>('');
    const [deliveryRef, setDeliveryRef] = useState<string>('');
    const [costNaira, setCostNaira] = useState<string>('');
    const [notes, setNotes] = useState<string>('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isSubmitting, setIsSubmitting] = useState<boolean>(false);

    const dialogRef = useRef<HTMLDivElement>(null);
    const firstInputRef = useRef<HTMLSelectElement>(null);

    useEffect(() => {
        if (selectedProductId) {
            setProductId(selectedProductId);
        } else if (products.length > 0 && productId === '') {
            setProductId(products[0].id);
        }
        if (!isOwner) {
            setMode('pending');
        }
        setErrors({});
    }, [isOpen, selectedProductId, products, isOwner]);

    useEffect(() => {
        if (!isOpen) return;

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                onClose();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        setTimeout(() => firstInputRef.current?.focus(), 50);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, onClose]);

    if (!isOpen) return null;

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setErrors({});

        if (!productId) {
            setErrors({ product_id: 'Please select a product.' });
            return;
        }

        const qtyNum = parseInt(quantity, 10);
        if (isNaN(qtyNum) || qtyNum < 1) {
            setErrors({ quantity: 'Quantity must be at least 1 unit.' });
            return;
        }

        setIsSubmitting(true);

        const isImmediate = isOwner && mode === 'immediate';
        const url = isImmediate
            ? '/admin/inventory/restock/immediate'
            : '/admin/inventory/restock/pending';

        const payload: Record<string, any> = {
            product_id: productId,
            quantity: qtyNum,
            supplier_name: supplierName.trim() || undefined,
            delivery_reference: deliveryRef.trim() || undefined,
            notes: notes.trim() || undefined,
        };

        if (isImmediate && costNaira.trim()) {
            payload.supplier_cost_naira = costNaira.trim();
        }

        router.post(url, payload, {
            preserveScroll: true,
            onSuccess: () => {
                setIsSubmitting(false);
                onClose();
            },
            onError: (errs) => {
                setIsSubmitting(false);
                setErrors(errs);
            },
        });
    };

    return (
        <div
            className="modal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="receive-stock-title"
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
                    maxWidth: '560px',
                    maxHeight: '90vh',
                    overflowY: 'auto',
                    padding: 'var(--space-6)',
                }}
            >
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', marginBottom: 'var(--space-4)' }}>
                    <div>
                        <h2 id="receive-stock-title" style={{ fontSize: 'var(--font-size-xl)', fontWeight: 700, color: 'var(--color-ink)', margin: 0 }}>
                            {isOwner && mode === 'immediate' ? 'Receive Immediate Stock' : 'Record Incoming Delivery'}
                        </h2>
                        <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', margin: 'var(--space-1) 0 0 0' }}>
                            {isOwner && mode === 'immediate'
                                ? 'Direct stock reception by Owner: atomically credits on-hand inventory.'
                                : 'Pending Delivery Receipt: logged to queue for Owner review.'}
                        </p>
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

                {isOwner && (
                    <div style={{ display: 'flex', gap: 'var(--space-2)', marginBottom: 'var(--space-4)', borderBottom: '1px solid var(--color-border)', paddingBottom: 'var(--space-3)' }}>
                        <button
                            type="button"
                            onClick={() => setMode('immediate')}
                            className={`btn ${mode === 'immediate' ? 'btn-primary' : 'btn-outline'}`}
                            style={{ flex: 1, minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                        >
                            ⚡ Immediate Stock-In
                        </button>
                        <button
                            type="button"
                            onClick={() => setMode('pending')}
                            className={`btn ${mode === 'pending' ? 'btn-primary' : 'btn-outline'}`}
                            style={{ flex: 1, minHeight: 'var(--touch-target-min)', fontSize: 'var(--font-size-xs)' }}
                        >
                            📥 Pending Delivery Queue
                        </button>
                    </div>
                )}

                {!isOwner && (
                    <div style={{ padding: 'var(--space-3)', backgroundColor: 'var(--status-info-bg, #EFF6FF)', border: '1px solid #BFDBFE', borderRadius: 'var(--radius-sm)', marginBottom: 'var(--space-4)', fontSize: 'var(--font-size-xs)', color: '#1E40AF' }}>
                        <strong>Restock Policy (PO-P2-02):</strong> Deliveries recorded by Sales staff are held in the Restock Queue for Business Owner verification. On-hand inventory will not increase until approved.
                    </div>
                )}

                <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-4)' }}>
                    <div>
                        <label htmlFor="restock-product-id" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                            Product <span style={{ color: 'var(--color-danger)' }}>*</span>
                        </label>
                        <select
                            id="restock-product-id"
                            ref={firstInputRef}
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

                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 'var(--space-3)' }}>
                        <div>
                            <label htmlFor="restock-quantity" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                                Quantity Received (Units) <span style={{ color: 'var(--color-danger)' }}>*</span>
                            </label>
                            <input
                                id="restock-quantity"
                                type="number"
                                min="1"
                                max="100000"
                                value={quantity}
                                onChange={(e) => setQuantity(e.target.value)}
                                className="form-input"
                                style={{ width: '100%', minHeight: 'var(--touch-target-min)' }}
                                required
                            />
                            {errors.quantity && (
                                <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: 'var(--space-1)' }}>{errors.quantity}</p>
                            )}
                        </div>

                        {isOwner && mode === 'immediate' && (
                            <div>
                                <label htmlFor="restock-cost" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                                    Total / Unit Cost (₦) <span style={{ color: 'var(--color-muted)', fontWeight: 400 }}>(Confidential)</span>
                                </label>
                                <input
                                    id="restock-cost"
                                    type="text"
                                    placeholder="e.g. 450,000"
                                    value={costNaira}
                                    onChange={(e) => setCostNaira(e.target.value)}
                                    className="form-input"
                                    style={{ width: '100%', minHeight: 'var(--touch-target-min)' }}
                                />
                                {errors.supplier_cost_naira && (
                                    <p style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: 'var(--space-1)' }}>{errors.supplier_cost_naira}</p>
                                )}
                            </div>
                        )}
                    </div>

                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 'var(--space-3)' }}>
                        <div>
                            <label htmlFor="restock-supplier" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                                Supplier Name
                            </label>
                            <input
                                id="restock-supplier"
                                type="text"
                                placeholder="e.g. TechMart Global Ltd"
                                value={supplierName}
                                onChange={(e) => setSupplierName(e.target.value)}
                                className="form-input"
                                style={{ width: '100%', minHeight: 'var(--touch-target-min)' }}
                            />
                        </div>

                        <div>
                            <label htmlFor="restock-delivery-ref" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                                Delivery Ref / Waybill #
                            </label>
                            <input
                                id="restock-delivery-ref"
                                type="text"
                                placeholder="e.g. WB-84920"
                                value={deliveryRef}
                                onChange={(e) => setDeliveryRef(e.target.value)}
                                className="form-input"
                                style={{ width: '100%', minHeight: 'var(--touch-target-min)' }}
                            />
                        </div>
                    </div>

                    <div>
                        <label htmlFor="restock-notes" style={{ display: 'block', fontSize: 'var(--font-size-xs)', fontWeight: 600, color: 'var(--color-ink)', marginBottom: 'var(--space-1)' }}>
                            Receiving Notes
                        </label>
                        <textarea
                            id="restock-notes"
                            rows={2}
                            placeholder="Optional notes regarding physical package condition or serial batches..."
                            value={notes}
                            onChange={(e) => setNotes(e.target.value)}
                            className="form-input"
                            style={{ width: '100%', resize: 'vertical' }}
                        />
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
                            className="btn btn-primary"
                            disabled={isSubmitting}
                            style={{ minHeight: 'var(--touch-target-min)' }}
                        >
                            {isSubmitting ? 'Recording...' : isOwner && mode === 'immediate' ? 'Credit Inventory Stock' : 'Record Delivery'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
