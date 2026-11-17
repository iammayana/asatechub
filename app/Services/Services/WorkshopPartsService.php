<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\StockAlert;
use App\Models\User;
use App\Models\WorkshopPart;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkshopPartsService
{
    /**
     * List workshop parts with optional filters and strict role-based cost isolation.
     */
    public function listParts(array $filters = [], ?User $viewer = null): array
    {
        $query = WorkshopPart::query();

        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (!empty($filters['search'])) {
            $search = '%' . trim((string) $filters['search']) . '%';
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                  ->orWhere('part_number', 'like', $search)
                  ->orWhere('compatibility_notes', 'like', $search);
            });
        }

        if (!empty($filters['low_stock_only'])) {
            $query->whereRaw('on_hand <= low_stock_threshold');
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        $parts = $query->orderBy('name', 'asc')->get();

        $isOwner = $viewer && $viewer->isOwner();

        return $parts->map(function (WorkshopPart $part) use ($isOwner) {
            $data = $part->toArray();
            $data['available'] = $part->available;
            $data['is_low_stock'] = $part->isLowStock();

            // Strict role-based confidential cost isolation: Owner-only!
            if (!$isOwner) {
                unset($data['cost_price_kobo']);
            }

            return $data;
        })->toArray();
    }

    /**
     * Create a new workshop part in the catalog (Sales or Owner).
     */
    public function createPart(User $staff, array $data): WorkshopPart
    {
        if (!$staff->is_active || (!$staff->isOwner() && !$staff->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff can add parts to the catalog.');
        }

        if (empty($data['part_number'])) {
            $data['part_number'] = $this->generatePartNumber();
        }

        // Cost price can only be entered by Owner
        if (!$staff->isOwner()) {
            unset($data['cost_price_kobo']);
        }

        $data['movement_version'] = 1;
        $data['on_hand'] = $data['on_hand'] ?? 0;
        $data['allocated'] = 0;
        $data['low_stock_threshold'] = $data['low_stock_threshold'] ?? 2; // POL-3.3-02 default

        $part = WorkshopPart::create($data);

        AuditLog::create([
            'user_id' => $staff->id,
            'action' => 'workshop_part.created',
            'auditable_type' => WorkshopPart::class,
            'auditable_id' => $part->id,
            'new_values' => [
                'part_number' => $part->part_number,
                'name' => $part->name,
                'category' => $part->category,
                'low_stock_threshold' => $part->low_stock_threshold,
            ],
        ]);

        return $part;
    }

    /**
     * Update an existing workshop part in the catalog.
     */
    public function updatePart(User $staff, WorkshopPart $part, array $data): WorkshopPart
    {
        if (!$staff->is_active || (!$staff->isOwner() && !$staff->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff can update catalog parts.');
        }

        // Cost price can only be updated by Owner
        if (!$staff->isOwner()) {
            unset($data['cost_price_kobo']);
        }

        // Prevent direct modification of stock counters via general update
        unset($data['on_hand'], $data['allocated'], $data['movement_version']);

        $part->update($data);

        return $part->fresh();
    }

    /**
     * Update low-stock threshold (Owner-only per POL-3.3-02).
     */
    public function updateThreshold(User $owner, WorkshopPart $part, int $threshold): WorkshopPart
    {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can set or change low-stock thresholds.');
        }

        if ($threshold < 0) {
            throw ValidationException::withMessages([
                'low_stock_threshold' => ['Threshold cannot be negative.'],
            ]);
        }

        $oldThreshold = $part->low_stock_threshold;
        $part->update(['low_stock_threshold' => $threshold]);

        AuditLog::create([
            'user_id' => $owner->id,
            'action' => 'workshop_part.threshold_updated',
            'auditable_type' => WorkshopPart::class,
            'auditable_id' => $part->id,
            'old_values' => ['low_stock_threshold' => $oldThreshold],
            'new_values' => ['low_stock_threshold' => $threshold],
        ]);

        // Evaluate stock alert against updated threshold
        $this->evaluateStock($part);

        return $part->fresh();
    }

    /**
     * Evaluate stocked-part on-hand stock level against threshold (POL-3.3-02: uses On Hand).
     */
    public function evaluateStock(WorkshopPart|int $partOrId): ?StockAlert
    {
        $partId = $partOrId instanceof WorkshopPart ? $partOrId->id : $partOrId;
        $part = WorkshopPart::find($partId);
        if (!$part) {
            return null;
        }

        // POL-3.3-02: Condition is on_hand <= threshold
        if ($part->on_hand <= $part->low_stock_threshold) {
            $existingOpenAlert = StockAlert::where('alertable_type', WorkshopPart::class)
                ->where('alertable_id', $partId)
                ->open()
                ->first();

            if ($existingOpenAlert) {
                return $existingOpenAlert;
            }

            try {
                return StockAlert::create([
                    'alertable_type' => WorkshopPart::class,
                    'alertable_id' => $partId,
                    'kind' => StockAlert::KIND_STOCKED_PART,
                    'threshold' => $part->low_stock_threshold,
                    'metric_at_breach' => $part->on_hand,
                    'status' => StockAlert::STATUS_NEW,
                ]);
            } catch (QueryException $e) {
                // Handled database-level race condition via uq_stock_alerts_single_open
                return StockAlert::where('alertable_type', WorkshopPart::class)
                    ->where('alertable_id', $partId)
                    ->open()
                    ->first();
            }
        }

        // If stock is above threshold, resolve any open alerts
        $this->resolveAlertIfRestocked($partId);

        return null;
    }

    /**
     * Auto-resolve open alerts when on_hand stock rises above threshold.
     */
    protected function resolveAlertIfRestocked(int $partId): void
    {
        $openAlerts = StockAlert::where('alertable_type', WorkshopPart::class)
            ->where('alertable_id', $partId)
            ->open()
            ->get();

        foreach ($openAlerts as $alert) {
            $alert->update([
                'status' => StockAlert::STATUS_RESOLVED,
                'resolved_at' => now(),
            ]);

            AuditLog::create([
                'action' => 'stock_alert.auto_resolved',
                'auditable_type' => StockAlert::class,
                'auditable_id' => $alert->id,
                'notes' => 'Workshop part stock replenished above low-stock threshold',
            ]);
        }
    }

    /**
     * Generate unique part number (PRT-YYYY-XXXX).
     */
    protected function generatePartNumber(): string
    {
        $year = date('Y');
        $count = WorkshopPart::whereYear('created_at', $year)->count() + 1;
        $candidate = sprintf('PRT-%s-%04d', $year, $count);

        while (WorkshopPart::where('part_number', $candidate)->exists()) {
            $count++;
            $candidate = sprintf('PRT-%s-%04d', $year, $count);
        }

        return $candidate;
    }
}
