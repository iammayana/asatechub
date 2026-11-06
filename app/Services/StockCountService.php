<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\User;
use App\Support\ReferenceGenerator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class StockCountService
{
    public function __construct(
        protected ?StockAlertService $alertService = null
    ) {
        $this->alertService = $alertService ?? app(StockAlertService::class);
    }

    /**
     * Start a new draft stock count session.
     */
    public function createDraftSession(User $creator): StockCount
    {
        if (!$creator->is_active || (!$creator->isSales() && !$creator->isOwner())) {
            throw new AuthorizationException('Only active Sales or Owner staff can initiate stock count sessions.');
        }

        $maxAttempts = 5;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $reference = ReferenceGenerator::generateStockCountReference();
            try {
                $count = StockCount::create([
                    'count_reference' => $reference,
                    'status' => StockCount::STATUS_DRAFT,
                    'created_by_staff_id' => $creator->id,
                ]);

                AuditLog::create([
                    'user_id' => $creator->id,
                    'action' => 'stock_count.created',
                    'auditable_type' => StockCount::class,
                    'auditable_id' => $count->id,
                    'new_values' => [
                        'reference' => $reference,
                        'status' => 'draft',
                    ],
                ]);

                return $count;
            } catch (QueryException $e) {
                if ($attempt < $maxAttempts && ReferenceGenerator::isDuplicateReferenceError($e)) {
                    continue;
                }
                throw $e;
            }
        }

        throw new LogicException('Failed to generate a unique stock-count reference after multiple attempts.');
    }

    /**
     * Atomically capture inventory snapshot for a product into the draft count session.
     */
    public function captureSnapshot(StockCount $count, Product|int $productOrId): StockCountItem
    {
        if ($count->status !== StockCount::STATUS_DRAFT) {
            throw new LogicException("Cannot add products to a stock count session that is in '{$count->status}' status.");
        }

        $productId = $productOrId instanceof Product ? $productOrId->id : $productOrId;

        // Idempotency: return existing item if already in this session
        $existing = StockCountItem::where('stock_count_id', $count->id)
            ->where('product_id', $productId)
            ->first();

        if ($existing) {
            return $existing;
        }

        /** @var Inventory $inv */
        $inv = Inventory::where('product_id', $productId)->firstOrFail();

        return StockCountItem::create([
            'stock_count_id' => $count->id,
            'product_id' => $productId,
            'snapshot_on_hand' => $inv->on_hand,
            'snapshot_reserved' => $inv->reserved,
            'snapshot_version' => $inv->movement_version,
            'snapshot_captured_at' => now(),
            'counted_quantity' => $inv->on_hand, // Initial default until physical count entered
            'difference' => 0,
            'reason_code' => null,
            'notes' => null,
        ]);
    }

    /**
     * Record physical counted quantity for an item in a draft session.
     */
    public function recordCountedQuantity(
        StockCount $count,
        Product|int $productOrId,
        int $countedQuantity,
        ?string $reasonCode = null,
        ?string $notes = null
    ): StockCountItem {
        if ($count->status !== StockCount::STATUS_DRAFT) {
            throw new LogicException("Cannot record counts in a session that is in '{$count->status}' status. Draft status required.");
        }

        if ($countedQuantity < 0) {
            throw ValidationException::withMessages(['counted_quantity' => ['Physical count quantity cannot be negative.']]);
        }

        $productId = $productOrId instanceof Product ? $productOrId->id : $productOrId;

        /** @var StockCountItem $item */
        $item = StockCountItem::where('stock_count_id', $count->id)
            ->where('product_id', $productId)
            ->firstOrFail();

        $difference = $countedQuantity - $item->snapshot_on_hand;

        if ($difference !== 0 && empty($reasonCode)) {
            $reasonCode = StockCountItem::REASON_STOCKTAKE_CORRECTION;
        }

        $item->update([
            'counted_quantity' => $countedQuantity,
            'difference' => $difference,
            'reason_code' => $reasonCode,
            'notes' => $notes,
        ]);

        return $item->fresh();
    }

    /**
     * Submit draft stock count session for Business Owner review.
     */
    public function submitForReview(StockCount $count, User $actor): StockCount
    {
        if (!$actor->is_active || (!$actor->isSales() && !$actor->isOwner())) {
            throw new AuthorizationException('Only active Sales or Owner staff can submit stock count sessions.');
        }

        if ($count->status !== StockCount::STATUS_DRAFT) {
            throw new LogicException("Cannot submit stock count session in '{$count->status}' status.");
        }

        if ($count->items()->count() === 0) {
            throw ValidationException::withMessages(['items' => ['Cannot submit an empty stock count session. Add at least one product count.']]);
        }

        $count->update([
            'status' => StockCount::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'stock_count.submitted',
            'auditable_type' => StockCount::class,
            'auditable_id' => $count->id,
            'new_values' => [
                'reference' => $count->count_reference,
                'status' => 'submitted',
                'items_count' => $count->items()->count(),
            ],
        ]);

        return $count->fresh();
    }

    /**
     * Owner approval of stock count session.
     * Reconciles differences against intervening movements, applies variance, logs ledger movements.
     */
    public function approveCount(User $owner, StockCount $count, ?string $reviewNotes = null): StockCount
    {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can approve stock count discrepancies.');
        }

        return DB::transaction(function () use ($owner, $count, $reviewNotes) {
            /** @var StockCount $lockedCount */
            $lockedCount = StockCount::where('id', $count->id)->lockForUpdate()->firstOrFail();

            if ($lockedCount->status !== StockCount::STATUS_SUBMITTED) {
                throw new LogicException(
                    "Cannot approve stock count '{$lockedCount->count_reference}' because it is in '{$lockedCount->status}' status. Only submitted sessions can be approved."
                );
            }

            // Deterministic row-lock ordering across products to prevent deadlocks
            $items = StockCountItem::where('stock_count_id', $lockedCount->id)->orderBy('product_id', 'asc')->get();

            foreach ($items as $item) {
                /** @var Inventory $inv */
                $inv = Inventory::where('product_id', $item->product_id)->lockForUpdate()->firstOrFail();

                // STALENESS & INTERVENING MOVEMENT SAFETY RULE (P1 Hardening):
                // Verify whether physical inventory on-hand was modified between the snapshot and approval.
                // Any intervening physical movement (restock, damage write-off, count adjustment, dispatch)
                // or any discrepancy between current on-hand and snapshot on-hand invalidates the physical count.
                $hasInterveningPhysicalMovement = InventoryMovement::where('product_id', $item->product_id)
                    ->where('delta_on_hand', '!=', 0)
                    ->where(function ($q) use ($item) {
                        $q->where('inventory_version', '>', $item->snapshot_version)
                            ->orWhere(function ($sub) use ($item) {
                                $sub->where('created_at', '>', $item->snapshot_captured_at)
                                    ->where('inventory_version', '>', $item->snapshot_version);
                            });
                    })
                    ->exists();

                if ($hasInterveningPhysicalMovement || $inv->on_hand !== $item->snapshot_on_hand) {
                    $product = Product::find($item->product_id);
                    $prodName = $product?->name ?? "Product #{$item->product_id}";
                    $prodSku = $product?->sku ?? '—';
                    throw new LogicException(
                        "Cannot approve stock count '{$lockedCount->count_reference}': physical stock for '{$prodName}' (SKU: {$prodSku}) was modified after snapshot capture (snapshot: {$item->snapshot_on_hand}, live: {$inv->on_hand}). Recount required."
                    );
                }

                if ($item->difference === 0) {
                    continue; // In perfect balance; verified physical stock has not moved
                }

                // Check reservation invariant: new on_hand must not breach active customer reservations
                $newOnHand = $inv->on_hand + $item->difference;
                if ($newOnHand < $inv->reserved) {
                    throw new LogicException(
                        "Cannot approve stock count: adjusted stock ({$newOnHand}) for product ID {$item->product_id} would violate active customer reservations ({$inv->reserved}). Recount required."
                    );
                }

                $beforeOnHand = $inv->on_hand;
                $beforeReserved = $inv->reserved;

                $inv->on_hand = $newOnHand;
                $inv->movement_version += 1;
                $inv->save();

                InventoryMovement::create([
                    'product_id' => $item->product_id,
                    'movement_type' => 'reconciliation',
                    'inventory_version' => $inv->movement_version,
                    'delta_on_hand' => $item->difference,
                    'delta_reserved' => 0,
                    'before_on_hand' => $beforeOnHand,
                    'after_on_hand' => $inv->on_hand,
                    'before_reserved' => $beforeReserved,
                    'after_reserved' => $inv->reserved,
                    'reason' => 'count_adjustment',
                    'reference_id' => $lockedCount->count_reference,
                    'staff_id' => $owner->id,
                    'notes' => "Stocktake adjustment for {$lockedCount->count_reference}: difference of {$item->difference} units (" . ($item->reason_code ?? 'stocktake_correction') . ")",
                ]);

                // Evaluate low stock alerts
                $this->alertService->evaluateStock($item->product_id);
            }

            $lockedCount->update([
                'status' => StockCount::STATUS_APPROVED,
                'reviewed_by_staff_id' => $owner->id,
                'reviewed_at' => now(),
                'review_notes' => $reviewNotes,
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'stock_count.approved',
                'auditable_type' => StockCount::class,
                'auditable_id' => $lockedCount->id,
                'new_values' => [
                    'reference' => $lockedCount->count_reference,
                    'status' => 'approved',
                    'items_count' => $items->count(),
                ],
            ]);

            return $lockedCount->fresh();
        });
    }

    /**
     * Owner rejection of stock count session.
     * Does NOT adjust inventory.
     */
    public function rejectCount(User $owner, StockCount $count, string $reason): StockCount
    {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can reject stock count sessions.');
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => ['A rejection reason is required.']]);
        }

        return DB::transaction(function () use ($owner, $count, $reason) {
            /** @var StockCount $lockedCount */
            $lockedCount = StockCount::where('id', $count->id)->lockForUpdate()->firstOrFail();

            if ($lockedCount->status !== StockCount::STATUS_SUBMITTED) {
                throw new LogicException(
                    "Cannot reject stock count '{$lockedCount->count_reference}' because it is in '{$lockedCount->status}' status."
                );
            }

            $lockedCount->update([
                'status' => StockCount::STATUS_REJECTED,
                'reviewed_by_staff_id' => $owner->id,
                'reviewed_at' => now(),
                'review_notes' => $reason,
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'stock_count.rejected',
                'auditable_type' => StockCount::class,
                'auditable_id' => $lockedCount->id,
                'new_values' => [
                    'reference' => $lockedCount->count_reference,
                    'status' => 'rejected',
                    'reason' => $reason,
                ],
            ]);

            return $lockedCount->fresh();
        });
    }
}
