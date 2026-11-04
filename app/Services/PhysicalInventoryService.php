<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockIn;
use App\Models\User;
use App\Support\ReferenceGenerator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class PhysicalInventoryService
{
    public function __construct(
        protected ?StockAlertService $alertService = null
    ) {
        $this->alertService = $alertService ?? app(StockAlertService::class);
    }

    /**
     * Owner-entered immediate restock.
     * Credits on_hand immediately, creates approved StockIn, and logs physical movement.
     */
    public function receiveImmediateStock(
        User $owner,
        Product|int $productOrId,
        int $quantity,
        ?int $supplierCostKobo = null,
        ?string $supplierName = null,
        ?string $deliveryRef = null,
        ?string $notes = null
    ): StockIn {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can receive immediate stock.');
        }

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => ['Restock quantity must be at least 1 unit.']]);
        }

        $productId = $productOrId instanceof Product ? $productOrId->id : $productOrId;

        $maxAttempts = 5;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $reference = ReferenceGenerator::generateStockInReference();
            try {
                return DB::transaction(function () use ($owner, $productId, $quantity, $supplierCostKobo, $supplierName, $deliveryRef, $notes, $reference) {
                    /** @var Inventory $inv */
                    $inv = Inventory::where('product_id', $productId)->lockForUpdate()->firstOrFail();

                    $beforeOnHand = $inv->on_hand;
                    $beforeReserved = $inv->reserved;

                    $inv->on_hand += $quantity;
                    $inv->movement_version += 1;
                    $inv->save();

                    $movement = InventoryMovement::create([
                        'product_id' => $productId,
                        'movement_type' => 'physical',
                        'inventory_version' => $inv->movement_version,
                        'delta_on_hand' => $quantity,
                        'delta_reserved' => 0,
                        'before_on_hand' => $beforeOnHand,
                        'after_on_hand' => $inv->on_hand,
                        'before_reserved' => $beforeReserved,
                        'after_reserved' => $inv->reserved,
                        'reason' => 'restock',
                        'reference_id' => $reference,
                        'staff_id' => $owner->id,
                        'notes' => $notes ?? "Owner direct stock reception: +{$quantity} units",
                    ]);

                    $stockIn = StockIn::create([
                        'reference' => $reference,
                        'product_id' => $productId,
                        'quantity_received' => $quantity,
                        'supplier_cost_kobo' => $supplierCostKobo,
                        'supplier_name' => $supplierName,
                        'delivery_reference' => $deliveryRef,
                        'status' => StockIn::STATUS_APPROVED,
                        'created_by_staff_id' => $owner->id,
                        'approved_by_staff_id' => $owner->id,
                        'approved_at' => now(),
                        'notes' => $notes,
                    ]);

                    AuditLog::create([
                        'user_id' => $owner->id,
                        'action' => 'inventory.restock_received',
                        'auditable_type' => StockIn::class,
                        'auditable_id' => $stockIn->id,
                        'new_values' => [
                            'reference' => $reference,
                            'product_id' => $productId,
                            'quantity' => $quantity,
                            'on_hand_after' => $inv->on_hand,
                            'inventory_version' => $inv->movement_version,
                        ],
                    ]);

                    // Resolve any open low stock alerts now that stock is credited
                    $this->alertService->resolveAlertIfRestocked($productId, $movement);

                    return $stockIn;
                });
            } catch (QueryException $e) {
                if ($attempt < $maxAttempts && ReferenceGenerator::isDuplicateReferenceError($e)) {
                    continue;
                }
                throw $e;
            }
        }

        throw new LogicException('Failed to generate a unique stock-in reference after multiple attempts.');
    }

    /**
     * Sales-entered pending restock delivery.
     * Creates StockIn with status pending_approval. DOES NOT credit on_hand!
     */
    public function recordPendingRestock(
        User $sales,
        Product|int $productOrId,
        int $quantity,
        ?string $supplierName = null,
        ?string $deliveryRef = null,
        ?string $notes = null
    ): StockIn {
        if (!$sales->is_active || (!$sales->isSales() && !$sales->isOwner())) {
            throw new AuthorizationException('Only active Sales or Owner staff can record incoming deliveries.');
        }

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => ['Restock quantity must be at least 1 unit.']]);
        }

        $productId = $productOrId instanceof Product ? $productOrId->id : $productOrId;

        $maxAttempts = 5;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $reference = ReferenceGenerator::generateStockInReference();
            try {
                $stockIn = StockIn::create([
                    'reference' => $reference,
                    'product_id' => $productId,
                    'quantity_received' => $quantity,
                    'supplier_cost_kobo' => null, // Sales cannot view or record supplier costs
                    'supplier_name' => $supplierName,
                    'delivery_reference' => $deliveryRef,
                    'status' => StockIn::STATUS_PENDING,
                    'created_by_staff_id' => $sales->id,
                    'notes' => $notes,
                ]);

                AuditLog::create([
                    'user_id' => $sales->id,
                    'action' => 'stock_in.submitted',
                    'auditable_type' => StockIn::class,
                    'auditable_id' => $stockIn->id,
                    'new_values' => [
                        'reference' => $reference,
                        'product_id' => $productId,
                        'quantity' => $quantity,
                        'status' => 'pending_approval',
                    ],
                ]);

                return $stockIn;
            } catch (QueryException $e) {
                if ($attempt < $maxAttempts && ReferenceGenerator::isDuplicateReferenceError($e)) {
                    continue;
                }
                throw $e;
            }
        }

        throw new LogicException('Failed to generate a unique stock-in reference after multiple attempts.');
    }

    /**
     * Owner approval of pending restock delivery.
     * Credits on_hand exactly once, increments version, logs physical movement.
     */
    public function approveRestock(User $owner, StockIn $stockIn, ?string $notes = null): StockIn
    {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can approve restock deliveries.');
        }

        return DB::transaction(function () use ($owner, $stockIn, $notes) {
            // Pessimistic row locking on StockIn to prevent double approval race
            /** @var StockIn $lockedStockIn */
            $lockedStockIn = StockIn::where('id', $stockIn->id)->lockForUpdate()->firstOrFail();

            if ($lockedStockIn->status !== StockIn::STATUS_PENDING) {
                throw new LogicException(
                    "Cannot approve restock receipt '{$lockedStockIn->reference}' because it is in '{$lockedStockIn->status}' status."
                );
            }

            /** @var Inventory $inv */
            $inv = Inventory::where('product_id', $lockedStockIn->product_id)->lockForUpdate()->firstOrFail();

            $beforeOnHand = $inv->on_hand;
            $beforeReserved = $inv->reserved;

            $inv->on_hand += $lockedStockIn->quantity_received;
            $inv->movement_version += 1;
            $inv->save();

            $movement = InventoryMovement::create([
                'product_id' => $lockedStockIn->product_id,
                'movement_type' => 'physical',
                'inventory_version' => $inv->movement_version,
                'delta_on_hand' => $lockedStockIn->quantity_received,
                'delta_reserved' => 0,
                'before_on_hand' => $beforeOnHand,
                'after_on_hand' => $inv->on_hand,
                'before_reserved' => $beforeReserved,
                'after_reserved' => $inv->reserved,
                'reason' => 'restock',
                'reference_id' => $lockedStockIn->reference,
                'staff_id' => $owner->id,
                'notes' => $notes ?? "Owner approved delivery {$lockedStockIn->reference}",
            ]);

            $lockedStockIn->update([
                'status' => StockIn::STATUS_APPROVED,
                'approved_by_staff_id' => $owner->id,
                'approved_at' => now(),
                'notes' => $notes ? ($lockedStockIn->notes ? "{$lockedStockIn->notes}\nApproval Note: {$notes}" : $notes) : $lockedStockIn->notes,
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'stock_in.approved',
                'auditable_type' => StockIn::class,
                'auditable_id' => $lockedStockIn->id,
                'new_values' => [
                    'reference' => $lockedStockIn->reference,
                    'quantity_credited' => $lockedStockIn->quantity_received,
                    'on_hand_after' => $inv->on_hand,
                    'inventory_version' => $inv->movement_version,
                ],
            ]);

            $this->alertService->resolveAlertIfRestocked($lockedStockIn->product_id, $movement);

            return $lockedStockIn->fresh();
        });
    }

    /**
     * Owner rejection of pending restock delivery.
     * Does NOT touch inventory.
     */
    public function rejectRestock(User $owner, StockIn $stockIn, string $rejectionReason): StockIn
    {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can reject restock deliveries.');
        }

        if (trim($rejectionReason) === '') {
            throw ValidationException::withMessages(['reason' => ['A rejection reason is required.']]);
        }

        return DB::transaction(function () use ($owner, $stockIn, $rejectionReason) {
            /** @var StockIn $lockedStockIn */
            $lockedStockIn = StockIn::where('id', $stockIn->id)->lockForUpdate()->firstOrFail();

            if ($lockedStockIn->status !== StockIn::STATUS_PENDING) {
                throw new LogicException(
                    "Cannot reject restock receipt '{$lockedStockIn->reference}' because it is in '{$lockedStockIn->status}' status."
                );
            }

            $lockedStockIn->update([
                'status' => StockIn::STATUS_REJECTED,
                'approved_by_staff_id' => $owner->id,
                'approved_at' => now(),
                'notes' => $lockedStockIn->notes ? "{$lockedStockIn->notes}\nRejection Reason: {$rejectionReason}" : $rejectionReason,
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'stock_in.rejected',
                'auditable_type' => StockIn::class,
                'auditable_id' => $lockedStockIn->id,
                'new_values' => [
                    'reference' => $lockedStockIn->reference,
                    'reason' => $rejectionReason,
                ],
            ]);

            return $lockedStockIn->fresh();
        });
    }

    /**
     * Record physical damaged write-off (Owner only).
     * Strictly enforces Available = on_hand - reserved. Reserved units cannot be written off.
     */
    public function recordDamageWriteOff(
        User $owner,
        Product|int $productOrId,
        int $quantity,
        string $reasonNote
    ): InventoryMovement {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can authorize stock write-offs.');
        }

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => ['Write-off quantity must be at least 1 unit.']]);
        }

        if (trim($reasonNote) === '') {
            throw ValidationException::withMessages(['reason' => ['A detailed reason note is required for stock write-offs.']]);
        }

        $productId = $productOrId instanceof Product ? $productOrId->id : $productOrId;

        return DB::transaction(function () use ($owner, $productId, $quantity, $reasonNote) {
            /** @var Inventory $inv */
            $inv = Inventory::where('product_id', $productId)->lockForUpdate()->firstOrFail();

            // Invariant check: Cannot write off reserved stock!
            $available = $inv->on_hand - $inv->reserved;
            if ($quantity > $available) {
                throw new LogicException(
                    "Cannot write off {$quantity} units. Available stock is {$available} ({$inv->reserved} units currently reserved for customer orders)."
                );
            }

            $beforeOnHand = $inv->on_hand;
            $beforeReserved = $inv->reserved;

            $inv->on_hand -= $quantity;
            $inv->movement_version += 1;
            $inv->save();

            $movement = InventoryMovement::create([
                'product_id' => $productId,
                'movement_type' => 'physical',
                'inventory_version' => $inv->movement_version,
                'delta_on_hand' => -$quantity,
                'delta_reserved' => 0,
                'before_on_hand' => $beforeOnHand,
                'after_on_hand' => $inv->on_hand,
                'before_reserved' => $beforeReserved,
                'after_reserved' => $inv->reserved,
                'reason' => 'damaged',
                'staff_id' => $owner->id,
                'notes' => $reasonNote,
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'inventory.write_off',
                'auditable_type' => InventoryMovement::class,
                'auditable_id' => $movement->id,
                'new_values' => [
                    'product_id' => $productId,
                    'quantity_removed' => $quantity,
                    'on_hand_after' => $inv->on_hand,
                    'reason' => $reasonNote,
                ],
            ]);

            // Re-evaluate low stock alerts
            $this->alertService->evaluateStock($productId);

            return $movement;
        });
    }
}
