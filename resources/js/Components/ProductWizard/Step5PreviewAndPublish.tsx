import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { ProductPhoto } from './Step2Photographs';

interface ProductPreviewData {
    id: number;
    name: string;
    slug: string;
    sku: string;
    brand: string;
    model: string;
    condition: string;
    spec_summary: string;
    specifications: Record<string, string>;
    short_description: string;
    full_description: string;
    warranty_note: string;
    delivery_note: string;
    bin_location: string;
    base_price_kobo: number;
    base_price_formatted: string;
    compare_at_price_formatted: string | null;
    category: {
        id: number;
        name: string;
        slug: string;
    } | null;
    is_published: boolean;
    is_draft: boolean;
    is_archived: boolean;
}

interface PublicationChecklist {
    has_name: boolean;
    has_category: boolean;
    has_brand_model: boolean;
    has_condition: boolean;
    has_spec_summary: boolean;
    has_sku: boolean;
    has_photos: boolean;
    has_primary_photo: boolean;
    all_photos_have_alt: boolean;
    has_selling_price: boolean;
    has_inventory: boolean;
}

interface Step5PreviewAndPublishProps {
    product: ProductPreviewData;
    photos: ProductPhoto[];
    checklist: PublicationChecklist;
    isReadyToPublish: boolean;
    canManageCosts: boolean; // Owner check
    userRole: string;
}

