import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';

interface HandoverProps {
    job: {
        id: number;
        reference: string;
        status: string;
        customer_name: string;
        customer_phone: string;
        customer_email: string;
        category: string;
        device_brand: string;
        device_model: string;
        serial_number: string | null;
        reported_fault: string;
        accessories_included: string | null;
        intake_condition_notes: string | null;
        has_collection_hold: boolean;
        collection_hold_reason: string | null;
        payable_kobo: number;
        applied_kobo: number;
        outstanding_kobo: number;
        excess_kobo: number;
        financial_settlement_status: string;
        is_fully_paid: boolean;
        has_issued_receipt: boolean;
        receipt_reference: string | null;
        can_be_handed_over: boolean;
        active_code_exists: boolean;
        handover: {
            id: number;
            collector_name: string;
            collector_type: string;
            released_at: string;
            warranty_reference: string;
            warranty_expires_at: string;
        } | null;
    };
    allowedIdTypes: Record<string, string>;
    isOwner: boolean;
}

export default function Handover({ job, allowedIdTypes, isOwner }: HandoverProps) {
    const { flash, errors: pageErrors } = usePage().props as any;

    const [code, setCode] = useState('');
    const [codeVerified, setCodeVerified] = useState(false);
    const [verifiedCodeMasked, setVerifiedCodeMasked] = useState('');
    const [codeError, setCodeError] = useState('');
    const [verifying, setVerifying] = useState(false);

    // Form inputs
    const [collectorType, setCollectorType] = useState<'customer' | 'representative'>('customer');
    const [collectorName, setCollectorName] = useState(job.customer_name);
    const [collectorPhone, setCollectorPhone] = useState(job.customer_phone);
    const [relationship, setRelationship] = useState('');
    const [idType, setIdType] = useState('national_id');

    // Checklist
    const [conditionVerified, setConditionVerified] = useState(false);
    const [conditionNotes, setConditionNotes] = useState('');
    const [accessoriesReconciled, setAccessoriesReconciled] = useState(false);
    const [accessoriesNotes, setAccessoriesNotes] = useState('');
    const [powerOnTested, setPowerOnTested] = useState(false);
    const [customerAcknowledged, setCustomerAcknowledged] = useState(false);
    const [handoverNotes, setHandoverNotes] = useState('');

    // Owner override
    const [isOverrideMode, setIsOverrideMode] = useState(false);
    const [overrideReason, setOverrideReason] = useState('');

    // Hold modal
    const [showHoldModal, setShowHoldModal] = useState(false);
    const [holdReason, setHoldReason] = useState('');

    const handleVerifyCode = async (e: React.FormEvent) => {
        e.preventDefault();
        setCodeError('');
        setVerifying(true);

        try {
            const csrfToken = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '';
            const response = await fetch(`/admin/services/${job.reference}/verify-code`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ collection_code: code }),
            });

            const data = await response.json();

            if (response.ok && data.valid) {
                setCodeVerified(true);
                setVerifiedCodeMasked(data.masked_code);
            } else {
                setCodeError(data.errors?.collection_code?.[0] || data.message || 'Verification failed.');
                setCodeVerified(false);
            }
        } catch (err: any) {
            setCodeError(err.message || 'Verification network request failed.');
            setCodeVerified(false);
        } finally {
            setVerifying(false);
        }
    };

    const handleExecuteHandover = (e: React.FormEvent) => {
        e.preventDefault();

        if (isOverrideMode) {
            router.post(`/admin/services/${job.reference}/override-lost-code`, {
                collector_type: collectorType,
                collector_name: collectorName,
                collector_phone: collectorPhone,
                representative_relationship: collectorType === 'representative' ? relationship : null,
                id_type_inspected: idType,
                override_reason: overrideReason,
                condition_verified: conditionVerified,
                condition_notes: conditionNotes,
                accessories_reconciled: accessoriesReconciled,
                accessories_notes: accessoriesNotes,
                power_on_tested: powerOnTested,
                customer_acknowledged: customerAcknowledged,
                handover_notes: handoverNotes,
            });
        } else {
            router.post(`/admin/services/${job.reference}/handover`, {
                collection_code: code,
                collector_type: collectorType,
                collector_name: collectorName,
                collector_phone: collectorPhone,
                representative_relationship: collectorType === 'representative' ? relationship : null,
                id_type_inspected: collectorType === 'representative' ? idType : null,
                condition_verified: conditionVerified,
                condition_notes: conditionNotes,
                accessories_reconciled: accessoriesReconciled,
                accessories_notes: accessoriesNotes,
                power_on_tested: powerOnTested,
                customer_acknowledged: customerAcknowledged,
                handover_notes: handoverNotes,
            });
        }
    };

    const handleToggleHold = (hold: boolean) => {
        router.post(`/admin/services/${job.reference}/toggle-collection-hold`, {
            hold,
            reason: holdReason,
        }, {
            onSuccess: () => {
                setShowHoldModal(false);
                setHoldReason('');
            }
        });
    };

    const isCompleted = job.status === 'completed' && job.handover;

    return (
        <div className="handover-container">
            <Head title={`Device Handover - ${job.reference} - ASATECHUB`} />

            {/* Header */}
            <div className="handover-header">
                <div className="handover-title-group">
                    <h1 className="handover-title">Service Handover Counter: {job.reference}</h1>
                    <p className="handover-subtitle">
                        {job.device_brand} {job.device_model} &bull; Customer: {job.customer_name} ({job.customer_phone})
                    </p>
                </div>
                <div style={{ display: 'flex', gap: '8px', alignItems: 'center' }}>
                    <span className={`badge-pill ${job.status === 'completed' ? 'badge-success' : job.has_collection_hold ? 'badge-danger' : 'badge-warning'}`}>
                        {job.has_collection_hold ? 'HOLD ACTIVE' : job.status.toUpperCase().replace('_', ' ')}
                    </span>
                    <a href={`/admin/services/${job.reference}`} className="btn-handover-danger" style={{ textDecoration: 'none', background: 'var(--color-surface)', color: 'var(--color-navy)' }}>
                        Back to Job
                    </a>
                </div>
            </div>

            {/* Flash Alerts */}
            {flash?.success && (
                <div className="declaration-box" style={{ background: '#F0FDF4', borderColor: 'var(--color-success)', color: '#166534', marginBottom: '20px' }}>
                    {flash.success}
                </div>
            )}
            {job.has_collection_hold && (
                <div className="declaration-box" style={{ background: '#FEF2F2', borderColor: 'var(--color-danger)', color: '#991B1B', marginBottom: '20px' }}>
                    <strong>Administrative Collection Hold Active:</strong> {job.collection_hold_reason}<br />
                    Device custody release is blocked until this hold is lifted.
                    {isOwner && (
                        <button type="button" onClick={() => handleToggleHold(false)} style={{ marginLeft: '12px', padding: '4px 10px', fontSize: '12px', cursor: 'pointer' }}>
                            Lift Hold
                        </button>
                    )}
                </div>
            )}

            {isCompleted ? (
                /* Completed State Summary */
                <div className="handover-card" style={{ maxWidth: '700px', margin: '0 auto', textAlign: 'center' }}>
                    <div style={{ fontSize: '48px', color: 'var(--color-success)', margin: '16px 0' }}>✓</div>
                    <h2 style={{ color: 'var(--color-navy)', margin: '0 0 8px 0' }}>Device Custody Released & Job Completed</h2>
                    <p style={{ color: 'var(--color-muted)', marginBottom: '20px' }}>
                        Physical handover was witnessed and recorded on {new Date(job.handover!.released_at).toLocaleString('en-GB')}.
                    </p>
                    <table className="info-table" style={{ maxWidth: '500px', margin: '0 auto 24px auto' }}>
                        <tbody>
                            <tr><th>Collector:</th><td>{job.handover!.collector_name} ({job.handover!.collector_type})</td></tr>
                            <tr><th>Warranty Reference:</th><td><strong>{job.handover!.warranty_reference}</strong></td></tr>
                            <tr><th>Warranty Expiration:</th><td>{job.handover!.warranty_expires_at}</td></tr>
                        </tbody>
                    </table>
                    <div style={{ display: 'flex', gap: '12px', justifyContent: 'center' }}>
                        <a href={`/services/${job.reference}/warranty`} className="btn-handover-primary" style={{ textDecoration: 'none' }} target="_blank" rel="noreferrer">
                            View Warranty Certificate
                        </a>
                        <a href={`/services/${job.reference}/warranty/pdf`} className="btn-handover-primary" style={{ textDecoration: 'none', background: 'var(--color-navy)' }}>
                            Download Official PDF
                        </a>
                    </div>
                </div>
            ) : (
                /* Active Handover Workflow */
                <div className="handover-grid">
                    {/* Left Column: Settlement & Code Verification */}
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '20px' }}>
                        {/* Financial Settlement Revalidation Card */}
                        <div className="handover-card">
                            <div className="handover-card-header">
                                <h2 className="handover-card-title">1. Financial Settlement Status</h2>
                                <span className={`badge-pill ${job.is_fully_paid ? 'badge-success' : 'badge-danger'}`}>
                                    {job.financial_settlement_status.toUpperCase().replace('_', ' ')}
                                </span>
                            </div>
                            <table className="info-table">
                                <tbody>
                                    <tr><th>Approved Estimate:</th><td>₦{(job.payable_kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}</td></tr>
                                    <tr><th>Verified Payments Applied:</th><td>₦{(job.applied_kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}</td></tr>
                                    <tr><th>Outstanding Balance:</th><td>
                                        <strong style={{ color: job.outstanding_kobo === 0 ? 'var(--color-success)' : 'var(--color-danger)' }}>
                                            ₦{(job.outstanding_kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}
                                        </strong>
                                    </td></tr>
                                    {job.excess_kobo > 0 && (
                                        <tr>
                                            <th>Refundable Excess Credit:</th>
                                            <td>
                                                <span style={{ color: 'var(--color-blue)', fontWeight: 600 }}>
                                                    ₦{(job.excess_kobo / 100).toLocaleString('en-NG', { minimumFractionDigits: 2 })}
                                                </span>
                                                <div style={{ fontSize: '11px', color: 'var(--color-muted)' }}>Separate customer liability (does not block collection)</div>
                                            </td>
                                        </tr>
                                    )}
                                    <tr>
                                        <th>Official Receipt:</th>
                                        <td>
                                            {job.has_issued_receipt ? (
                                                <span className="badge-pill badge-success">{job.receipt_reference}</span>
                                            ) : (
                                                <span className="badge-pill badge-danger">No Valid Receipt</span>
                                            )}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            {!job.can_be_handed_over && (
                                <div style={{ fontSize: '12px', color: 'var(--color-danger)', background: '#FEE2E2', padding: '8px 12px', borderRadius: 'var(--radius-sm)' }}>
                                    Device release is blocked until full payment is verified and official receipt is issued.
                                </div>
                            )}
                        </div>

                        {/* Collection Verification Card */}
                        <div className="handover-card">
                            <div className="handover-card-header">
                                <h2 className="handover-card-title">2. Collection Verification</h2>
                                {isOwner && (
                                    <button
                                        id="btn_lost_code_override"
                                        type="button"
                                        onClick={() => setIsOverrideMode(!isOverrideMode)}
                                        style={{ background: 'none', border: 'none', color: 'var(--color-blue)', fontSize: '12px', cursor: 'pointer', textDecoration: 'underline' }}
                                    >
                                        {isOverrideMode ? 'Switch to Standard Code' : 'Owner Lost-Code Override'}
                                    </button>
                                )}
                            </div>

                            {isOverrideMode ? (
                                <div style={{ background: '#FFFBEB', border: '1px solid #FCD34D', padding: '16px', borderRadius: 'var(--radius-sm)' }}>
                                    <h3 style={{ fontSize: '14px', margin: '0 0 8px 0', color: '#92400E' }}>Owner-Only Lost-Code Override</h3>
                                    <p style={{ fontSize: '12px', color: '#B45309', margin: '0 0 12px 0' }}>
                                        Requires physical inspection of government photo ID matching the customer. Mandatory audit justification required.
                                    </p>
                                    <div className="form-group">
                                        <label className="form-label">Mandatory Override Justification:</label>
                                        <textarea
                                            id="override_reason"
                                            className="form-textarea"
                                            rows={2}
                                            placeholder="e.g. Customer lost email access; identity verified via National ID."
                                            value={overrideReason}
                                            onChange={(e) => setOverrideReason(e.target.value)}
                                        />
                                    </div>
                                    <div className="form-group">
                                        <label className="form-label">Government ID Type Inspected (Mandatory):</label>
                                        <select
                                            id="override_id_type"
                                            className="form-select"
                                            value={idType}
                                            onChange={(e) => setIdType(e.target.value)}
                                            required
                                        >
                                            {Object.entries(allowedIdTypes).map(([val, label]) => (
                                                <option key={val} value={val}>{label}</option>
                                            ))}
                                        </select>
                                    </div>
                                </div>
                            ) : (
                                <div className="code-verify-box">
                                    <p style={{ fontSize: '13px', color: 'var(--color-muted)', margin: 0 }}>
                                        Customer must present the 6-character code dispatched to their email.
                                    </p>
                                    <form onSubmit={handleVerifyCode} className="code-input-group">
                                        <input
                                            id="collection_code_input"
                                            type="text"
                                            className="code-input"
                                            placeholder="XXX-XXX"
                                            maxLength={8}
                                            value={code}
                                            onChange={(e) => setCode(e.target.value.toUpperCase())}
                                            disabled={verifying || codeVerified}
                                        />
                                        <button
                                            id="verify_code_btn"
                                            type="submit"
                                            className="btn-handover-primary"
                                            style={{ minHeight: 'var(--touch-target-min)', padding: '0 16px' }}
                                            disabled={verifying || code.trim().length < 6 || codeVerified}
                                        >
                                            {verifying ? 'Checking...' : codeVerified ? 'Verified ✓' : 'Verify Code'}
                                        </button>
                                    </form>

                                    {codeError && (
                                        <div style={{ color: 'var(--color-danger)', fontSize: '12px', fontWeight: 600 }}>
                                            {codeError}
                                        </div>
                                    )}

                                    {codeVerified && (
                                        <div id="code_verified_indicator" className="code-verified-indicator" style={{ color: 'var(--color-success)', fontSize: '13px', fontWeight: 600, display: 'flex', alignItems: 'center', justifyContent: 'center', gap: '6px' }}>
                                            <span>✓ Code Valid ({verifiedCodeMasked})</span>
                                            <span style={{ fontSize: '11px', color: 'var(--color-muted)', fontWeight: 400 }}>(Not consumed yet)</span>
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Administrative Hold Action */}
                            <div style={{ borderTop: '1px solid var(--color-border)', paddingTop: '12px', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                                <span style={{ fontSize: '12px', color: 'var(--color-muted)' }}>Administrative Hold Control:</span>
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (job.has_collection_hold) {
                                            handleToggleHold(false);
                                        } else {
                                            setShowHoldModal(true);
                                        }
                                    }}
                                    className="btn-handover-danger"
                                    style={{ padding: '6px 12px', fontSize: '12px' }}
                                >
                                    {job.has_collection_hold ? 'Lift Collection Hold' : 'Place Collection Hold'}
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Right Column: Handover Execution Form */}
                    <form onSubmit={handleExecuteHandover} className="handover-card">
                        <div className="handover-card-header">
                            <h2 className="handover-card-title">3. Physical Inspection & Custody Release</h2>
                            <span className="badge-pill badge-neutral">Step 2 of 2</span>
                        </div>

                        {/* Collector Identity Type */}
                        <div className="collector-type-selector">
                            <button
                                id="tab_customer"
                                type="button"
                                className={`type-btn ${collectorType === 'customer' ? 'active' : ''}`}
                                onClick={() => {
                                    setCollectorType('customer');
                                    setCollectorName(job.customer_name);
                                    setCollectorPhone(job.customer_phone);
                                }}
                            >
                                Registered Customer
                            </button>
                            <button
                                id="tab_representative"
                                type="button"
                                className={`type-btn ${collectorType === 'representative' ? 'active' : ''}`}
                                onClick={() => {
                                    setCollectorType('representative');
                                    setCollectorName('');
                                    setCollectorPhone('');
                                }}
                            >
                                Authorized Representative
                            </button>
                        </div>

                        {/* Collector Details */}
                        <div className="form-group">
                            <label className="form-label">Collector Full Legal Name:</label>
                            <input
                                id={collectorType === 'representative' ? 'rep_name' : 'collector_name_input'}
                                type="text"
                                className="form-input"
                                value={collectorName}
                                onChange={(e) => setCollectorName(e.target.value)}
                                required
                            />
                        </div>

                        <div className="form-group">
                            <label className="form-label">Collector Mobile Phone:</label>
                            <input
                                id={collectorType === 'representative' ? 'rep_phone' : 'collector_phone_input'}
                                type="text"
                                className="form-input"
                                value={collectorPhone}
                                onChange={(e) => setCollectorPhone(e.target.value)}
                                required
                            />
                        </div>

                        {collectorType === 'representative' && (
                            <>
                                <div className="form-group">
                                    <label className="form-label">Relationship to Customer:</label>
                                    <input
                                        id="rep_relationship"
                                        type="text"
                                        className="form-input"
                                        placeholder="e.g. Spouse, Driver, Colleague, Sibling"
                                        value={relationship}
                                        onChange={(e) => setRelationship(e.target.value)}
                                        required
                                    />
                                </div>
                                <div className="form-group">
                                    <label className="form-label">Government ID Type Inspected:</label>
                                    <select
                                        id="rep_id_type"
                                        className="form-select"
                                        value={idType}
                                        onChange={(e) => setIdType(e.target.value)}
                                        required
                                    >
                                        {Object.entries(allowedIdTypes).map(([val, label]) => (
                                            <option key={val} value={val}>{label}</option>
                                        ))}
                                    </select>
                                    <span style={{ fontSize: '11px', color: 'var(--color-muted)' }}>
                                        Privacy Policy: Identification numbers are never collected or stored.
                                    </span>
                                </div>
                            </>
                        )}

                        {/* Mandatory Physical Checklist */}
                        <div className="checklist-group">
                            <label className={`checklist-item ${conditionVerified ? 'verified' : ''}`}>
                                <input
                                    type="checkbox"
                                    className="checklist-checkbox"
                                    checked={conditionVerified}
                                    onChange={(e) => setConditionVerified(e.target.checked)}
                                    required
                                />
                                <div className="checklist-content">
                                    <span className="checklist-title">1. Physical Condition Inspection</span>
                                    <span className="checklist-desc">
                                        Verified exterior against intake notes ({job.intake_condition_notes || 'Clean condition at intake'}).
                                    </span>
                                </div>
                            </label>

                            <label className={`checklist-item ${accessoriesReconciled ? 'verified' : ''}`}>
                                <input
                                    type="checkbox"
                                    className="checklist-checkbox"
                                    checked={accessoriesReconciled}
                                    onChange={(e) => setAccessoriesReconciled(e.target.checked)}
                                    required
                                />
                                <div className="checklist-content">
                                    <span className="checklist-title">2. Accessories Reconciled</span>
                                    <span className="checklist-desc">
                                        Returned intake items: {job.accessories_included || 'No external accessories logged at intake'}.
                                    </span>
                                </div>
                            </label>

                            <label className={`checklist-item ${powerOnTested ? 'verified' : ''}`}>
                                <input
                                    type="checkbox"
                                    className="checklist-checkbox"
                                    checked={powerOnTested}
                                    onChange={(e) => setPowerOnTested(e.target.checked)}
                                    required
                                />
                                <div className="checklist-content">
                                    <span className="checklist-title">3. Counter Power-On Test Witnessed</span>
                                    <span className="checklist-desc">
                                        Hardware powered on at counter; confirmed screen operational and reported fault resolved.
                                    </span>
                                </div>
                            </label>
                        </div>

                        {/* Declaration */}
                        <div className="declaration-box">
                            <strong>Physical Handover Declaration:</strong><br />
                            "I, {collectorName || '[Collector Name]'}, confirm physical receipt of device {job.device_brand} {job.device_model} in working condition with all listed accessories returned."
                        </div>

                        <label className={`checklist-item ${customerAcknowledged ? 'verified' : ''}`}>
                            <input
                                type="checkbox"
                                className="checklist-checkbox"
                                checked={customerAcknowledged}
                                onChange={(e) => setCustomerAcknowledged(e.target.checked)}
                                required
                            />
                            <div className="checklist-content">
                                <span className="checklist-title">Collector Acknowledged Physical Receipt</span>
                                <span className="checklist-desc">Consent witnessed and confirmed at counter.</span>
                            </div>
                        </label>

                        {/* Handover Notes */}
                        <div className="form-group">
                            <label className="form-label">Internal Handover Notes (Optional):</label>
                            <textarea
                                id="handover_notes"
                                className="form-textarea"
                                rows={2}
                                placeholder="Add any counter observations or notes..."
                                value={handoverNotes}
                                onChange={(e) => setHandoverNotes(e.target.value)}
                            />
                        </div>

                        {/* Attestation */}
                        <div className="attestation-box">
                            Attestation: Staff member releasing hardware attests that identity was inspected and collection was witnessed. 30-day warranty will activate atomically.
                        </div>

                        {/* Errors */}
                        {pageErrors && Object.keys(pageErrors).length > 0 && (
                            <div style={{ color: 'var(--color-danger)', fontSize: '13px' }}>
                                {Object.values(pageErrors).map((msg: any, i) => (
                                    <div key={i}>&bull; {msg}</div>
                                ))}
                            </div>
                        )}

                        {/* Submit Button */}
                        <button
                            id="execute_handover_btn"
                            type="submit"
                            className="btn-handover-primary"
                            disabled={
                                !job.can_be_handed_over ||
                                (!codeVerified && !isOverrideMode) ||
                                (isOverrideMode && !overrideReason.trim()) ||
                                !conditionVerified ||
                                !accessoriesReconciled ||
                                !powerOnTested ||
                                !customerAcknowledged ||
                                job.has_collection_hold
                            }
                        >
                            Commit Handover & Activate 30-Day Warranty
                        </button>
                    </form>
                </div>
            )}

            {/* Hold Modal */}
            {showHoldModal && (
                <div style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,0.5)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 1000 }}>
                    <div style={{ background: '#fff', padding: '24px', borderRadius: 'var(--radius-md)', width: '90%', maxWidth: '450px' }}>
                        <h3 style={{ margin: '0 0 12px 0', color: 'var(--color-navy)' }}>Place Administrative Collection Hold</h3>
                        <p style={{ fontSize: '13px', color: 'var(--color-muted)', marginBottom: '16px' }}>
                            A collection hold prevents staff from completing device handover until explicitly lifted.
                        </p>
                        <div className="form-group">
                            <label className="form-label">Mandatory Hold Reason:</label>
                            <textarea
                                className="form-textarea"
                                rows={3}
                                placeholder="e.g. Customer reported missing power cord; escalated to manager."
                                value={holdReason}
                                onChange={(e) => setHoldReason(e.target.value)}
                            />
                        </div>
                        <div style={{ display: 'flex', gap: '8px', justifyContent: 'flex-end', marginTop: '16px' }}>
                            <button type="button" onClick={() => setShowHoldModal(false)} className="type-btn" style={{ flex: 'none' }}>
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={() => handleToggleHold(true)}
                                className="btn-handover-danger"
                                disabled={!holdReason.trim()}
                            >
                                Place Hold
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
