<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\Carbon;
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
     * Export authorized audit logs to CSV with strict payload sanitization.
     */
    public function exportToCsv(User $viewer, array $filters = []): string
    {
        $logs = $this->buildAuthorizedQuery($viewer, $filters)->limit(5000)->get();

        $output = fopen('php://temp', 'r+');
        fputcsv($output, ['ID', 'Timestamp', 'Actor Name', 'Actor Email', 'Action', 'Entity Type', 'Entity ID', 'IP Address', 'Old Values', 'New Values']);

        foreach ($logs as $log) {
            $sanitized = $this->sanitizeLogForViewer($log, $viewer);
            fputcsv($output, [
                $sanitized['id'],
                $sanitized['created_at'],
                $sanitized['actor_name'] ?? 'System',
                $sanitized['actor_email'] ?? '—',
                $sanitized['action'],
                $sanitized['auditable_type'] ?? '—',
                $sanitized['auditable_id'] ?? '—',
                $sanitized['ip_address'] ?? '—',
                ! empty($sanitized['old_values']) ? json_encode($sanitized['old_values'], JSON_UNESCAPED_SLASHES) : '',
                ! empty($sanitized['new_values']) ? json_encode($sanitized['new_values'], JSON_UNESCAPED_SLASHES) : '',
            ]);
        }

        rewind($output);
        $csvContent = stream_get_contents($output);
        fclose($output);

        return $csvContent ?: '';
    }

    /**
     * Sanitize an individual audit record and its payload according to the viewer's role.
     */
    public function sanitizeLogForViewer(AuditLog $log, User $viewer): array
    {
        $isOwner = $viewer->isOwner();

        $oldValues = $log->old_values ? $this->redactPayload($log->old_values, $isOwner) : null;
        $newValues = $log->new_values ? $this->redactPayload($log->new_values, $isOwner) : null;

        return [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'user_id' => $log->user_id,
            'actor_name' => $log->user?->name,
            'actor_email' => $log->user?->email,
            'action' => $log->action,
            'auditable_type' => $log->auditable_type,
            'auditable_id' => $log->auditable_id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $isOwner ? $log->ip_address : '[PROTECTED]',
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

            // Mask bank account numbers
            if (str_contains($normalizedKey, 'account_number') && is_string($value)) {
                $payload[$key] = strlen($value) >= 4 ? '••••' . substr($value, -4) : '••••';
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