export default function Step5PreviewAndPublish({
    product,
    photos,
    checklist,
    isReadyToPublish,
    canManageCosts,
    userRole,
}: Step5PreviewAndPublishProps) {
    const [submitting, setSubmitting] = useState(false);
    const isOwner = canManageCosts || userRole === 'owner';
    const primaryPhoto = photos.find((p) => p.is_primary) || photos[0];

    const checklistItems = [
        { label: 'Product Name / Title Provided', pass: checklist.has_name, fixStep: 1 },
        { label: 'Canonical Category Selected (6 Approved)', pass: checklist.has_category, fixStep: 1 },
        { label: 'Brand & Model Defined', pass: checklist.has_brand_model, fixStep: 1 },
        { label: 'Product Condition Specified', pass: checklist.has_condition, fixStep: 1 },
        { label: 'Specification Summary Headline Provided', pass: checklist.has_spec_summary, fixStep: 1 },
        { label: 'Unique SKU Assigned', pass: checklist.has_sku, fixStep: 1 },
        { label: 'At Least 1 Photograph Uploaded (DEC-P2-10)', pass: checklist.has_photos, fixStep: 2 },
        { label: 'Primary Photograph Designated', pass: checklist.has_primary_photo, fixStep: 2 },
        { label: 'All Photos Have Descriptive Alt Text', pass: checklist.all_photos_have_alt, fixStep: 2 },
        { label: 'Customer Selling Price Set (> ₦0)', pass: checklist.has_selling_price, fixStep: 4 },
        { label: 'Inventory Tracking Initialized', pass: checklist.has_inventory, fixStep: 4 },
    ];

    const handlePublish = () => {
        if (!isReadyToPublish || !isOwner) return;
        setSubmitting(true);
        router.post(`/admin/products/${product.slug}/publish`, {}, {
            onFinish: () => setSubmitting(false),
        });
    };

    const handleUnpublish = () => {
        if (!isOwner) return;
        if (!confirm('Unpublish this product? It will no longer be visible on the customer storefront.')) return;
        setSubmitting(true);
        router.post(`/admin/products/${product.slug}/unpublish`, {}, {
            onFinish: () => setSubmitting(false),
        });
    };

    const handleArchive = () => {
        if (!isOwner) return;
        if (!confirm('Archive this product? Historical order and inventory records will be preserved.')) return;
        setSubmitting(true);
        router.post(`/admin/products/${product.slug}/archive`, {}, {
            onFinish: () => setSubmitting(false),
        });
    };

    const handleDuplicate = () => {
        if (!confirm('Duplicate this product as a new draft?')) return;
        setSubmitting(true);
        router.post(`/admin/products/${product.slug}/duplicate`, {}, {
            onFinish: () => setSubmitting(false),
        });
    };

    const handleDelete = () => {
        if (!isOwner) return;
        if (!confirm(`Permanently delete '${product.name}'? This cannot be undone and is only permitted if no order or stock history exists.`)) return;
        setSubmitting(true);
        router.delete(`/admin/products/${product.slug}`, {
            onFinish: () => setSubmitting(false),
        });
    };

    return (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-6)' }}>
            {/* Header Status Card */}
            <div
                style={{
                    backgroundColor: 'var(--color-surface)',
                    border: '1px solid var(--color-border)',
                    borderRadius: 'var(--radius-md)',
                    padding: 'var(--space-6)',
                }}
            >
                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: 'var(--space-2)' }}>
                    <div>
                        <h3
                            style={{
                                fontSize: 'var(--font-size-lg)',
                                fontWeight: 700,
                                color: 'var(--color-navy)',
                                marginBottom: 'var(--space-1)',
                            }}
                        >
                            Step 5: Storefront Preview & Publication Checklist
                        </h3>
                        <p style={{ fontSize: 'var(--font-size-sm)', color: 'var(--color-muted)', margin: 0 }}>
                            Review how this product appears to customers and verify all launch checklist criteria before publication.
                        </p>
                    </div>

                    <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                        {product.is_published && (
                            <span style={{ padding: '4px 10px', borderRadius: 'var(--radius-sm)', backgroundColor: '#DCFCE7', color: '#15803D', fontWeight: 700, fontSize: 'var(--font-size-xs)' }}>
                                ● PUBLISHED STOREFRONT
                            </span>
                        )}
                        {product.is_draft && (
                            <span style={{ padding: '4px 10px', borderRadius: 'var(--radius-sm)', backgroundColor: '#FEF3C7', color: '#92400E', fontWeight: 700, fontSize: 'var(--font-size-xs)' }}>
                                ● DRAFT STATUS
                            </span>
                        )}
                        {product.is_archived && (
                            <span style={{ padding: '4px 10px', borderRadius: 'var(--radius-sm)', backgroundColor: '#F1F5F9', color: '#64748B', fontWeight: 700, fontSize: 'var(--font-size-xs)' }}>
                                ● ARCHIVED
                            </span>
                        )}
                    </div>
                </div>
            </div>

            {/* Split Screen: Left = Storefront Card Preview, Right = Checklist & Actions */}
            <div
                style={{
                    display: 'grid',
                    gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 280px), 1fr))',
                    gap: 'var(--space-6)',
                    alignItems: 'start',
                }}
            >
                {/* Left: Customer Storefront Card Preview */}
                <div
                    style={{
                        backgroundColor: 'var(--color-surface)',
                        border: '1px solid var(--color-border)',
                        borderRadius: 'var(--radius-md)',
                        padding: 'var(--space-5)',
                    }}
                >
                    <span style={{ fontSize: '11px', fontWeight: 700, color: 'var(--color-muted)', textTransform: 'uppercase', display: 'block', marginBottom: 'var(--space-3)' }}>
                        Live Customer Storefront Preview (1200px Constrained)
                    </span>

                    <div
                        style={{
                            border: '1px solid var(--color-border)',
                            borderRadius: 'var(--radius-md)',
                            overflow: 'hidden',
                            backgroundColor: 'var(--color-surface)',
                            boxShadow: '0 4px 12px rgba(0,0,0,0.06)',
                            maxWidth: '360px',
                            margin: '0 auto',
                        }}
                    >
                        {/* Image Preview */}
                        <div
                            style={{
                                width: '100%',
                                height: '220px',
                                backgroundColor: '#F8FAFC',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'center',
                                position: 'relative',
                                borderBottom: '1px solid var(--color-border)',
                            }}
                        >
                            {primaryPhoto ? (
                                <img
                                    src={primaryPhoto.url}
                                    alt={primaryPhoto.alt_text || product.name}
                                    style={{
                                        maxWidth: '100%',
                                        maxHeight: '100%',
                                        objectFit: 'contain',
                                    }}
                                />
                            ) : (
                                <div style={{ color: 'var(--color-muted)', fontSize: 'var(--font-size-xs)', textAlign: 'center' }}>
                                    📷 No primary photo uploaded
                                </div>
                            )}

                            <span
                                style={{
                                    position: 'absolute',
                                    top: '10px',
                                    left: '10px',
                                    backgroundColor: 'var(--color-navy)',
                                    color: '#FFFFFF',
                                    fontSize: '10px',
                                    fontWeight: 700,
                                    textTransform: 'uppercase',
                                    padding: '2px 6px',
                                    borderRadius: 'var(--radius-sm)',
                                }}
                            >
                                {product.condition.replace('_', ' ')}
                            </span>
                        </div>

                        {/* Details */}
                        <div style={{ padding: 'var(--space-4)' }}>
                            <div style={{ fontSize: '11px', color: 'var(--color-muted)', textTransform: 'uppercase', fontWeight: 600, marginBottom: '2px' }}>
                                {product.category?.name || 'Uncategorized'} • {product.brand}
                            </div>
                            <h4
                                style={{
                                    fontSize: 'var(--font-size-md)',
                                    fontWeight: 700,
                                    color: 'var(--color-ink)',
                                    marginBottom: 'var(--space-2)',
                                    lineHeight: 1.3,
                                }}
                            >
                                {product.name}
                            </h4>
                            <p style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', marginBottom: 'var(--space-3)', lineHeight: 1.4 }}>
                                {product.spec_summary}
                            </p>

                            <div style={{ display: 'flex', alignItems: 'baseline', gap: 'var(--space-2)', marginBottom: 'var(--space-3)' }}>
                                <span style={{ fontSize: 'var(--font-size-lg)', fontWeight: 800, color: 'var(--color-blue)' }}>
                                    {product.base_price_formatted}
                                </span>
                                {product.compare_at_price_formatted && (
                                    <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', textDecoration: 'line-through' }}>
                                        {product.compare_at_price_formatted}
                                    </span>
                                )}
                            </div>

                            <div style={{ borderTop: '1px solid var(--color-border)', paddingTop: 'var(--space-3)', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                                <span style={{ fontSize: '11px', color: 'var(--color-muted)' }}>
                                    SKU: {product.sku || 'N/A'}
                                </span>
                                <span style={{ fontSize: '11px', fontWeight: 600, color: '#15803D' }}>
                                    ● Manual Bank Transfer
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Right: Publication Checklist & Lifecycle Action Center */}
                <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-5)' }}>
                    {/* Checklist Card */}
                    <div
                        style={{
                            backgroundColor: 'var(--color-surface)',
                            border: '1px solid var(--color-border)',
                            borderRadius: 'var(--radius-md)',
                            padding: 'var(--space-5)',
                        }}
                    >
                        <h4 style={{ fontSize: 'var(--font-size-md)', fontWeight: 700, color: 'var(--color-navy)', marginBottom: 'var(--space-3)' }}>
                            Server Publication Checklist
                        </h4>

                        <div style={{ display: 'flex', flexDirection: 'column', gap: 'var(--space-2)' }}>
                            {checklistItems.map((item, idx) => (
                                <div
                                    key={idx}
                                    style={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        justifyContent: 'space-between',
                                        padding: 'var(--space-2)',
                                        borderRadius: 'var(--radius-sm)',
                                        backgroundColor: item.pass ? '#F0FDF4' : '#FEF2F2',
                                        border: item.pass ? '1px solid #DCFCE7' : '1px solid #FEE2E2',
                                        fontSize: 'var(--font-size-xs)',
                                    }}
                                >
                                    <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                                        <span style={{ fontWeight: 800, color: item.pass ? '#15803D' : 'var(--color-danger)' }}>
                                            {item.pass ? '✓' : '✗'}
                                        </span>
                                        <span style={{ color: item.pass ? '#166534' : '#991B1B', fontWeight: item.pass ? 500 : 600 }}>
                                            {item.label}
                                        </span>
                                    </div>
                                    {!item.pass && (
                                        <a
                                            href={`/admin/products/${product.slug}/edit?step=${item.fixStep}`}
                                            style={{
                                                fontSize: '11px',
                                                color: 'var(--color-blue)',
                                                textDecoration: 'underline',
                                                fontWeight: 600,
                                            }}
                                        >
                                            Fix in Step {item.fixStep}
                                        </a>
                                    )}
                                </div>
                            ))}
                        </div>

                        {!isReadyToPublish && (
                            <div
                                style={{
                                    marginTop: 'var(--space-4)',
                                    padding: 'var(--space-3)',
                                    borderRadius: 'var(--radius-sm)',
                                    backgroundColor: '#FFFBEB',
                                    border: '1px solid #FDE68A',
                                    color: '#B45309',
                                    fontSize: 'var(--font-size-xs)',
                                }}
                            >
                                <strong>Publication Blocked:</strong> All checklist items above must pass with ✓ before this product can be published to the customer storefront.
                            </div>
                        )}
                    </div>

                    {/* Lifecycle Action Center */}
                    <div
                        style={{
                            backgroundColor: 'var(--color-surface)',
                            border: '1px solid var(--color-border)',
                            borderRadius: 'var(--radius-md)',
                            padding: 'var(--space-5)',
                            display: 'flex',
                            flexDirection: 'column',
                            gap: 'var(--space-3)',
                        }}
                    >
                        <h4 style={{ fontSize: 'var(--font-size-md)', fontWeight: 700, color: 'var(--color-navy)', margin: 0 }}>
                            Product Lifecycle Actions
                        </h4>

                        {/* Owner Publish Action */}
                        {isOwner ? (
                            !product.is_published ? (
                                <button
                                    type="button"
                                    onClick={handlePublish}
                                    disabled={!isReadyToPublish || submitting}
                                    style={{
                                        padding: 'var(--space-3)',
                                        borderRadius: 'var(--radius-sm)',
                                        border: 'none',
                                        backgroundColor: isReadyToPublish ? 'var(--color-blue)' : 'var(--color-muted)',
                                        color: '#FFFFFF',
                                        fontWeight: 700,
                                        fontSize: 'var(--font-size-sm)',
                                        cursor: isReadyToPublish ? 'pointer' : 'not-allowed',
                                        minHeight: 'var(--touch-target-min)',
                                    }}
                                >
                                    {submitting ? 'Publishing...' : '🚀 Authorize & Publish to Storefront'}
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    onClick={handleUnpublish}
                                    disabled={submitting}
                                    style={{
                                        padding: 'var(--space-3)',
                                        borderRadius: 'var(--radius-sm)',
                                        border: '1px solid #F59E0B',
                                        backgroundColor: '#FEF3C7',
                                        color: '#92400E',
                                        fontWeight: 700,
                                        fontSize: 'var(--font-size-sm)',
                                        cursor: 'pointer',
                                        minHeight: 'var(--touch-target-min)',
                                    }}
                                >
                                    {submitting ? 'Updating...' : '⏸ Unpublish Product (Revert to Draft)'}
                                </button>
                            )
                        ) : (
                            <div
                                style={{
                                    padding: 'var(--space-3)',
                                    borderRadius: 'var(--radius-sm)',
                                    backgroundColor: '#FEF3C7',
                                    border: '1px solid #FDE68A',
                                    color: '#92400E',
                                    fontSize: 'var(--font-size-xs)',
                                }}
                            >
                                🔒 <strong>Owner Authorization Required:</strong> Only the Business Owner can publish products to the live customer storefront.
                            </div>
                        )}

                        {/* Duplicate Action (Owner or Sales) */}
                        <button
                            type="button"
                            onClick={handleDuplicate}
                            disabled={submitting}
                            style={{
                                padding: 'var(--space-2) var(--space-3)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                backgroundColor: 'var(--color-surface)',
                                color: 'var(--color-ink)',
                                fontWeight: 600,
                                fontSize: 'var(--font-size-xs)',
                                cursor: 'pointer',
                                minHeight: 'var(--touch-target-min)',
                            }}
                        >
                            📋 Duplicate as New Draft Product
                        </button>

                        {/* Archive & Delete Actions (Owner Only) */}
                        {isOwner && (
                            <div style={{ display: 'flex', gap: 'var(--space-2)', marginTop: 'var(--space-2)' }}>
                                <button
                                    type="button"
                                    onClick={handleArchive}
                                    disabled={submitting || product.is_archived}
                                    style={{
                                        flex: 1,
                                        padding: 'var(--space-2)',
                                        borderRadius: 'var(--radius-sm)',
                                        border: '1px solid var(--color-border)',
                                        backgroundColor: 'var(--color-surface-alt)',
                                        color: 'var(--color-muted)',
                                        fontSize: 'var(--font-size-xs)',
                                        cursor: product.is_archived ? 'default' : 'pointer',
                                    }}
                                >
                                    {product.is_archived ? 'Already Archived' : 'Archive Product'}
                                </button>

                                <button
                                    type="button"
                                    onClick={handleDelete}
                                    disabled={submitting}
                                    style={{
                                        flex: 1,
                                        padding: 'var(--space-2)',
                                        borderRadius: 'var(--radius-sm)',
                                        border: '1px solid #FCA5A5',
                                        backgroundColor: '#FEF2F2',
                                        color: 'var(--color-danger)',
                                        fontSize: 'var(--font-size-xs)',
                                        cursor: 'pointer',
                                    }}
                                >
                                    Delete Permanently
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}
