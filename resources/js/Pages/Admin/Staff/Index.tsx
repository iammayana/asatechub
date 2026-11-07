import React, { useState, useMemo, useEffect } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AdminPageHeader from '@/Components/AdminPageHeader';
import MetricCard from '@/Components/MetricCard';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmModal from '@/Components/ConfirmModal';

interface RoleData {
    id: number;
    name: string;
    display_name: string;
    description?: string;
}

interface StaffUser {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role_id: number;
    role: RoleData | null;
    is_active: boolean;
    deactivated_at: string | null;
    created_at: string;
    is_sole_owner: boolean;
}

interface InvitationItem {
    id: number;
    name: string;
    email: string;
    role_id: number;
    role: RoleData | null;
    status: 'pending' | 'accepted' | 'revoked' | 'expired';
    invited_by: string;
    expires_at: string | null;
    created_at: string;
    accepted_at: string | null;
    revoked_at: string | null;
}

interface StaffIndexProps {
    staff: StaffUser[];
    invitations: InvitationItem[];
    roles: RoleData[];
    activeOwnersCount: number;
}

const ROLE_PERMISSIONS: Record<string, {
    title: string;
    badgeVariant: 'warning' | 'info' | 'muted' | 'success';
    badgeLabel: string;
    description: string;
    granted: string[];
    restricted: string[];
}> = {
    sales: {
        title: 'Sales & Store Operations',
        badgeVariant: 'info',
        badgeLabel: 'SALES STAFF',
        description: 'Can manage permitted sales, orders, customer interactions and inventory submissions. Cannot manage staff, approve stock adjustments or view Owner-only cost information.',
        granted: [
            'Product catalog management & product wizard entry',
            'Stock-in receiving submissions (pending approval)',
            'Manual bank transfer payment verification (ASH orders)',
            'Storefront customer orders & fulfilment processing',
        ],
        restricted: [
            'Staff administration & user role reassignment',
            'Stock count approval & damage write-off authorizations',
            'Confidential cost price & profit margin viewing',
        ],
    },
    technician: {
        title: 'Service & Technical Repairs',
        badgeVariant: 'muted',
        badgeLabel: 'SERVICE TECHNICIAN',
        description: 'Can access assigned repair jobs and permitted technical workflows. Cannot access staff administration, sales financial records or physical inventory administration.',
        granted: [
            'Access assigned repair jobs & hardware diagnostics workbench',
            'Update repair lifecycle stages (SRV jobs)',
            'Record repair diagnostic notes & parts requirements',
        ],
        restricted: [
            'Staff administration & permission management',
            'Product catalog, pricing & warehouse stock levels',
            'Manual transfer verification & sales financial records',
        ],
    },
    owner: {
        title: 'Business Owner (Full Administrative Authority)',
        badgeVariant: 'warning',
        badgeLabel: 'BUSINESS OWNER / ADMIN',
        description: 'Full administrative authority, including staff accounts, pricing, privileged business settings and approvals.',
        granted: [
            'Complete administrative control across all ASATECHUB systems',
            'Staff administration, invitations & role reassignments',
            'Physical inventory approvals, damage write-offs & stock counts',
            'Owner-only bank account settings & manual transfer confirmation',
            'Product cost price management & margin visibility',
        ],
        restricted: [],
    },
};

function getRoleTransitionImpact(currentRoleName: string, newRoleName: string) {
    if (currentRoleName === newRoleName) {
        return null;
    }

    if (newRoleName === 'owner') {
        return {
            type: 'promotion_to_owner' as const,
            title: 'High-Privilege Administrative Promotion',
            details: [
                'Grants full administrative authority over ASATECHUB operations.',
                'Enables staff account administration, role reassignment, and deactivation.',
                'Enables bank account configuration, cost prices, margins, and refund executions.',
                'Enables physical stock-count and restock approval authorizations.',
            ],
            requiresAcknowledgment: true,
        };
    }

    if (currentRoleName === 'sales' && newRoleName === 'technician') {
        return {
            type: 'sales_to_technician' as const,
            title: 'Transition: Sales to Service Technician',
            details: [
                'Sales workflows, order management, and catalog editing will no longer be accessible.',
                'Manual bank transfer verification permissions will be revoked.',
                'Assigned technical repair workbench (SRV jobs) will become the primary workspace.',
            ],
            requiresAcknowledgment: false,
        };
    }

    if (currentRoleName === 'technician' && newRoleName === 'sales') {
        return {
            type: 'technician_to_sales' as const,
            title: 'Transition: Service Technician to Sales',
            details: [
                'Technical repair workbench and assigned SRV jobs will no longer be accessible.',
                'Sales dashboard, product catalog management, and order tracking become available.',
                'Manual transfer payment verification capability will be granted.',
            ],
            requiresAcknowledgment: false,
        };
    }

    if (currentRoleName === 'owner') {
        return {
            type: 'demotion_from_owner' as const,
            title: 'Privilege Reduction: Owner to ' + (newRoleName === 'sales' ? 'Sales Staff' : 'Service Technician'),
            details: [
                'Full administrative privileges, staff administration, and bank configuration will be revoked.',
                'Cost price and margin visibility will be stripped.',
                'User will be restricted strictly to ' + (newRoleName === 'sales' ? 'Sales operations' : 'Technician workbench') + '.',
            ],
            requiresAcknowledgment: false,
        };
    }

    return null;
}

