import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import WizardStepBar from '@/Components/ProductWizard/WizardStepBar';
import Step1BasicInfo from '@/Components/ProductWizard/Step1BasicInfo';

interface CategoryOption {
    id: number;
    name: string;
    slug: string;
}

interface ConditionOption {
    value: string;
    label: string;
}

interface CreateProps {
    categories: CategoryOption[];
    conditions: ConditionOption[];
    canManageCosts: boolean;
    userRole: string;
}

export default function Create({
    categories,
    conditions,
    canManageCosts,
    userRole,
}: CreateProps) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        category_id: categories.length > 0 ? categories[0].id : '',
        sku: '',
        brand: '',
        model: '',
        condition: 'brand_new',
        spec_summary: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/admin/products');
    };

    return (
        <AdminLayout title="Add New Product">
            <Head title="Add New Product — ASATECHUB Admin" />

            <AdminPageHeader
                title="Create New Product Draft"
                subtitle="Initialize an ICT equipment catalog item. Opening physical stock is automatically initialized to 0 units."
                breadcrumbs={[
                    { label: 'Products', href: '/admin/products' },
                    { label: 'Add Product' },
                ]}
                actions={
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
                        ← Back to Catalog
                    </Link>
                }
            />

            {/* 5-Step Wizard Progress Bar */}
            <WizardStepBar currentStep={1} canNavigate={false} />

            <form onSubmit={handleSubmit}>
                <Step1BasicInfo
                    data={data}
                    setData={setData}
                    errors={errors}
                    categories={categories}
                    conditions={conditions}
                />

                {/* Wizard Footer Controls */}
                <div
                    style={{
                        marginTop: 'var(--space-6)',
                        display: 'flex',
                        alignItems: 'center',
                        justifyContent: 'space-between',
                        padding: 'var(--space-4) 0',
                        borderTop: '1px solid var(--color-border)',
                    }}
                >
                    <Link
                        href="/admin/products"
                        style={{
                            padding: 'var(--space-2) var(--space-4)',
                            fontSize: 'var(--font-size-sm)',
                            color: 'var(--color-muted)',
                            textDecoration: 'none',
                        }}
                    >
                        Cancel & Discard
                    </Link>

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
                            cursor: processing ? 'wait' : 'pointer',
                            minHeight: 'var(--touch-target-min)',
                            boxShadow: '0 2px 4px rgba(0,0,0,0.1)',
                        }}
                    >
                        {processing ? 'Saving Draft...' : 'Save Draft & Proceed to Step 2 (Photos) →'}
                    </button>
                </div>
            </form>
        </AdminLayout>
    );
}
