<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AuditLogService
{
    /**
     * Operational actions visible to Sales staff.
     */
    public const SALES_OPERATIONAL_ACTIONS = [
        'product.created',
        'product.updated',
        'product.published',
        'product.archived',
        'product.image_added',
        'product.image_removed',
        'product.image_reordered',
        'inventory.movement_recorded',
        'stock_in.submitted',
        'stock_in.approved',
        'stock_count.created',
        'stock_count.submitted',
        'stock_count.approved',
        'stock_alert.created',
        'stock_alert.acknowledged',
        'stock_alert.resolved',
        'order.status_updated',
        'order.cancelled',
        'order.delivery_updated',
        'content.created',
        'content.updated',
        'content.submitted_for_approval',
        'content.published',
        'content.rejected',
        'content.unpublished',
        'project.created',
        'project.updated',
        'project.submitted_for_approval',
        'project.published',
        'project.rejected',
        'project.unpublished',
        'faq.created',
        'faq.updated',
        'faq.submitted_for_approval',
        'faq.published',
        'faq.rejected',
        'faq.unpublished',
        'testimonial.submitted',
        'testimonial.published',
        'testimonial.rejected',
        'testimonial.unpublished',
        'banner.created',
        'banner.updated',
        'banner.activated',
        'banner.auto_deactivated',
        'banner.deactivated',
        'banner.auto_expired',
    ];

    /**
     * Actions visible to Technician staff (strictly restricted to own actions).
     */
    public const TECHNICIAN_ALLOWED_ACTIONS = [
        'service.status_updated',
        'service.diagnosis_noted',
        'service.parts_requested',
        'service.ready_marked',
        'auth.login',
        'auth.logout',
    ];

    /**
     * Strictly confidential actions forbidden to non-Owner roles under all circumstances.
     */
    public const CONFIDENTIAL_ACTIONS = [
        'staff.invitation_created',
        'staff.invitation_accepted',
        'staff.invitation_revoked',
        'staff.invitation_resent',
        'staff.deactivated',
        'staff.reactivated',
        'staff.role_reassigned',
        'bank_settings.updated',
        'launch_settings.updated',
        'decision_sign_off.recorded',
    ];

    /**
     * Build an authorized query scoped by viewer role and record-level ownership.
     *
     * @param  array{staff_id?: int|null, action?: string|null, search?: string|null, date_from?: string|null, date_to?: string|null}  $filters
     */
    public function buildAuthorizedQuery(User $viewer, array $filters = []): Builder
    {
        if (! $viewer->is_active || ! $viewer->isStaff()) {
            throw new AuthorizationException('Forbidden. Access to audit records requires an active staff identity.');
        }

        $query = AuditLog::query()->with('user:id,name,email,role_id');

        if ($viewer->isOwner()) {
            // Owner has system-wide visibility across all actions
        } elseif ($viewer->isSales()) {
            // Sales sees permitted operational actions plus eligible own actions
            $query->where(function (Builder $q) use ($viewer) {
                $q->whereIn('action', self::SALES_OPERATIONAL_ACTIONS)
                    ->orWhere(function (Builder $ownQ) use ($viewer) {
                        $ownQ->where('user_id', $viewer->id)
                            ->whereIn('action', [
                                'payment.verified',
                                'payment.rejected',
                                'auth.login',
                                'auth.logout',
                            ]);
                    });
            })->whereNotIn('action', self::CONFIDENTIAL_ACTIONS);
        } elseif ($viewer->isTechnician()) {
            // Technician sees strictly own actions within narrow service activities
            $query->where('user_id', $viewer->id)
                ->whereIn('action', self::TECHNICIAN_ALLOWED_ACTIONS)
                ->whereNotIn('action', self::CONFIDENTIAL_ACTIONS);
        } else {
            throw new AuthorizationException('Forbidden. Role not permitted to view audit logs.');
        }

        // Apply filters
        if (! empty($filters['staff_id'])) {
            // For Sales/Technician, filtering by another staff member must not bypass authorization
            if (! $viewer->isOwner() && (int) $filters['staff_id'] !== (int) $viewer->id) {
                // If Sales filters by another staff, they only see operational actions performed by that staff
                if ($viewer->isSales()) {
                    $query->where('user_id', $filters['staff_id'])
                        ->whereIn('action', self::SALES_OPERATIONAL_ACTIONS);
                } else {
                    $query->whereRaw('0 = 1');
                }
            } else {
                $query->where('user_id', $filters['staff_id']);
            }
        }

        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $sq) use ($search) {
                $sq->where('auditable_id', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['date_from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay());
        }

        if (! empty($filters['date_to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['date_to'])->endOfDay());
        }

        return $query->latest('id');
    }

    /**
     * Get paginated audit logs sanitized for the viewer's role.
     *
     * @param  array{staff_id?: int|null, action?: string|null, search?: string|null, date_from?: string|null, date_to?: string|null, per_page?: int|null}  $filters
     */
    public function getPaginatedLogs(User $viewer, array $filters = []): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 25);
        $paginator = $this->buildAuthorizedQuery($viewer, $filters)->paginate($perPage);

        $paginator->getCollection()->transform(function (AuditLog $log) use ($viewer) {
            return $this->sanitizeLogForViewer($log, $viewer);
        });

        return $paginator;
    }

    /**
     * Sanitize an individual audit record and its payload according to the viewer's role.
     * Enforces the single authoritative redaction pipeline regardless of whether an
     * Eloquent AuditLog model or an array representation is passed.
     *
     * @param  AuditLog|array<string, mixed>  $log
     * @return array<string, mixed>
     */
    public function sanitizeLogForViewer(AuditLog|array $log, User $viewer): array
    {
        $isOwner = $viewer->isOwner();

        if ($log instanceof AuditLog) {
            $id = $log->id;
            $createdAt = $log->created_at?->toIso8601String();
            $userId = $log->user_id;
            $actorName = $log->user?->name;
            $actorEmail = $log->user?->email;
            $action = $log->action;
            $auditableType = $log->auditable_type;
            $auditableId = $log->auditable_id;
            $rawOldValues = is_array($log->old_values) ? $log->old_values : null;
            $rawNewValues = is_array($log->new_values) ? $log->new_values : null;
            $ipAddress = $log->ip_address;
        } else {
            // Caller passed an array: NEVER return it blindly!
            // Strictly extract known audit fields and sanitize through the authoritative redaction engine.
            $id = isset($log['id']) ? (int) $log['id'] : null;
            $createdAt = isset($log['created_at']) ? (string) $log['created_at'] : null;
            $userId = isset($log['user_id']) ? (int) $log['user_id'] : null;
            $actorName = isset($log['actor_name']) ? (string) $log['actor_name'] : null;
            $actorEmail = isset($log['actor_email']) ? (string) $log['actor_email'] : null;
            $action = isset($log['action']) ? (string) $log['action'] : '';
            $auditableType = isset($log['auditable_type']) ? (string) $log['auditable_type'] : null;
            $auditableId = isset($log['auditable_id']) ? (string) $log['auditable_id'] : null;
            $rawOldValues = isset($log['old_values']) && is_array($log['old_values']) ? $log['old_values'] : null;
            $rawNewValues = isset($log['new_values']) && is_array($log['new_values']) ? $log['new_values'] : null;
            $ipAddress = isset($log['ip_address']) ? (string) $log['ip_address'] : null;
        }

        // Authoritative redaction path for payloads
        $oldValues = $rawOldValues !== null ? $this->redactPayload($rawOldValues, $isOwner) : null;
        $newValues = $rawNewValues !== null ? $this->redactPayload($rawNewValues, $isOwner) : null;

        return [
            'id' => $id,
            'created_at' => $createdAt,
            'user_id' => $userId,
            'actor_name' => $actorName,
            'actor_email' => $actorEmail,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'has_changes' => ! empty($oldValues) || ! empty($newValues),
            'ip_address' => $isOwner ? $ipAddress : '[PROTECTED]',
        ];
    }

    /**
     * Find an individual audit log by ID, strictly enforcing authorization and payload sanitization.
     */
    public function findAuthorizedLog(User $viewer, int $id): ?array
    {
        /** @var AuditLog|null $log */
        $log = $this->buildAuthorizedQuery($viewer)->where('id', $id)->first();

        if (! $log) {
            return null;
        }

        return $this->sanitizeLogForViewer($log, $viewer);
    }

    /**
     * Redact confidential attributes from audit values.
     */
    protected function redactPayload(array $payload, bool $isOwner): array
    {
        $confidentialKeys = [
            'password',
            'password_confirmation',
            'token',
            'token_hash',
            'raw_token',
            'remember_token',
            'secret',
            'api_key',
            'pin',
            'cvv',
            'access_token',
            'refresh_token',
            'bearer_token',
            'secret_key',
            'webhook_secret',
        ];

        // Owner-only financial keys
        $ownerOnlyKeys = [
            'cost_price_kobo',
            'supplier_cost_kobo',
            'cost_price',
            'supplier_cost',
            'margin_kobo',
            'margin_percent',
            'markup_percent',
            'unit_cost_kobo',
            'unit_cost',
            'total_cost_kobo',
            'cost',
            'margin',
        ];

        foreach ($payload as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            // Always strip secrets for all roles
            if (in_array($normalizedKey, $confidentialKeys, true)) {
                $payload[$key] = '[MASKED_SECRET]';
                continue;
            }

            // Strip Owner-only financial metrics for non-Owners
            if (! $isOwner && (
                in_array($normalizedKey, $ownerOnlyKeys, true) ||
                str_ends_with($normalizedKey, '_cost') ||
                str_ends_with($normalizedKey, '_cost_kobo') ||
                str_ends_with($normalizedKey, '_margin') ||
                str_ends_with($normalizedKey, '_margin_kobo') ||
                str_ends_with($normalizedKey, '_markup')
            )) {
                unset($payload[$key]);
                continue;
            }

            // Mask bank account numbers (strings or integers)
            if (str_contains($normalizedKey, 'account_number') && (is_string($value) || is_numeric($value))) {
                $strVal = (string) $value;
                $payload[$key] = strlen($strVal) >= 4 ? '••••' . substr($strVal, -4) : '••••';
                continue;
            }

            // Recursively sanitize nested structures
            if (is_array($value)) {
                $payload[$key] = $this->redactPayload($value, $isOwner);
            }
        }

        return $payload;
    }
}
