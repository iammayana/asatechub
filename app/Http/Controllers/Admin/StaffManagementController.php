<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InviteStaffRequest;
use App\Http\Requests\Admin\UpdateStaffRoleRequest;
use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\StaffAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StaffManagementController extends Controller
{
    /**
     * Display the staff directory, role matrix, and pending invitations.
     */
    public function index(Request $request): Response
    {
        $ownerRole = Role::where('name', Role::OWNER)->first();
        $activeOwnersCount = $ownerRole
            ? User::where('role_id', $ownerRole->id)->where('is_active', true)->count()
            : 0;

        $staffUsers = User::staff()
            ->with('role')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role_id' => $user->role_id,
                'role' => $user->role ? [
                    'id' => $user->role->id,
                    'name' => $user->role->name,
                    'display_name' => $user->role->display_name ?? ucfirst($user->role->name),
                ] : null,
                'is_active' => (bool) $user->is_active,
                'deactivated_at' => $user->deactivated_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'is_sole_owner' => $user->isOwner() && $activeOwnersCount <= 1,
            ]);

        $invitations = StaffInvitation::with(['role', 'invitedBy'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (StaffInvitation $inv) {
                $status = 'pending';
                if ($inv->accepted_at !== null) {
                    $status = 'accepted';
                } elseif ($inv->revoked_at !== null) {
                    $status = 'revoked';
                } elseif ($inv->expires_at && $inv->expires_at->isPast()) {
                    $status = 'expired';
                }

                return [
                    'id' => $inv->id,
                    'name' => $inv->name,
                    'email' => $inv->email,
                    'role_id' => $inv->role_id,
                    'role' => $inv->role ? [
                        'id' => $inv->role->id,
                        'name' => $inv->role->name,
                        'display_name' => $inv->role->display_name ?? ucfirst($inv->role->name),
                    ] : null,
                    'status' => $status,
                    'invited_by' => $inv->invitedBy?->name ?? 'Owner',
                    'expires_at' => $inv->expires_at?->toIso8601String(),
                    'created_at' => $inv->created_at?->toIso8601String(),
                    'accepted_at' => $inv->accepted_at?->toIso8601String(),
                    'revoked_at' => $inv->revoked_at?->toIso8601String(),
                ];
            });

        $roles = Role::whereIn('name', Role::STAFF_ROLES)
            ->get(['id', 'name', 'display_name', 'description'])
            ->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'display_name' => $r->display_name ?? ucfirst($r->name),
                'description' => $r->description ?? '',
            ]);

        return Inertia::render('Admin/Staff/Index', [
            'staff' => $staffUsers,
            'invitations' => $invitations,
            'roles' => $roles,
            'activeOwnersCount' => $activeOwnersCount,
        ]);
    }

    /**
     * Issue a single-use staff invitation link (sent via approved mailer).
     */
    public function invite(InviteStaffRequest $request, StaffAdministrationService $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $service->inviteStaff($actor, $request->validated());

        return back()->with('success', "Staff invitation dispatched successfully to {$request->email}.");
    }

    /**
     * Resend an invitation, revoking the previous token and issuing a fresh 72-hour link.
     */
    public function resendInvitation(Request $request, int $id, StaffAdministrationService $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $service->resendInvitation($actor, $id);

        return back()->with('success', 'A fresh staff invitation has been dispatched.');
    }

    /**
     * Revoke an unaccepted staff invitation.
     */
    public function revokeInvitation(Request $request, int $id, StaffAdministrationService $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $service->revokeInvitation($actor, $id);

        return back()->with('success', 'Staff invitation has been revoked.');
    }

    /**
     * Reassign a staff member's role with sole-Owner protection.
     */
    public function updateRole(UpdateStaffRoleRequest $request, User $user, StaffAdministrationService $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $service->reassignRole($actor, $user, (int) $request->role_id);

            return back()->with('success', "Role for {$user->name} has been updated successfully.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Deactivate a staff member account and purge active sessions.
     */
    public function deactivate(Request $request, User $user, StaffAdministrationService $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $service->deactivateStaff($actor, $user);

            if ($actor->id === $user->id) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('success', 'Your staff account has been deactivated.');
            }

            return back()->with('success', "Staff member {$user->name} has been deactivated.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Reactivate a previously deactivated staff account.
     */
    public function reactivate(Request $request, User $user, StaffAdministrationService $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $service->reactivateStaff($actor, $user);

            return back()->with('success', "Staff member {$user->name} has been reactivated.");
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
