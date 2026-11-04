import React from 'react';

interface WizardStepBarProps {
    currentStep: number;
    onStepClick?: (step: number) => void;
    canNavigate?: boolean;
}

interface StepItem {
    step: number;
    title: string;
    description: string;
}

const STEPS: StepItem[] = [
    { step: 1, title: 'Basic Information', description: 'Name, Category, SKU, Brand' },
    { step: 2, title: 'Photographs', description: 'DEC-P2-10 Image Pipeline' },
    { step: 3, title: 'Details & Specs', description: 'Specifications, Notes, Location' },
    { step: 4, title: 'Pricing & Stock', description: 'Role Pricing, Threshold' },
    { step: 5, title: 'Preview & Publish', description: 'Checklist, Status, Lifecycle' },
];

export default function WizardStepBar({
    currentStep,
    onStepClick,
    canNavigate = false,
}: WizardStepBarProps) {
    return (
        <nav
            aria-label="Product Creation Wizard Progress"
            style={{
                backgroundColor: 'var(--color-surface)',
                border: '1px solid var(--color-border)',
                borderRadius: 'var(--radius-md)',
                padding: 'var(--space-4)',
                marginBottom: 'var(--space-6)',
                overflowX: 'auto',
            }}
        >
            <ol
                style={{
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    listStyle: 'none',
                    margin: 0,
                    padding: 0,
                    minWidth: '680px',
                    gap: 'var(--space-2)',
                }}
            >
                {STEPS.map((s, idx) => {
                    const isCurrent = s.step === currentStep;
                    const isCompleted = s.step < currentStep;
                    const isClickable = canNavigate && onStepClick;

                    return (
                        <React.Fragment key={s.step}>
                            {idx > 0 && (
                                <li
                                    aria-hidden="true"
                                    style={{
                                        flex: '1 1 20px',
                                        height: '2px',
                                        backgroundColor: isCompleted
                                            ? 'var(--color-blue)'
                                            : 'var(--color-border)',
                                        margin: '0 var(--space-2)',
                                    }}
                                />
                            )}
                            <li
                                style={{
                                    display: 'flex',
                                    alignItems: 'center',
                                    gap: 'var(--space-2)',
                                    flexShrink: 0,
                                }}
                            >
                                <button
                                    type="button"
                                    onClick={() => isClickable && onStepClick(s.step)}
                                    disabled={!isClickable}
                                    aria-current={isCurrent ? 'step' : undefined}
                                    style={{
                                        display: 'flex',
                                        alignItems: 'center',
                                        gap: 'var(--space-2)',
                                        background: 'none',
                                        border: 'none',
                                        padding: 'var(--space-1) var(--space-2)',
                                        borderRadius: 'var(--radius-sm)',
                                        cursor: isClickable ? 'pointer' : 'default',
                                        textAlign: 'left',
                                        outline: 'none',
                                    }}
                                >
                                    <span
                                        style={{
                                            width: '32px',
                                            height: '32px',
                                            borderRadius: '50%',
                                            display: 'inline-flex',
                                            alignItems: 'center',
                                            justifyContent: 'center',
                                            fontSize: 'var(--font-size-xs)',
                                            fontWeight: 700,
                                            backgroundColor: isCurrent
                                                ? 'var(--color-blue)'
                                                : isCompleted
                                                ? '#15803D'
                                                : 'var(--color-surface-alt)',
                                            color: isCurrent || isCompleted
                                                ? '#FFFFFF'
                                                : 'var(--color-muted)',
                                            border: isCurrent
                                                ? '2px solid var(--color-cyan)'
                                                : isCompleted
                                                ? '2px solid #15803D'
                                                : '1px solid var(--color-border)',
                                            flexShrink: 0,
                                        }}
                                    >
                                        {isCompleted ? '✓' : s.step}
                                    </span>
                                    <div style={{ display: 'flex', flexDirection: 'column' }}>
                                        <span
                                            style={{
                                                fontSize: 'var(--font-size-sm)',
                                                fontWeight: isCurrent ? 700 : 500,
                                                color: isCurrent
                                                    ? 'var(--color-blue)'
                                                    : isCompleted
                                                    ? 'var(--color-ink)'
                                                    : 'var(--color-muted)',
                                            }}
                                        >
                                            {s.title}
                                        </span>
                                        <span
                                            style={{
                                                fontSize: '11px',
                                                color: 'var(--color-muted)',
                                            }}
                                        >
                                            {s.description}
                                        </span>
                                    </div>
                                </button>
                            </li>
                        </React.Fragment>
                    );
                })}
            </ol>
        </nav>
    );
}
