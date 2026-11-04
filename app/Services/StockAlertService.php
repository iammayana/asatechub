<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;

class StockAlertService
{
    /**
     * Evaluate current committed stock levels against threshold and manage alert lifecycle.
     */
    public function evaluateStock(Product|int $productOrId): ?StockAlert
    {
        $productId = $productOrId instanceof Product ? $productOrId->id : $productOrId;

        /** @var Inventory|null $inv */
        $inv = Inventory::where('product_id', $productId)->first();
        if (!$inv) {
            return null;
        }

        $available = $inv->on_hand - $inv->reserved;

        // Condition 1: Available stock is at or below threshold -> Breach
        if ($available <= $inv->low_stock_threshold) {
            // Check for existing open alert
            $existingOpenAlert = StockAlert::where('alertable_type', Product::class)
                ->where('alertable_id', $productId)
                ->open()
                ->first();

            if ($existingOpenAlert) {
                return $existingOpenAlert;
            }

            try {
                return StockAlert::create([
                    'alertable_type' => Product::class,
                    'alertable_id' => $productId,
                    'kind' => StockAlert::KIND_SHOP_PRODUCT,
                    'threshold' => $inv->low_stock_threshold,
                    'metric_at_breach' => $available,
                    'status' => StockAlert::STATUS_NEW,
                ]);
            } catch (QueryException $e) {
                // Handled database-level race condition via uq_stock_alerts_single_open
                return StockAlert::where('alertable_type', Product::class)
                    ->where('alertable_id', $productId)
                    ->open()
                    ->first();
            }
        }

        // Condition 2: Stock has risen above threshold -> Auto-resolve
        $this->resolveAlertIfRestocked($productId);

        return null;
    }

    /**
     * Acknowledge an open low stock alert (Sales or Owner).
     * Alert remains 'OPEN' in open_lock until resolved by stock replenishment.
     */
    public function acknowledgeAlert(User $staff, StockAlert $alert): StockAlert
    {
        if (!$staff->is_active || (!$staff->isSales() && !$staff->isOwner())) {
            throw new AuthorizationException('Only active Sales or Owner staff can acknowledge stock alerts.');
        }

        if ($alert->status === StockAlert::STATUS_NEW) {
            $alert->update([
                'status' => StockAlert::STATUS_ACKNOWLEDGED,
                'acknowledged_by_staff_id' => $staff->id,
                'acknowledged_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $staff->id,
                'action' => 'stock_alert.acknowledged',
                'auditable_type' => StockAlert::class,
                'auditable_id' => $alert->id,
                'new_values' => ['status' => 'acknowledged'],
            ]);
        }

        return $alert->fresh();
    }

    /**
     * Auto-resolve open alerts when stock rises above threshold.
     */
    public function resolveAlertIfRestocked(
        Product|int $productOrId,
        ?InventoryMovement $resolvingMovement = null
    ): bool {
        $productId = $productOrId instanceof Product ? $productOrId->id : $productOrId;

        /** @var Inventory|null $inv */
        $inv = Inventory::where('product_id', $productId)->first();
        if (!$inv) {
            return false;
        }

        $available = $inv->on_hand - $inv->reserved;

        if ($available > $inv->low_stock_threshold) {
            $openAlerts = StockAlert::where('alertable_type', Product::class)
                ->where('alertable_id', $productId)
                ->open()
                ->get();

            if ($openAlerts->isEmpty()) {
                return false;
            }

            foreach ($openAlerts as $alert) {
                $alert->update([
                    'status' => StockAlert::STATUS_RESOLVED,
                    'resolved_by_movement_id' => $resolvingMovement?->id,
                    'resolved_at' => now(),
                ]);

                AuditLog::create([
                    'user_id' => $resolvingMovement?->staff_id,
                    'action' => 'stock_alert.resolved',
                    'auditable_type' => StockAlert::class,
                    'auditable_id' => $alert->id,
                    'new_values' => [
                        'status' => 'resolved',
                        'available_stock' => $available,
                    ],
                ]);
            }

            return true;
        }

        return false;
    }
}
