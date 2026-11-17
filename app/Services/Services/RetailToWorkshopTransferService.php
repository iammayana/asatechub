<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\RetailToWorkshopTransfer;
use App\Models\ServiceJobPart;
use App\Models\User;
use App\Models\WorkshopPart;
use App\Models\WorkshopPartMovement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class RetailToWorkshopTransferService
{
    /**
     * Create a transfer request from retail shop inventory to workshop parts (Sales or Owner).
     */
    public function createTransferRequest(User $staff, array $data): RetailToWorkshopTransfer
    {
        if (!$staff->is_active || (!$staff->isOwner() && !$staff->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff can initiate retail-to-workshop transfers.');
        }

        $productId = (int) $data['product_id'];
        $quantity = max(1, (int) ($data['quantity'] ?? 1));

        /** @var Product $product */
        $product = Product::with('inventory')->findOrFail($productId);
        $retailInv = $product->inventory;

        if (!$retailInv || ($retailInv->on_hand - $retailInv->reserved) < $quantity) {
            $available = $retailInv ? ($retailInv->on_hand - $retailInv->reserved) : 0;
            throw ValidationException::withMessages([
                'quantity' => ["Insufficient available retail stock for product {$product->name}. Available: {$available}, Requested: {$quantity}"],
            ]);
        }

        $reference = $this->generateTransferReference();
        $costKobo = $staff->isOwner() ? $product->cost_price_kobo : null;

        $transfer = RetailToWorkshopTransfer::create([
            'reference' => $reference,
            'product_id' => $productId,
            'workshop_part_id' => $data['workshop_part_id'] ?? null,
            'service_job_id' => $data['service_job_id'] ?? null,
            'service_job_part_id' => $data['service_job_part_id'] ?? null,
            'quantity' => $quantity,
            'product_cost_kobo' => $costKobo,
            'status' => RetailToWorkshopTransfer::STATUS_PENDING,
            'initiated_by_id' => $staff->id,
            'notes' => trim((string) ($data['notes'] ?? '')),
        ]);

        AuditLog::create([
            'user_id' => $staff->id,
            'action' => 'retail_transfer.initiated',
            'auditable_type' => RetailToWorkshopTransfer::class,
            'auditable_id' => $transfer->id,
            'new_values' => [
                'reference' => $transfer->reference,
                'product_id' => $transfer->product_id,
                'quantity' => $transfer->quantity,
            ],
        ]);

        return $transfer;
    }

    /**
     * Owner approves transfer using deterministic lock hierarchy and atomic dual-ledger posting.
     */
    public function approveTransfer(User $owner, int $transferId): RetailToWorkshopTransfer
    {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can approve stock transfers.');
        }

        return DB::transaction(function () use ($owner, $transferId) {
            // Step 1: Claim and lock transfer record (ensures exactly-once execution)
            /** @var RetailToWorkshopTransfer $transfer */
            $transfer = RetailToWorkshopTransfer::where('id', $transferId)
                ->where('status', RetailToWorkshopTransfer::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            if (!$transfer) {
                throw ValidationException::withMessages([
                    'transfer' => ['Transfer has already been processed or does not exist.'],
                ]);
            }

            // Step 2: Deterministic lock on retail inventory
            /** @var Inventory $retailInv */
            $retailInv = Inventory::where('product_id', $transfer->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Validate retail available stock
            $retailAvailable = $retailInv->on_hand - $retailInv->reserved;
            if ($retailAvailable < $transfer->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ["Insufficient retail stock available. Required: {$transfer->quantity}, Available: {$retailAvailable}"],
                ]);
            }

            // Step 3: Deterministic lock on workshop part (if specified)
            $workshopPart = null;
            if ($transfer->workshop_part_id) {
                /** @var WorkshopPart $workshopPart */
                $workshopPart = WorkshopPart::where('id', $transfer->workshop_part_id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            // Step 4: Atomic deduction from retail inventory
            $beforeRetailOnHand = $retailInv->on_hand;
            $retailInv->on_hand -= $transfer->quantity;
            $retailInv->movement_version += 1;
            $retailInv->save();

            InventoryMovement::create([
                'product_id' => $transfer->product_id,
                'movement_type' => 'physical',
                'inventory_version' => $retailInv->movement_version,
                'delta_on_hand' => -$transfer->quantity,
                'delta_reserved' => 0,
                'before_on_hand' => $beforeRetailOnHand,
                'after_on_hand' => $retailInv->on_hand,
                'before_reserved' => $retailInv->reserved,
                'after_reserved' => $retailInv->reserved,
                'reason' => 'count_adjustment',
                'reference_id' => $transfer->reference,
                'staff_id' => $owner->id,
                'notes' => "Retail stock transferred to workshop: -{$transfer->quantity} units (Ref: {$transfer->reference})",
                'created_at' => now(),
            ]);

            // Step 5: Atomic credit to workshop inventory
            if ($workshopPart) {
                $beforeWorkshopOnHand = $workshopPart->on_hand;
                $workshopPart->on_hand += $transfer->quantity;
                $workshopPart->movement_version += 1;
                $workshopPart->save();

                WorkshopPartMovement::create([
                    'workshop_part_id' => $workshopPart->id,
                    'movement_type' => WorkshopPartMovement::TYPE_TRANSFER_FROM_RETAIL,
                    'movement_version' => $workshopPart->movement_version,
                    'delta_on_hand' => $transfer->quantity,
                    'delta_allocated' => 0,
                    'before_on_hand' => $beforeWorkshopOnHand,
                    'after_on_hand' => $workshopPart->on_hand,
                    'before_allocated' => $workshopPart->allocated,
                    'after_allocated' => $workshopPart->allocated,
                    'reason' => 'transfer_from_retail',
                    'reference_id' => $transfer->reference,
                    'staff_id' => $owner->id,
                    'service_job_id' => $transfer->service_job_id,
                    'notes' => "Stock credited from retail transfer: +{$transfer->quantity} units (Ref: {$transfer->reference})",
                    'created_at' => now(),
                ]);
            }

            // Step 6: If transferred directly to a service job part, update received counter
            if ($transfer->service_job_part_id) {
                $jobPart = ServiceJobPart::find($transfer->service_job_part_id);
                if ($jobPart) {
                    $newReceived = $jobPart->quantity_received + $transfer->quantity;
                    $jobPart->update([
                        'quantity_received' => $newReceived,
                        'source_type' => ServiceJobPart::SOURCE_RETAIL_TRANSFER,
                        'status' => ($newReceived >= $jobPart->quantity_needed) ? ServiceJobPart::STATUS_RECEIVED : $jobPart->status,
                    ]);

                    app(ServiceJobPartsService::class)->synchronizeJobStatus(
                        $jobPart->serviceJob,
                        $owner,
                        "Part received from retail transfer: {$jobPart->part_name}"
                    );
                }
            }

            // Step 7: Update transfer status
            $transfer->update([
                'status' => RetailToWorkshopTransfer::STATUS_APPROVED,
                'approved_by_id' => $owner->id,
                'approved_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'retail_transfer.approved',
                'auditable_type' => RetailToWorkshopTransfer::class,
                'auditable_id' => $transfer->id,
                'new_values' => [
                    'status' => RetailToWorkshopTransfer::STATUS_APPROVED,
                    'approved_by_id' => $owner->id,
                ],
            ]);

            return $transfer->fresh();
        });
    }

    /**
     * Owner rejects a pending transfer.
     */
    public function rejectTransfer(User $owner, int $transferId, string $rejectionReason): RetailToWorkshopTransfer
    {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can reject stock transfers.');
        }

        return DB::transaction(function () use ($owner, $transferId, $rejectionReason) {
            /** @var RetailToWorkshopTransfer $transfer */
            $transfer = RetailToWorkshopTransfer::where('id', $transferId)
                ->where('status', RetailToWorkshopTransfer::STATUS_PENDING)
                ->lockForUpdate()
                ->firstOrFail();

            $transfer->update([
                'status' => RetailToWorkshopTransfer::STATUS_REJECTED,
                'rejection_reason' => $rejectionReason,
                'approved_by_id' => $owner->id,
                'approved_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'retail_transfer.rejected',
                'auditable_type' => RetailToWorkshopTransfer::class,
                'auditable_id' => $transfer->id,
                'new_values' => [
                    'status' => RetailToWorkshopTransfer::STATUS_REJECTED,
                    'rejection_reason' => $rejectionReason,
                ],
            ]);

            return $transfer->fresh();
        });
    }

    /**
     * Owner reverses an approved transfer (compensating movements on both ledgers).
     */
    public function reverseTransfer(User $owner, int $transferId, string $reversalReason): RetailToWorkshopTransfer
    {
        if (!$owner->is_active || !$owner->isOwner()) {
            throw new AuthorizationException('SECURITY VIOLATION: Only the Business Owner can reverse stock transfers.');
        }

        return DB::transaction(function () use ($owner, $transferId, $reversalReason) {
            /** @var RetailToWorkshopTransfer $transfer */
            $transfer = RetailToWorkshopTransfer::where('id', $transferId)
                ->where('status', RetailToWorkshopTransfer::STATUS_APPROVED)
                ->lockForUpdate()
                ->firstOrFail();

            // Lock retail and workshop inventory
            $retailInv = Inventory::where('product_id', $transfer->product_id)->lockForUpdate()->firstOrFail();
            $workshopPart = $transfer->workshop_part_id
                ? WorkshopPart::where('id', $transfer->workshop_part_id)->lockForUpdate()->firstOrFail()
                : null;

            if ($workshopPart && ($workshopPart->on_hand - $workshopPart->allocated) < $transfer->quantity) {
                throw ValidationException::withMessages([
                    'transfer' => ['Cannot reverse transfer: workshop stock has already been allocated or consumed.'],
                ]);
            }

            $reversalRef = 'TRF-REV-' . substr($transfer->reference, 4);

            // 1. Credit retail inventory
            $beforeRetailOnHand = $retailInv->on_hand;
            $retailInv->on_hand += $transfer->quantity;
            $retailInv->movement_version += 1;
            $retailInv->save();

            InventoryMovement::create([
                'product_id' => $transfer->product_id,
                'movement_type' => 'physical',
                'inventory_version' => $retailInv->movement_version,
                'delta_on_hand' => $transfer->quantity,
                'delta_reserved' => 0,
                'before_on_hand' => $beforeRetailOnHand,
                'after_on_hand' => $retailInv->on_hand,
                'before_reserved' => $retailInv->reserved,
                'after_reserved' => $retailInv->reserved,
                'reason' => 'count_adjustment',
                'reference_id' => $reversalRef,
                'staff_id' => $owner->id,
                'notes' => "Reversal of transfer {$transfer->reference}: +{$transfer->quantity} units",
                'created_at' => now(),
            ]);

            // 2. Decrement workshop inventory
            if ($workshopPart) {
                $beforeWorkshopOnHand = $workshopPart->on_hand;
                $workshopPart->on_hand -= $transfer->quantity;
                $workshopPart->movement_version += 1;
                $workshopPart->save();

                WorkshopPartMovement::create([
                    'workshop_part_id' => $workshopPart->id,
                    'movement_type' => WorkshopPartMovement::TYPE_DAMAGED_WRITEOFF,
                    'movement_version' => $workshopPart->movement_version,
                    'delta_on_hand' => -$transfer->quantity,
                    'delta_allocated' => 0,
                    'before_on_hand' => $beforeWorkshopOnHand,
                    'after_on_hand' => $workshopPart->on_hand,
                    'before_allocated' => $workshopPart->allocated,
                    'after_allocated' => $workshopPart->allocated,
                    'reason' => 'transfer_reversal',
                    'reference_id' => $reversalRef,
                    'staff_id' => $owner->id,
                    'notes' => "Reversal of transfer {$transfer->reference}: -{$transfer->quantity} units",
                    'created_at' => now(),
                ]);
            }

            $transfer->update([
                'status' => RetailToWorkshopTransfer::STATUS_REVERSED,
                'reversal_reference' => $reversalRef,
                'reversed_at' => now(),
                'reversed_by_id' => $owner->id,
                'notes' => $transfer->notes . "\n[Reversal note: {$reversalReason}]",
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'retail_transfer.reversed',
                'auditable_type' => RetailToWorkshopTransfer::class,
                'auditable_id' => $transfer->id,
                'new_values' => [
                    'status' => RetailToWorkshopTransfer::STATUS_REVERSED,
                    'reversal_reference' => $reversalRef,
                ],
            ]);

            return $transfer->fresh();
        });
    }

    /**
     * Generate unique transfer reference (TRF-YYYY-XXXX).
     */
    protected function generateTransferReference(): string
    {
        $year = date('Y');
        $count = RetailToWorkshopTransfer::whereYear('created_at', $year)->count() + 1;
        $candidate = sprintf('TRF-%s-%04d', $year, $count);

        while (RetailToWorkshopTransfer::where('reference', $candidate)->exists()) {
            $count++;
            $candidate = sprintf('TRF-%s-%04d', $year, $count);
        }

        return $candidate;
    }
}
