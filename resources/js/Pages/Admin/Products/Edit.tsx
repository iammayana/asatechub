import React, { useState } from 'react';
import { Head, Link, useForm, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import WizardStepBar from '@/Components/ProductWizard/WizardStepBar';
import Step1BasicInfo from '@/Components/ProductWizard/Step1BasicInfo';
import Step2Photographs, { ProductPhoto } from '@/Components/ProductWizard/Step2Photographs';
import Step3SpecsAndNotes from '@/Components/ProductWizard/Step3SpecsAndNotes';
import Step4PricingAndStock from '@/Components/ProductWizard/Step4PricingAndStock';
import Step5PreviewAndPublish from '@/Components/ProductWizard/Step5PreviewAndPublish';

interface CategoryOption {
    id: number;
    name: string;
    slug: string;
}

interface ConditionOption {
    value: string;
    label: string;
}

interface StockStats {
    has_inventory: boolean;
    on_hand: number;
    reserved: number;
    available: number;
    threshold: number;
    status: string;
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

interface EditProps {
    product: {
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
        compare_at_price_kobo: number | null;
        compare_at_price_formatted: string | null;
        cost_price_kobo?: number | null;
        cost_price_formatted?: string | null;
        margin_percent?: number | null;
        category_id: number | null;
        category: {
            id: number;
            name: string;
            slug: string;
        } | null;
        is_published: boolean;
        is_draft: boolean;
        is_archived: boolean;
        created_at: string;
        updated_at: string;
    };
    images: ProductPhoto[];
    stock: StockStats;
    checklist: PublicationChecklist;
    isReadyToPublish: boolean;
    categories: CategoryOption[];
    conditions: ConditionOption[];
    canManageCosts: boolean;
    userRole: string;
    step: number;
}

export default function Edit({
    product,
    images,
    stock,
    checklist,
    isReadyToPublish,
    categories,
    conditions,
    canManageCosts,
    userRole,
    step: initialStep,
}: EditProps) {
    const [currentStep, setCurrentStep] = useState(initialStep || 1);

    const { data, setData, put, processing, errors, isDirty, transform } = useForm({
        name: product.name,
        category_id: product.category_id ?? (categories.length > 0 ? categories[0].id : ''),
        sku: product.sku || '',
        brand: product.brand,
        model: product.model,
        condition: product.condition,
        spec_summary: product.spec_summary,
        specifications: product.specifications || {},
        short_description: product.short_description || '',
        full_description: product.full_description || '',
        warranty_note: product.warranty_note || '',
        delivery_note: product.delivery_note || '',
        bin_location: product.bin_location || '',
        base_price_kobo: product.base_price_kobo,
        compare_at_price_kobo: product.compare_at_price_kobo,
        cost_price_kobo: product.cost_price_kobo ?? null,
        low_stock_threshold: stock.threshold,
        step: currentStep,
        _next_step: currentStep,
    });

    const handleStepJump = (targetStep: number) => {
        if (targetStep === currentStep) return;

        // Warn user before navigating if form contains unpersisted changes
        if (isDirty) {
            const confirmed = window.confirm(
                'You have unsaved changes on this step. Navigating away without saving will discard your changes. Click OK to discard and switch steps, or Cancel to stay and click "Save Draft".'
            );
            if (!confirmed) {
                return;
            }
        }

        setCurrentStep(targetStep);
        router.get(`/admin/products/${product.slug}/edit?step=${targetStep}`, {}, {
            preserveState: false,
            preserveScroll: true,
        });
    };

    const handleSaveCurrentStep = (e: React.FormEvent, nextStep?: number) => {
        e.preventDefault();
        const targetNext = nextStep ?? currentStep;
        transform((formValues) => ({
            ...formValues,
            step: currentStep,
            _next_step: targetNext,
        }));

        put(`/admin/products/${product.slug}`, {
            preserveScroll: true,
            onSuccess: () => {
                if (nextStep && nextStep !== currentStep) {
                    setCurrentStep(nextStep);
                }
            },
        });
    };

    return (
        <AdminLayout title={`Product: ${product.name}`}>
            <Head title={`Edit ${product.name} — ASATECHUB Admin`} />

            <AdminPageHeader
                title={product.name}
                subtitle={`SKU: ${product.sku || 'N/A'} • Category: ${product.category?.name || 'Uncategorized'} • Condition: ${product.condition.replace('_', ' ')}`}
                breadcrumbs={[
                    { label: 'Products', href: '/admin/products' },
                    { label: product.name },
                ]}
                actions={
                    <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                        <Link
                            href="/admin/products"
                            style={{
                                display: 'inline-flex',
                                alignItems: 'center',
                                gap: 'var(--space-1)',
                                padding: 'var(--space-2) var(--space-4)',
                                borderRadius: 'var(--radius-sm)',
                                border: '1px solid var(--color-border)',
                                backgroundColor: 'var(--color-surface)',
                                color: 'var(--color-ink)',
                                fontSize: 'var(--font-size-xs)',
                                fontWeight: 600,
                                textDecoration: 'none',
                            }}
                        >
                            ← All Products
                        </Link>
                    </div>
                }
            />

            {/* 5-Step Wizard Progress Bar */}
            <WizardStepBar
                currentStep={currentStep}
                canNavigate={true}
                onStepClick={handleStepJump}
            />

            {/* Step Components */}
            <div>
                {currentStep === 1 && (
                    <form onSubmit={(e) => handleSaveCurrentStep(e, 2)}>
                        <Step1BasicInfo
                            data={data}
                            setData={setData}
                            errors={errors}
                            categories={categories}
                            conditions={conditions}
                        />
                        <div
                            style={{
                                marginTop: 'var(--space-6)',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'space-between',
                                flexWrap: 'wrap',
                                gap: 'var(--space-3)',
                                padding: 'var(--space-4) 0',
                                borderTop: '1px solid var(--color-border)',
                            }}
                        >
                            <button
                                type="button"
                                onClick={(e) => handleSaveCurrentStep(e, currentStep)}
                                disabled={processing}
                                style={{
                                    padding: 'var(--space-2) var(--space-4)',
                                    borderRadius: 'var(--radius-sm)',
                                    border: '1px solid var(--color-border)',
                                    backgroundColor: 'var(--color-surface)',
                                    color: 'var(--color-ink)',
                                    fontSize: 'var(--font-size-sm)',
                                    cursor: 'pointer',
                                }}
                            >
                                {processing ? 'Saving...' : 'Save Draft'}
                            </button>

                            <button
                                type="submit"
                                disabled={processing}
                                style={{
                                    padding: 'var(--space-2) var(--space-6)',
                                    backgroundColor: 'var(--color-blue)',
                                    color: '#FFFFFF',
                                    borderRadius: 'var(--radius-sm)',
                                    border: 'none',
                                    fontWeight: 700,
                                    fontSize: 'var(--font-size-sm)',
                                    cursor: 'pointer',
                                    minHeight: 'var(--touch-target-min)',
                                }}
                            >
                                Save & Proceed to Step 2 (Photos) →
                            </button>
                        </div>
                    </form>
                )}

                {currentStep === 2 && (
                    <div>
                        <Step2Photographs
                            productSlug={product.slug}
                            photos={images}
                            errors={errors}
                        />
                        <div
                            style={{
                                marginTop: 'var(--space-6)',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'space-between',
                                flexWrap: 'wrap',
                                gap: 'var(--space-3)',
                                padding: 'var(--space-4) 0',
                                borderTop: '1px solid var(--color-border)',
                            }}
                        >
                            <button
                                type="button"
                                onClick={() => handleStepJump(1)}
                                style={{
                                    padding: 'var(--space-2) var(--space-4)',
                                    borderRadius: 'var(--radius-sm)',
                                    border: '1px solid var(--color-border)',
                                    backgroundColor: 'var(--color-surface)',
                                    color: 'var(--color-ink)',
                                    fontSize: 'var(--font-size-sm)',
                                    cursor: 'pointer',
                                }}
                            >
                                ← Back to Step 1
                            </button>

                            <button
                                type="button"
                                onClick={() => handleStepJump(3)}
                                style={{
                                    padding: 'var(--space-2) var(--space-6)',
                                    backgroundColor: 'var(--color-blue)',
                                    color: '#FFFFFF',
                                    borderRadius: 'var(--radius-sm)',
                                    border: 'none',
                                    fontWeight: 700,
                                    fontSize: 'var(--font-size-sm)',
                                    cursor: 'pointer',
                                    minHeight: 'var(--touch-target-min)',
                                }}
                            >
                                Proceed to Step 3 (Specs & Notes) →
                            </button>
                        </div>
                    </div>
                )}

                {currentStep === 3 && (
                    <form onSubmit={(e) => handleSaveCurrentStep(e, 4)}>
                        <Step3SpecsAndNotes
                            data={data}
                            setData={setData}
                            errors={errors}
                        />
                        <div
                            style={{
                                marginTop: 'var(--space-6)',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'space-between',
                                flexWrap: 'wrap',
                                gap: 'var(--space-3)',
                                padding: 'var(--space-4) 0',
                                borderTop: '1px solid var(--color-border)',
                            }}
                        >
                            <button
                                type="button"
                                onClick={() => handleStepJump(2)}
                                style={{
                                    padding: 'var(--space-2) var(--space-4)',
                                    borderRadius: 'var(--radius-sm)',
                                    border: '1px solid var(--color-border)',
                                    backgroundColor: 'var(--color-surface)',
                                    color: 'var(--color-ink)',
                                    fontSize: 'var(--font-size-sm)',
                                    cursor: 'pointer',
                                }}
                            >
                                ← Back to Step 2
                            </button>

                            <div style={{ display: 'flex', gap: 'var(--space-3)' }}>
                                <button
                                    type="button"
                                    onClick={(e) => handleSaveCurrentStep(e, currentStep)}
                                    disabled={processing}
                                    style={{
                                        padding: 'var(--space-2) var(--space-4)',
                                        borderRadius: 'var(--radius-sm)',
                                        border: '1px solid var(--color-border)',
                                        backgroundColor: 'var(--color-surface)',
                                        color: 'var(--color-ink)',
                                        fontSize: 'var(--font-size-sm)',
                                        cursor: 'pointer',
                                    }}
                                >
                                    {processing ? 'Saving...' : 'Save Draft'}
                                </button>

                                <button
                                    type="submit"
                                    disabled={processing}
                                    style={{
                                        padding: 'var(--space-2) var(--space-6)',
                                        backgroundColor: 'var(--color-blue)',
                                        color: '#FFFFFF',
                                        borderRadius: 'var(--radius-sm)',
                                        border: 'none',
                                        fontWeight: 700,
                                        fontSize: 'var(--font-size-sm)',
                                        cursor: 'pointer',
                                        minHeight: 'var(--touch-target-min)',
                                    }}
                                >
                                    Save & Proceed to Step 4 (Pricing & Stock) →
                                </button>
                            </div>
                        </div>
                    </form>
                )}

                {currentStep === 4 && (
                    <form onSubmit={(e) => handleSaveCurrentStep(e, 5)}>
                        <Step4PricingAndStock
                            data={data}
                            setData={setData}
                            errors={errors}
                            canManageCosts={canManageCosts}
                            userRole={userRole}
                            stock={stock}
                        />
                        <div
                            style={{
                                marginTop: 'var(--space-6)',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'space-between',
                                flexWrap: 'wrap',
                                gap: 'var(--space-3)',
                                padding: 'var(--space-4) 0',
                                borderTop: '1px solid var(--color-border)',
                            }}
                        >
                            <button
                                type="button"
                                onClick={() => handleStepJump(3)}
                                style={{
                                    padding: 'var(--space-2) var(--space-4)',
                                    borderRadius: 'var(--radius-sm)',
                                    border: '1px solid var(--color-border)',
                                    backgroundColor: 'var(--color-surface)',
                                    color: 'var(--color-ink)',
                                    fontSize: 'var(--font-size-sm)',
                                    cursor: 'pointer',
                                }}
                            >
                                ← Back to Step 3
                            </button>

                            <div style={{ display: 'flex', gap: 'var(--space-3)' }}>
                                <button
                                    type="button"
                                    onClick={(e) => handleSaveCurrentStep(e, currentStep)}
                                    disabled={processing}
                                    style={{
                                        padding: 'var(--space-2) var(--space-4)',
                                        borderRadius: 'var(--radius-sm)',
                                        border: '1px solid var(--color-border)',
                                        backgroundColor: 'var(--color-surface)',
                                        color: 'var(--color-ink)',
                                        fontSize: 'var(--font-size-sm)',
                                        cursor: 'pointer',
                                    }}
                                >
                                    {processing ? 'Saving...' : 'Save Draft'}
                                </button>

                                <button
                                    type="submit"
                                    disabled={processing}
                                    style={{
                                        padding: 'var(--space-2) var(--space-6)',
                                        backgroundColor: 'var(--color-blue)',
                                        color: '#FFFFFF',
                                        borderRadius: 'var(--radius-sm)',
                                        border: 'none',
                                        fontWeight: 700,
                                        fontSize: 'var(--font-size-sm)',
                                        cursor: 'pointer',
                                        minHeight: 'var(--touch-target-min)',
                                    }}
                                >
                                    Save & Proceed to Step 5 (Preview & Publish) →
                                </button>
                            </div>
                        </div>
                    </form>
                )}

                {currentStep === 5 && (
                    <div>
                        <Step5PreviewAndPublish
                            product={product}
                            photos={images}
                            checklist={checklist}
                            isReadyToPublish={isReadyToPublish}
                            canManageCosts={canManageCosts}
                            userRole={userRole}
                        />
                        <div
                            style={{
                                marginTop: 'var(--space-6)',
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'space-between',
                                flexWrap: 'wrap',
                                gap: 'var(--space-3)',
                                padding: 'var(--space-4) 0',
                                borderTop: '1px solid var(--color-border)',
                            }}
                        >
                            <button
                                type="button"
                                onClick={() => handleStepJump(4)}
                                style={{
                                    padding: 'var(--space-2) var(--space-4)',
                                    borderRadius: 'var(--radius-sm)',
                                    border: '1px solid var(--color-border)',
                                    backgroundColor: 'var(--color-surface)',
                                    color: 'var(--color-ink)',
                                    fontSize: 'var(--font-size-sm)',
                                    cursor: 'pointer',
                                }}
                            >
                                ← Back to Step 4 (Pricing & Stock)
                            </button>

                            <Link
                                href="/admin/products"
                                style={{
                                    padding: 'var(--space-2) var(--space-6)',
                                    backgroundColor: 'var(--color-surface-alt)',
                                    color: 'var(--color-ink)',
                                    borderRadius: 'var(--radius-sm)',
                                    border: '1px solid var(--color-border)',
                                    fontWeight: 600,
                                    fontSize: 'var(--font-size-sm)',
                                    textDecoration: 'none',
                                }}
                            >
                                Return to Product Catalog
                            </Link>
                        </div>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