export default function StaffIndex({
    staff,
    invitations,
    roles,
    activeOwnersCount,
}: StaffIndexProps) {
    const [activeTab, setActiveTab] = useState<'directory' | 'invitations'>('directory');
    const [searchQuery, setSearchQuery] = useState('');
    const [roleFilter, setRoleFilter] = useState('all');
    const [statusFilter, setStatusFilter] = useState('all');

    // Modals state
    const [inviteModalOpen, setInviteModalOpen] = useState(false);
    const [roleModalUser, setRoleModalUser] = useState<StaffUser | null>(null);
    const [deactivateUser, setDeactivateUser] = useState<StaffUser | null>(null);
    const [reactivateUser, setReactivateUser] = useState<StaffUser | null>(null);
    const [resendInvitationItem, setResendInvitationItem] = useState<InvitationItem | null>(null);
    const [revokeInvitationItem, setRevokeInvitationItem] = useState<InvitationItem | null>(null);

    // Invite form
    const inviteForm = useForm({
        name: '',
        email: '',
        role_id: roles.find((r) => r.name === 'sales')?.id || roles[0]?.id || 1,
    });

    // Role reassignment form
    const roleForm = useForm({
        role_id: 1,
    });

    // Filter staff
    const filteredStaff = useMemo(() => {
        return staff.filter((user) => {
            const matchesSearch =
                user.name.toLowerCase().includes(searchQuery.toLowerCase()) ||
                user.email.toLowerCase().includes(searchQuery.toLowerCase()) ||
                (user.phone && user.phone.includes(searchQuery));

            const matchesRole =
                roleFilter === 'all' || user.role?.name === roleFilter;

            const matchesStatus =
                statusFilter === 'all' ||
                (statusFilter === 'active' && user.is_active) ||
                (statusFilter === 'deactivated' && !user.is_active);

            return matchesSearch && matchesRole && matchesStatus;
        });
    }, [staff, searchQuery, roleFilter, statusFilter]);

    // Metrics computation
    const totalActive = staff.filter((s) => s.is_active).length;
    const ownersCount = staff.filter((s) => s.role?.name === 'owner' && s.is_active).length;
    const salesCount = staff.filter((s) => s.role?.name === 'sales' && s.is_active).length;
    const pendingInvitesCount = invitations.filter((i) => i.status === 'pending').length;

    // Modal role acknowledgement states
    const [ownerInviteAcknowledged, setOwnerInviteAcknowledged] = useState(false);
    const [ownerPromotionAcknowledged, setOwnerPromotionAcknowledged] = useState(false);

    const selectedInviteRole = useMemo(() => {
        return roles.find((r) => r.id === inviteForm.data.role_id) || roles[0];
    }, [roles, inviteForm.data.role_id]);

    const selectedNewRole = useMemo(() => {
        return roles.find((r) => r.id === roleForm.data.role_id) || roles[0];
    }, [roles, roleForm.data.role_id]);

    const roleTransitionImpact = useMemo(() => {
        if (!roleModalUser) return null;
        return getRoleTransitionImpact(roleModalUser.role?.name || '', selectedNewRole?.name || '');
    }, [roleModalUser, selectedNewRole]);

    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                if (inviteModalOpen) {
                    setInviteModalOpen(false);
                    setOwnerInviteAcknowledged(false);
                }
                if (roleModalUser) {
                    setRoleModalUser(null);
                    setOwnerPromotionAcknowledged(false);
                }
            }
        };
        if (inviteModalOpen || roleModalUser) {
            window.addEventListener('keydown', handleKeyDown);
        }
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [inviteModalOpen, roleModalUser]);

    // Handlers
    const handleOpenRoleModal = (user: StaffUser) => {
        setRoleModalUser(user);
        roleForm.setData('role_id', user.role_id);
        setOwnerPromotionAcknowledged(false);
    };

    const submitRoleReassignment = (e: React.FormEvent) => {
        e.preventDefault();
        if (!roleModalUser) return;

        roleForm.patch(`/admin/staff/${roleModalUser.id}/role`, {
            onSuccess: () => {
                setRoleModalUser(null);
                setOwnerPromotionAcknowledged(false);
            },
        });
    };

    const submitInvite = (e: React.FormEvent) => {
        e.preventDefault();
        inviteForm.post('/admin/staff/invitations', {
            onSuccess: () => {
                setInviteModalOpen(false);
                setOwnerInviteAcknowledged(false);
                inviteForm.reset();
            },
        });
    };

    const handleConfirmDeactivate = () => {
        if (!deactivateUser) return;
        router.patch(`/admin/staff/${deactivateUser.id}/deactivate`, {}, {
            onFinish: () => setDeactivateUser(null),
        });
    };

    const handleConfirmReactivate = () => {
        if (!reactivateUser) return;
        router.patch(`/admin/staff/${reactivateUser.id}/reactivate`, {}, {
            onFinish: () => setReactivateUser(null),
        });
    };

    const handleConfirmResend = () => {
        if (!resendInvitationItem) return;
        router.post(`/admin/staff/invitations/${resendInvitationItem.id}/resend`, {}, {
            onFinish: () => setResendInvitationItem(null),
        });
    };

    const handleConfirmRevoke = () => {
        if (!revokeInvitationItem) return;
        router.delete(`/admin/staff/invitations/${revokeInvitationItem.id}`, {
            onFinish: () => setRevokeInvitationItem(null),
        });
    };

    const formatDate = (isoString: string | null) => {
        if (!isoString) return '—';
        return new Date(isoString).toLocaleDateString('en-GB', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });
    };

    const formatExpiry = (expiresAt: string | null) => {
        if (!expiresAt) return '—';
        const expiry = new Date(expiresAt);
        const now = new Date();
        const diffMs = expiry.getTime() - now.getTime();
        if (diffMs <= 0) return 'Expired';
        const hours = Math.floor(diffMs / (1000 * 60 * 60));
        return `${hours}h remaining`;
    };

    return (
        <AdminLayout title="Staff Administration">
            <Head title="Staff Administration — ASATECHUB" />

            <AdminPageHeader
                title="Staff Administration & Permissions"
                subtitle="Manage ASATECHUB staff accounts, role permissions, and secure invitations (Owner only)"
                breadcrumbs={[
                    { label: 'Staff Management' },
                ]}
                actions={
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={() => setInviteModalOpen(true)}
                        style={{ display: 'inline-flex', alignItems: 'center', gap: 'var(--space-2)' }}
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Invite Staff Member</span>
                    </button>
                }
            />

            {/* Metrics Row */}
            <div className="grid-metrics" style={{ marginBottom: 'var(--space-6)' }}>
                <MetricCard
                    title="Active Staff"
                    value={totalActive}
                    description="Currently authorized staff members"
                    icon={
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                    }
                />
                <MetricCard
                    title="Business Owners"
                    value={ownersCount}
                    description="Full administrative control"
                    accent={ownersCount === 1 ? 'warning' : 'blue'}
                    icon={
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M12 2L2 7l10 5 10-5-10-5z"></path>
                            <path d="M2 17l10 5 10-5"></path>
                            <path d="M2 12l10 5 10-5"></path>
                        </svg>
                    }
                />
                <MetricCard
                    title="Sales & Operations"
                    value={salesCount}
                    description="Orders, products, payment verification"
                    accent="cyan"
                    icon={
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <circle cx="9" cy="21" r="1"></circle>
                            <circle cx="20" cy="21" r="1"></circle>
                            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                        </svg>
                    }
                />
                <MetricCard
                    title="Pending Invitations"
                    value={pendingInvitesCount}
                    description="Awaiting onboarding completion"
                    accent={pendingInvitesCount > 0 ? 'warning' : 'blue'}
                    icon={
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                            <polyline points="22,6 12,13 2,6"></polyline>
                        </svg>
                    }
                />
            </div>

            {/* Sole Owner Notice Banner if only 1 active Owner */}
            {activeOwnersCount <= 1 && (
                <div className="card" style={{ backgroundColor: 'var(--color-surface-alt)', borderLeft: '4px solid var(--color-warning)', marginBottom: 'var(--space-6)', padding: 'var(--space-4) var(--space-5)' }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-3)' }}>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--color-warning)" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flexShrink: 0 }}>
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                            <line x1="12" y1="9" x2="12" y2="13"></line>
                            <line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                        <div>
                            <strong style={{ fontSize: 'var(--font-size-sm)', color: 'var(--color-ink)' }}>Sole Active Owner Safeguard Active</strong>
                            <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                                ASATECHUB requires at least one active Business Owner at all times. The sole active Owner account cannot be deactivated or demoted.
                            </p>
                        </div>
                    </div>
                </div>
            )}

            {/* Tab Navigation */}
            <div style={{ display: 'flex', gap: 'var(--space-2)', borderBottom: '1px solid var(--color-border)', marginBottom: 'var(--space-5)' }}>
                <button
                    type="button"
                    onClick={() => setActiveTab('directory')}
                    style={{
                        padding: 'var(--space-3) var(--space-4)',
                        fontWeight: activeTab === 'directory' ? 'var(--font-weight-bold)' : 'var(--font-weight-medium)',
                        color: activeTab === 'directory' ? 'var(--color-blue)' : 'var(--color-muted)',
                        borderBottom: activeTab === 'directory' ? '2px solid var(--color-blue)' : '2px solid transparent',
                        background: 'transparent',
                        borderTop: 'none',
                        borderLeft: 'none',
                        borderRight: 'none',
                        cursor: 'pointer',
                        fontSize: 'var(--font-size-sm)',
                        display: 'flex',
                        alignItems: 'center',
                        gap: 'var(--space-2)',
                    }}
                >
                    <span>Staff Directory</span>
                    <span className="badge badge-muted" style={{ fontSize: '11px', padding: '1px 6px' }}>{staff.length}</span>
                </button>
                <button
                    type="button"
                    onClick={() => setActiveTab('invitations')}
                    style={{
                        padding: 'var(--space-3) var(--space-4)',
                        fontWeight: activeTab === 'invitations' ? 'var(--font-weight-bold)' : 'var(--font-weight-medium)',
                        color: activeTab === 'invitations' ? 'var(--color-blue)' : 'var(--color-muted)',
                        borderBottom: activeTab === 'invitations' ? '2px solid var(--color-blue)' : '2px solid transparent',
                        background: 'transparent',
                        borderTop: 'none',
                        borderLeft: 'none',
                        borderRight: 'none',
                        cursor: 'pointer',
                        fontSize: 'var(--font-size-sm)',
                        display: 'flex',
                        alignItems: 'center',
                        gap: 'var(--space-2)',
                    }}
                >
                    <span>Invitations</span>
                    <span className="badge badge-muted" style={{ fontSize: '11px', padding: '1px 6px' }}>{invitations.length}</span>
                </button>
            </div>

            {/* DIRECTORY TAB */}
            {activeTab === 'directory' && (
                <div className="card" style={{ padding: '0', overflow: 'hidden' }}>
                    {/* Filter and Search Bar */}
                    <div style={{ padding: 'var(--space-4) var(--space-5)', borderBottom: '1px solid var(--color-border)', display: 'flex', flexWrap: 'wrap', gap: 'var(--space-3)', alignItems: 'center', justifyContent: 'space-between' }}>
                        <div style={{ display: 'flex', gap: 'var(--space-3)', flex: '1 1 300px', flexWrap: 'wrap' }}>
                            <div style={{ position: 'relative', flex: '1 1 200px', minWidth: '180px' }}>
                                <input
                                    type="text"
                                    className="form-control"
                                    placeholder="Search staff by name or email…"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    style={{ paddingLeft: '34px', fontSize: 'var(--font-size-sm)' }}
                                />
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--color-muted)" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ position: 'absolute', left: '10px', top: '14px', pointerEvents: 'none' }}>
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                </svg>
                            </div>
                            <select
                                className="form-control"
                                value={roleFilter}
                                onChange={(e) => setRoleFilter(e.target.value)}
                                style={{ width: 'auto', minWidth: '130px', fontSize: 'var(--font-size-sm)' }}
                            >
                                <option value="all">All Roles</option>
                                <option value="owner">Owner</option>
                                <option value="sales">Sales</option>
                                <option value="technician">Technician</option>
                            </select>
                            <select
                                className="form-control"
                                value={statusFilter}
                                onChange={(e) => setStatusFilter(e.target.value)}
                                style={{ width: 'auto', minWidth: '130px', fontSize: 'var(--font-size-sm)' }}
                            >
                                <option value="all">All Statuses</option>
                                <option value="active">Active</option>
                                <option value="deactivated">Deactivated</option>
                            </select>
                        </div>
                        {(searchQuery || roleFilter !== 'all' || statusFilter !== 'all') && (
                            <button
                                type="button"
                                className="btn btn-outline"
                                onClick={() => {
                                    setSearchQuery('');
                                    setRoleFilter('all');
                                    setStatusFilter('all');
                                }}
                                style={{ fontSize: 'var(--font-size-xs)', minHeight: '38px', padding: '6px 12px' }}
                            >
                                Reset Filters
                            </button>
                        )}
                    </div>

                    {/* Table */}
                    <div className="table-responsive">
                        <table className="table" style={{ margin: 0 }}>
                            <thead>
                                <tr>
                                    <th>Staff Member</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Joined</th>
                                    <th style={{ textAlign: 'right' }}>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {filteredStaff.length === 0 ? (
                                    <tr>
                                        <td colSpan={5} style={{ textAlign: 'center', padding: 'var(--space-8) var(--space-4)', color: 'var(--color-muted)' }}>
                                            No staff members found matching your search criteria.
                                        </td>
                                    </tr>
                                ) : (
                                    filteredStaff.map((user) => (
                                        <tr key={user.id} style={{ opacity: user.is_active ? 1 : 0.65 }}>
                                            <td>
                                                <div style={{ fontWeight: 'var(--font-weight-semibold)', color: 'var(--color-ink)' }}>
                                                    {user.name}
                                                    {user.is_sole_owner && (
                                                        <span
                                                            style={{
                                                                marginLeft: 'var(--space-2)',
                                                                fontSize: '10px',
                                                                textTransform: 'uppercase',
                                                                padding: '1px 6px',
                                                                borderRadius: '4px',
                                                                backgroundColor: 'rgba(5, 11, 80, 0.1)',
                                                                color: 'var(--color-navy)',
                                                                fontWeight: 'var(--font-weight-bold)',
                                                            }}
                                                        >
                                                            Sole Owner
                                                        </span>
                                                    )}
                                                </div>
                                                <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                                                    {user.email} {user.phone && `• ${user.phone}`}
                                                </div>
                                            </td>
                                            <td>
                                                <span
                                                    className="badge"
                                                    style={{
                                                        backgroundColor:
                                                            user.role?.name === 'owner'
                                                                ? 'rgba(5, 11, 80, 0.1)'
                                                                : user.role?.name === 'sales'
                                                                ? 'rgba(7, 55, 166, 0.1)'
                                                                : 'rgba(0, 200, 248, 0.15)',
                                                        color:
                                                            user.role?.name === 'owner'
                                                                ? 'var(--color-navy)'
                                                                : user.role?.name === 'sales'
                                                                ? 'var(--color-blue)'
                                                                : '#0284c7',
                                                        fontWeight: 'var(--font-weight-bold)',
                                                    }}
                                                >
                                                    {user.role?.display_name || 'Staff'}
                                                </span>
                                            </td>
                                            <td>
                                                <StatusBadge
                                                    status={user.is_active ? 'active' : 'deactivated'}
                                                    variant={user.is_active ? 'success' : 'danger'}
                                                />
                                            </td>
                                            <td style={{ fontSize: 'var(--font-size-sm)', color: 'var(--color-muted)' }}>
                                                {formatDate(user.created_at)}
                                            </td>
                                            <td style={{ textAlign: 'right' }}>
                                                <div style={{ display: 'inline-flex', gap: 'var(--space-2)', alignItems: 'center' }}>
                                                    <button
                                                        type="button"
                                                        className="btn btn-outline"
                                                        onClick={() => handleOpenRoleModal(user)}
                                                        style={{ minHeight: '34px', padding: '4px 10px', fontSize: 'var(--font-size-xs)' }}
                                                    >
                                                        Change Role
                                                    </button>
                                                    {user.is_active ? (
                                                        <button
                                                            type="button"
                                                            className="btn btn-outline"
                                                            disabled={user.is_sole_owner}
                                                            title={
                                                                user.is_sole_owner
                                                                    ? 'Cannot deactivate the last active Owner. ASATECHUB requires at least one active Owner.'
                                                                    : 'Deactivate staff account'
                                                            }
                                                            onClick={() => setDeactivateUser(user)}
                                                            style={{
                                                                minHeight: '34px',
                                                                padding: '4px 10px',
                                                                fontSize: 'var(--font-size-xs)',
                                                                color: user.is_sole_owner ? 'var(--color-muted)' : 'var(--color-danger)',
                                                                borderColor: user.is_sole_owner ? 'var(--color-border)' : '#FECACA',
                                                                cursor: user.is_sole_owner ? 'not-allowed' : 'pointer',
                                                            }}
                                                        >
                                                            Deactivate
                                                        </button>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            className="btn btn-outline"
                                                            onClick={() => setReactivateUser(user)}
                                                            style={{
                                                                minHeight: '34px',
                                                                padding: '4px 10px',
                                                                fontSize: 'var(--font-size-xs)',
                                                                color: 'var(--color-success)',
                                                                borderColor: '#BBF7D0',
                                                            }}
                                                        >
                                                            Reactivate
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* INVITATIONS TAB */}
            {activeTab === 'invitations' && (
                <div className="card" style={{ padding: '0', overflow: 'hidden' }}>
                    <div style={{ padding: 'var(--space-4) var(--space-5)', borderBottom: '1px solid var(--color-border)', backgroundColor: 'var(--color-surface-alt)' }}>
                        <div style={{ fontSize: 'var(--font-size-sm)', color: 'var(--color-ink)', fontWeight: 'var(--font-weight-semibold)' }}>
                            Staff Invitation Lifecycle Log
                        </div>
                        <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                            All issued invitations with status, expiration countdowns, and audit lifecycle actions.
                        </div>
                    </div>
                    <div className="table-responsive">
                        <table className="table" style={{ margin: 0 }}>
                            <thead>
                                <tr>
                                    <th>Recipient</th>
                                    <th>Target Role</th>
                                    <th>Status</th>
                                    <th>Sent Date</th>
                                    <th>Expiry</th>
                                    <th style={{ textAlign: 'right' }}>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {invitations.length === 0 ? (
                                    <tr>
                                        <td colSpan={6} style={{ textAlign: 'center', padding: 'var(--space-8) var(--space-4)', color: 'var(--color-muted)' }}>
                                            No staff invitations have been dispatched. Click "Invite Staff Member" to send an onboarding link.
                                        </td>
                                    </tr>
                                ) : (
                                    invitations.map((inv) => (
                                        <tr key={inv.id}>
                                            <td>
                                                <div style={{ fontWeight: 'var(--font-weight-semibold)', color: 'var(--color-ink)' }}>
                                                    {inv.name}
                                                </div>
                                                <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                                                    {inv.email}
                                                </div>
                                            </td>
                                            <td>
                                                <span className="badge badge-muted">
                                                    {inv.role?.display_name || 'Staff'}
                                                </span>
                                            </td>
                                            <td>
                                                <StatusBadge
                                                    status={inv.status}
                                                    variant={
                                                        inv.status === 'accepted'
                                                            ? 'success'
                                                            : inv.status === 'pending'
                                                            ? 'warning'
                                                            : 'danger'
                                                    }
                                                />
                                            </td>
                                            <td style={{ fontSize: 'var(--font-size-sm)', color: 'var(--color-muted)' }}>
                                                {formatDate(inv.created_at)}
                                            </td>
                                            <td style={{ fontSize: 'var(--font-size-sm)', color: 'var(--color-muted)' }}>
                                                {inv.status === 'pending' ? formatExpiry(inv.expires_at) : '—'}
                                            </td>
                                            <td style={{ textAlign: 'right' }}>
                                                {inv.status === 'pending' && (
                                                    <div style={{ display: 'inline-flex', gap: 'var(--space-2)' }}>
                                                        <button
                                                            type="button"
                                                            className="btn btn-outline"
                                                            onClick={() => setResendInvitationItem(inv)}
                                                            style={{ minHeight: '34px', padding: '4px 10px', fontSize: 'var(--font-size-xs)' }}
                                                        >
                                                            Resend
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="btn btn-outline"
                                                            onClick={() => setRevokeInvitationItem(inv)}
                                                            style={{
                                                                minHeight: '34px',
                                                                padding: '4px 10px',
                                                                fontSize: 'var(--font-size-xs)',
                                                                color: 'var(--color-danger)',
                                                                borderColor: '#FECACA',
                                                            }}
                                                        >
                                                            Revoke
                                                        </button>
                                                    </div>
                                                )}
                                                {inv.status === 'expired' && (
                                                    <button
                                                        type="button"
                                                        className="btn btn-outline"
                                                        onClick={() => setResendInvitationItem(inv)}
                                                        style={{ minHeight: '34px', padding: '4px 10px', fontSize: 'var(--font-size-xs)' }}
                                                    >
                                                        Re-issue Link
                                                    </button>
                                                )}
                                                {(inv.status === 'accepted' || inv.status === 'revoked') && (
                                                    <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                                                        {inv.status === 'accepted' ? 'Completed' : 'Revoked'}
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}

            {/* MODAL: INVITE STAFF */}
            {inviteModalOpen && (
                <div
                    className="modal-backdrop"
                    onClick={() => {
                        setInviteModalOpen(false);
                        setOwnerInviteAcknowledged(false);
                    }}
                    role="presentation"
                >
                    <div
                        className="modal-dialog modal-dialog--md"
                        onClick={(e) => e.stopPropagation()}
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="invite-modal-title"
                        aria-describedby="invite-modal-subtitle"
                        tabIndex={-1}
                    >
                        <div className="modal-header">
                            <div className="modal-header-content">
                                <h2 id="invite-modal-title" className="modal-title">
                                    Invite Staff Member
                                </h2>
                                <p id="invite-modal-subtitle" className="modal-subtitle">
                                    Create a secure invitation for a new ASATECHUB team member.
                                </p>
                            </div>
                            <button
                                type="button"
                                className="modal-close-btn"
                                onClick={() => {
                                    setInviteModalOpen(false);
                                    setOwnerInviteAcknowledged(false);
                                }}
                                aria-label="Close dialog"
                            >
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                    <line x1="18" y1="6" x2="6" y2="18"></line>
                                    <line x1="6" y1="6" x2="18" y2="18"></line>
                                </svg>
                            </button>
                        </div>

                        <form onSubmit={submitInvite} style={{ display: 'flex', flexDirection: 'column', flex: 1, minHeight: 0 }}>
                            <div className="modal-body">
                                {/* Section A: Staff Details */}
                                <div className="modal-section">
                                    <h3 className="modal-section-title">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                             <circle cx="12" cy="7" r="4"></circle>
                                        </svg>
                                        <span>1. Staff Member Details</span>
                                    </h3>

                                    <div className="modal-grid-2">
                                        <div className="form-group" style={{ marginBottom: 0 }}>
                                            <label className="form-label" htmlFor="invite-name">Full Name *</label>
                                            <input
                                                id="invite-name"
                                                type="text"
                                                className="form-control"
                                                placeholder="e.g. Usman Audu"
                                                value={inviteForm.data.name}
                                                onChange={(e) => inviteForm.setData('name', e.target.value)}
                                                required
                                                autoFocus
                                            />
                                            {inviteForm.errors.name && (
                                                <div className="form-error" style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                                    {inviteForm.errors.name}
                                                </div>
                                            )}
                                        </div>

                                        <div className="form-group" style={{ marginBottom: 0 }}>
                                            <label className="form-label" htmlFor="invite-email">Staff Email Address *</label>
                                            <input
                                                id="invite-email"
                                                type="email"
                                                className="form-control"
                                                placeholder="e.g. usman.audu@asatechub.com"
                                                value={inviteForm.data.email}
                                                onChange={(e) => inviteForm.setData('email', e.target.value)}
                                                required
                                            />
                                            {inviteForm.errors.email && (
                                                <div className="form-error" style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                                    {inviteForm.errors.email}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                    <small style={{ display: 'block', fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', marginTop: '6px' }}>
                                        Must be an internal or work email. Existing customer accounts cannot be invited as staff.
                                    </small>
                                </div>

                                {/* Section B: Assigned Role & Permissions */}
                                <div className="modal-section">
                                    <h3 className="modal-section-title">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                        </svg>
                                        <span>2. Role & Access Authorization</span>
                                    </h3>

                                    <div className="form-group" style={{ marginBottom: 'var(--space-3)' }}>
                                        <label className="form-label" htmlFor="invite-role">Select Assigned Role *</label>
                                        <select
                                            id="invite-role"
                                            className="form-control"
                                            value={inviteForm.data.role_id}
                                            onChange={(e) => {
                                                const newRoleId = parseInt(e.target.value, 10);
                                                inviteForm.setData('role_id', newRoleId);
                                                const targetRole = roles.find((r) => r.id === newRoleId);
                                                if (targetRole?.name !== 'owner') {
                                                    setOwnerInviteAcknowledged(false);
                                                }
                                            }}
                                            required
                                        >
                                            {roles.map((r) => (
                                                <option key={r.id} value={r.id}>
                                                    {r.display_name} {r.name === 'owner' ? '— Full Administrative Control' : r.name === 'sales' ? '— Orders, Products & Payments' : '— Assigned Service Jobs'}
                                                </option>
                                            ))}
                                        </select>
                                        {inviteForm.errors.role_id && (
                                            <div className="form-error" style={{ color: 'var(--color-danger)', fontSize: 'var(--font-size-xs)', marginTop: '4px' }}>
                                                {inviteForm.errors.role_id}
                                            </div>
                                        )}
                                    </div>

                                    {/* Dynamic Permission Summary Card */}
                                    {selectedInviteRole && (
                                        <div className={`modal-info-panel ${selectedInviteRole.name === 'owner' ? 'modal-info-panel--warning' : ''}`} style={{ marginBottom: 'var(--space-3)' }}>
                                            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 'var(--space-2)' }}>
                                                <strong style={{ fontSize: 'var(--font-size-sm)', color: selectedInviteRole.name === 'owner' ? '#92400E' : 'var(--color-navy)' }}>
                                                    {ROLE_PERMISSIONS[selectedInviteRole.name]?.title}
                                                </strong>
                                                <StatusBadge
                                                    status={selectedInviteRole.name}
                                                    variant={ROLE_PERMISSIONS[selectedInviteRole.name]?.badgeVariant || 'info'}
                                                    label={ROLE_PERMISSIONS[selectedInviteRole.name]?.badgeLabel || selectedInviteRole.display_name}
                                                />
                                            </div>
                                            <p style={{ margin: '0 0 var(--space-2) 0', fontSize: 'var(--font-size-xs)', lineHeight: 1.4 }}>
                                                {ROLE_PERMISSIONS[selectedInviteRole.name]?.description}
                                            </p>

                                            <ul className="modal-permission-list">
                                                {ROLE_PERMISSIONS[selectedInviteRole.name]?.granted.map((item, idx) => (
                                                    <li key={idx} className="modal-permission-item modal-permission-item--granted">
                                                        <span>✓</span>
                                                        <span>{item}</span>
                                                    </li>
                                                ))}
                                                {ROLE_PERMISSIONS[selectedInviteRole.name]?.restricted.map((item, idx) => (
                                                    <li key={idx} className="modal-permission-item modal-permission-item--denied">
                                                        <span>✕</span>
                                                        <span>{item}</span>
                                                    </li>
                                                ))}
                                            </ul>

                                            {/* Owner High-Privilege Deliberate Acknowledgment Checkbox */}
                                            {selectedInviteRole.name === 'owner' && (
                                                <label className="modal-checkbox-row">
                                                    <input
                                                        type="checkbox"
                                                        checked={ownerInviteAcknowledged}
                                                        onChange={(e) => setOwnerInviteAcknowledged(e.target.checked)}
                                                    />
                                                    <span className="modal-checkbox-label">
                                                        I confirm that this user requires full administrative ownership and authority over ASATECHUB.
                                                    </span>
                                                </label>
                                            )}
                                        </div>
                                    )}
                                </div>

                                {/* Section C: Invitation Security */}
                                <div className="modal-section" style={{ marginBottom: 0 }}>
                                    <div className="modal-info-panel modal-info-panel--highlight">
                                        <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)', marginBottom: 'var(--space-2)' }}>
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ color: '#0369A1' }}>
                                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                                            </svg>
                                            <strong style={{ color: '#0369A1', fontSize: 'var(--font-size-sm)' }}>Invitation Security</strong>
                                        </div>
                                        <ul className="modal-permission-list" style={{ marginTop: 0 }}>
                                            <li className="modal-permission-item" style={{ color: 'var(--color-ink)' }}>
                                                <span>•</span>
                                                <span>Invitation expires strictly after <strong>72 hours</strong> and is single-use.</span>
                                            </li>
                                            <li className="modal-permission-item" style={{ color: 'var(--color-ink)' }}>
                                                <span>•</span>
                                                <span>The recipient receives a secure account-setup link through the approved local email transport.</span>
                                            </li>
                                            <li className="modal-permission-item" style={{ color: 'var(--color-ink)' }}>
                                                <span>•</span>
                                                <span>Bearer credentials are cryptographically hashed (SHA-256) and never stored in plaintext or logged.</span>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>

                            <div className="modal-footer">
                                <button
                                    type="button"
                                    className="btn btn-outline"
                                    onClick={() => {
                                        setInviteModalOpen(false);
                                        setOwnerInviteAcknowledged(false);
                                    }}
                                    disabled={inviteForm.processing}
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    className="btn btn-primary"
                                    disabled={
                                        inviteForm.processing ||
                                        (selectedInviteRole?.name === 'owner' && !ownerInviteAcknowledged)
                                    }
                                >
                                    {inviteForm.processing ? 'Dispatching…' : 'Send Staff Invitation'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* MODAL: CHANGE ROLE */}
            {roleModalUser && (
                <div
                    className="modal-backdrop"
                    onClick={() => {
                        setRoleModalUser(null);
                        setOwnerPromotionAcknowledged(false);
                    }}
                    role="presentation"
                >
                    <div
                        className="modal-dialog modal-dialog--lg"
                        onClick={(e) => e.stopPropagation()}
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="role-modal-title"
                        aria-describedby="role-modal-subtitle"
                        tabIndex={-1}
                    >
                        <div className="modal-header">
                            <div className="modal-header-content">
                                <h2 id="role-modal-title" className="modal-title">
                                    Change Staff Role
                                </h2>
                                <p id="role-modal-subtitle" className="modal-subtitle">
                                    Review the access changes before updating this staff member.
                                </p>
                            </div>
                            <button
                                type="button"
                                className="modal-close-btn"
                                onClick={() => {
                                    setRoleModalUser(null);
                                    setOwnerPromotionAcknowledged(false);
                                }}
                                aria-label="Close dialog"
                            >
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                    <line x1="18" y1="6" x2="6" y2="18"></line>
                                    <line x1="6" y1="6" x2="18" y2="18"></line>
                                </svg>
                            </button>
                        </div>

                        <form onSubmit={submitRoleReassignment} style={{ display: 'flex', flexDirection: 'column', flex: 1, minHeight: 0 }}>
                            <div className="modal-body">
                                {/* Staff Identity Panel */}
                                <div className="modal-section">
                                    <h3 className="modal-section-title">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                            <circle cx="12" cy="7" r="4"></circle>
                                        </svg>
                                        <span>Target Staff Identity</span>
                                    </h3>
                                    <div className="modal-info-panel" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: 'var(--space-2)' }}>
                                        <div>
                                            <div style={{ fontWeight: 600, fontSize: 'var(--font-size-base)', color: 'var(--color-navy)' }}>
                                                {roleModalUser.name}
                                            </div>
                                            <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                                                {roleModalUser.email}
                                            </div>
                                        </div>
                                        <div style={{ display: 'flex', alignItems: 'center', gap: 'var(--space-2)' }}>
                                            <StatusBadge
                                                status={roleModalUser.role?.name || 'staff'}
                                                variant={ROLE_PERMISSIONS[roleModalUser.role?.name || 'sales']?.badgeVariant || 'muted'}
                                                label={roleModalUser.role?.display_name || 'Staff'}
                                            />
                                            <StatusBadge
                                                status={roleModalUser.is_active ? 'active' : 'deactivated'}
                                                variant={roleModalUser.is_active ? 'success' : 'danger'}
                                                label={roleModalUser.is_active ? 'Active' : 'Deactivated'}
                                            />
                                        </div>
                                    </div>
                                </div>

                                {/* Role Comparison */}
                                <div className="modal-section">
                                    <h3 className="modal-section-title">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                            <path d="M16 3h5v5"></path>
                                            <path d="M4 20L21 3"></path>
                                            <path d="M21 16v5h-5"></path>
                                            <path d="M15 15l6 6"></path>
                                            <path d="M4 4l5 5"></path>
                                        </svg>
                                        <span>Role Comparison & Selection</span>
                                    </h3>

                                    <div className="modal-comparison-grid">
                                        {/* Current Role Card */}
                                        <div className="modal-comparison-card">
                                            <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', marginBottom: '4px', textTransform: 'uppercase', letterSpacing: '0.05em' }}>
                                                Current Role
                                            </div>
                                            <div style={{ fontWeight: 600, fontSize: 'var(--font-size-sm)', color: 'var(--color-ink)', marginBottom: '4px' }}>
                                                {roleModalUser.role?.display_name}
                                            </div>
                                            <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', lineHeight: 1.4 }}>
                                                {ROLE_PERMISSIONS[roleModalUser.role?.name || 'sales']?.description}
                                            </div>
                                        </div>

                                        {/* Proposed New Role Card */}
                                        <div className="modal-comparison-card modal-comparison-card--active">
                                            <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-blue)', marginBottom: '4px', textTransform: 'uppercase', letterSpacing: '0.05em', fontWeight: 600 }}>
                                                Proposed New Role
                                            </div>
                                            <select
                                                id="select-new-role"
                                                className="form-control"
                                                value={roleForm.data.role_id}
                                                onChange={(e) => {
                                                    const newId = parseInt(e.target.value, 10);
                                                    roleForm.setData('role_id', newId);
                                                    const targetRole = roles.find((r) => r.id === newId);
                                                    if (targetRole?.name !== 'owner') {
                                                        setOwnerPromotionAcknowledged(false);
                                                    }
                                                }}
                                                disabled={roleModalUser.is_sole_owner}
                                                style={{ marginBottom: '4px', minHeight: '38px', fontSize: 'var(--font-size-sm)' }}
                                            >
                                                {roles.map((r) => (
                                                    <option key={r.id} value={r.id}>
                                                        {r.display_name}
                                                    </option>
                                                ))}
                                            </select>
                                            {selectedNewRole && (
                                                <div style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', lineHeight: 1.4 }}>
                                                    {ROLE_PERMISSIONS[selectedNewRole.name]?.description}
                                                </div>
                                            )}
                                        </div>
                                    </div>

                                    {/* Heidi AI style Permission summary for the selected role */}
                                    {selectedNewRole && (
                                        <div className="modal-info-panel" style={{ marginBottom: 'var(--space-3)' }}>
                                            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 'var(--space-2)' }}>
                                                <strong style={{ fontSize: 'var(--font-size-xs)', textTransform: 'uppercase', letterSpacing: '0.05em', color: 'var(--color-navy)' }}>
                                                    This staff member will have the following permissions:
                                                </strong>
                                                <StatusBadge
                                                    status={selectedNewRole.name}
                                                    variant={ROLE_PERMISSIONS[selectedNewRole.name]?.badgeVariant || 'info'}
                                                    label={ROLE_PERMISSIONS[selectedNewRole.name]?.badgeLabel || selectedNewRole.display_name}
                                                />
                                            </div>
                                            <ul className="modal-permission-list">
                                                {ROLE_PERMISSIONS[selectedNewRole.name]?.granted.map((item, idx) => (
                                                    <li key={idx} className="modal-permission-item modal-permission-item--granted">
                                                        <span>✓</span>
                                                        <span>{item}</span>
                                                    </li>
                                                ))}
                                                {ROLE_PERMISSIONS[selectedNewRole.name]?.restricted.map((item, idx) => (
                                                    <li key={idx} className="modal-permission-item modal-permission-item--denied">
                                                        <span>✕</span>
                                                        <span>{item}</span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}

                                    {/* Dynamic Role Transition Impact Details */}
                                    {roleTransitionImpact && (
                                        <div className={`modal-info-panel ${roleTransitionImpact.type === 'promotion_to_owner' ? 'modal-info-panel--warning' : 'modal-info-panel--highlight'}`} style={{ marginBottom: 'var(--space-3)' }}>
                                            <strong style={{ display: 'block', fontSize: 'var(--font-size-xs)', textTransform: 'uppercase', letterSpacing: '0.05em', marginBottom: 'var(--space-2)' }}>
                                                {roleTransitionImpact.title}
                                            </strong>
                                            <ul className="modal-permission-list">
                                                {roleTransitionImpact.details.map((detail, idx) => (
                                                    <li key={idx} className="modal-permission-item">
                                                        <span>•</span>
                                                        <span>{detail}</span>
                                                    </li>
                                                ))}
                                            </ul>

                                            {/* Explicit Acknowledgment Checkbox for Owner Promotion */}
                                            {roleTransitionImpact.requiresAcknowledgment && (
                                                <label className="modal-checkbox-row">
                                                    <input
                                                        type="checkbox"
                                                        checked={ownerPromotionAcknowledged}
                                                        onChange={(e) => setOwnerPromotionAcknowledged(e.target.checked)}
                                                    />
                                                    <span className="modal-checkbox-label">
                                                        I confirm that this staff member is being promoted to Business Owner with full administrative authority across ASATECHUB.
                                                    </span>
                                                </label>
                                            )}
                                        </div>
                                    )}

                                    {/* Sole Owner Demotion Safeguard Banner */}
                                    {roleModalUser.is_sole_owner && (
                                        <div className="modal-info-panel modal-info-panel--danger" style={{ marginBottom: 'var(--space-3)' }}>
                                            <strong>Sole Active Owner Safeguard Active:</strong> Cannot reassign or demote the sole active Business Owner. ASATECHUB requires at least one active Owner at all times.
                                        </div>
                                    )}
                                </div>

                                {/* Session Security Information */}
                                <div className="modal-section" style={{ marginBottom: 0 }}>
                                    <div className="modal-info-panel" style={{ fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)', borderStyle: 'dashed' }}>
                                        <strong>Session Invalidation Notice:</strong> Updating this role terminates all active database sessions for this user in the <code>sessions</code> table and clears their remember-me token. They will be required to sign in again to access their updated privileges.
                                    </div>
                                </div>
                            </div>

                            <div className="modal-footer">
                                <button
                                    type="button"
                                    className="btn btn-outline"
                                    onClick={() => {
                                        setRoleModalUser(null);
                                        setOwnerPromotionAcknowledged(false);
                                    }}
                                    disabled={roleForm.processing}
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    className="btn btn-primary"
                                    disabled={
                                        roleForm.processing ||
                                        roleForm.data.role_id === roleModalUser.role_id ||
                                        (roleModalUser.is_sole_owner && selectedNewRole?.name !== 'owner') ||
                                        (selectedNewRole?.name === 'owner' && roleModalUser.role?.name !== 'owner' && !ownerPromotionAcknowledged)
                                    }
                                >
                                    {roleForm.processing ? 'Updating…' : 'Update Role'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* CONFIRMATION MODALS */}
            <ConfirmModal
                isOpen={deactivateUser !== null}
                title={`Deactivate Staff Account — ${deactivateUser?.name}`}
                message={
                    <div>
                        <p style={{ margin: '0 0 var(--space-3) 0' }}>
                            Are you sure you want to deactivate <strong>{deactivateUser?.name}</strong> ({deactivateUser?.email})?
                        </p>
                        <div style={{ backgroundColor: '#FEF2F2', border: '1px solid #FECACA', borderRadius: 'var(--radius-sm)', padding: 'var(--space-3)', fontSize: 'var(--font-size-xs)', color: '#991B1B' }}>
                            <strong>Security Impact:</strong> Deactivation immediately purges all active database sessions, clears remember-me credentials, and blocks all further login attempts. Historical order logs and inventory records remain intact.
                        </div>
                    </div>
                }
                confirmText="Deactivate Account"
                confirmVariant="danger"
                onConfirm={handleConfirmDeactivate}
                onCancel={() => setDeactivateUser(null)}
            />

            <ConfirmModal
                isOpen={reactivateUser !== null}
                title={`Reactivate Staff Account — ${reactivateUser?.name}`}
                message={
                    <p style={{ margin: 0 }}>
                        Are you sure you want to restore access for <strong>{reactivateUser?.name}</strong>? They will be able to log in with their existing credentials immediately.
                    </p>
                }
                confirmText="Reactivate Account"
                confirmVariant="primary"
                onConfirm={handleConfirmReactivate}
                onCancel={() => setReactivateUser(null)}
            />

            <ConfirmModal
                isOpen={resendInvitationItem !== null}
                title={`Resend Staff Invitation — ${resendInvitationItem?.email}`}
                message={
                    <div>
                        <p style={{ margin: '0 0 var(--space-2) 0' }}>
                            Resend the staff onboarding invitation to <strong>{resendInvitationItem?.name}</strong> ({resendInvitationItem?.email})?
                        </p>
                        <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--color-muted)' }}>
                            The previous invitation link will be revoked immediately and a fresh 72-hour invitation link will be dispatched.
                        </p>
                    </div>
                }
                confirmText="Resend Invitation"
                confirmVariant="primary"
                onConfirm={handleConfirmResend}
                onCancel={() => setResendInvitationItem(null)}
            />

            <ConfirmModal
                isOpen={revokeInvitationItem !== null}
                title={`Revoke Staff Invitation — ${revokeInvitationItem?.email}`}
                message={
                    <div>
                        <p style={{ margin: '0 0 var(--space-2) 0' }}>
                            Are you sure you want to revoke the invitation issued to <strong>{revokeInvitationItem?.name}</strong> ({revokeInvitationItem?.email})?
                        </p>
                        <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--color-danger)' }}>
                            This link will become immediately invalid and cannot be redeemed to create an account.
                        </p>
                    </div>
                }
                confirmText="Revoke Link"
                confirmVariant="danger"
                onConfirm={handleConfirmRevoke}
                onCancel={() => setRevokeInvitationItem(null)}
            />
        </AdminLayout>
    );
}
