<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\ServiceEstimateItem;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\ServiceJobStatusHistory;
use App\Models\ServicePartReceipt;
use App\Models\User;
use App\Models\WorkshopPart;
use App\Models\WorkshopPartMovement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class ServiceJobPartsService
{
    public function __construct(
        protected ?WorkshopPartsService $workshopPartsService = null
    ) {
        $this->workshopPartsService = $workshopPartsService ?? app(WorkshopPartsService::class);
    }

    /**
     * Request a part on a service job (Technician assigned-jobs-only, or Owner/Sales).
     */
    public function requestPart(User $staff, ServiceJob $job, array $data): ServiceJobPart
    {
        if (!$staff->is_active) {
            throw new AuthorizationException('Inactive staff cannot request parts.');
        }

        // Strict role isolation: Technicians can ONLY request parts on assigned jobs
        if ($staff->isTechnician() && $job->assigned_technician_id !== $staff->id) {
            throw new AuthorizationException('SECURITY VIOLATION: Technicians can only request parts for their assigned jobs.');
        }

        if (!$staff->isTechnician() && !$staff->isOwner() && !$staff->isSales()) {
            throw new AuthorizationException('Unauthorized role for requesting service parts.');
        }

        $quantityNeeded = max(1, (int) ($data['quantity_needed'] ?? 1));

        return DB::transaction(function () use ($staff, $job, $data, $quantityNeeded) {
            $part = ServiceJobPart::create([
                'service_job_id' => $job->id,
                'service_estimate_item_id' => $data['service_estimate_item_id'] ?? null,
                'stocked_part_id' => $data['stocked_part_id'] ?? null,
                'part_name' => trim((string) $data['part_name']),
                'spec_compatibility' => trim((string) ($data['spec_compatibility'] ?? '')),
                'quantity_needed' => $quantityNeeded,
                'quantity_allocated' => 0,
                'quantity_received' => 0,
                'quantity_fitted' => 0,
                'quantity_returned' => 0,
                'status' => ServiceJobPart::STATUS_NEEDED,
                'source_type' => $data['source_type'] ?? ServiceJobPart::SOURCE_WORKSHOP_STOCK,
                'requested_by_id' => $staff->id,
                'requested_at' => now(),
                'customer_summary_reason' => trim((string) ($data['customer_summary_reason'] ?? '')),
            ]);

            AuditLog::create([
                'user_id' => $staff->id,
                'action' => 'service_job_part.requested',
                'auditable_type' => ServiceJobPart::class,
                'auditable_id' => $part->id,
                'service_job_id' => $job->id,
                'new_values' => [
                    'part_name' => $part->part_name,
                    'quantity_needed' => $part->quantity_needed,
                ],
            ]);

            // Transition job to awaiting_parts if needed
            $this->synchronizeJobStatus($job, $staff, "Part requested: {$part->part_name}");

            return $part;
        });
    }

    /**
     * Allocate a stocked workshop part to a service job (Owner or Sales).
     */
    public function allocateStockedPart(
        User $staff,
        ServiceJob $job,
        ServiceJobPart $jobPart,
        int $workshopPartId,
        int $quantity
    ): ServiceJobPart {
        if (!$staff->is_active || (!$staff->isOwner() && !$staff->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff can allocate stocked parts.');
        }

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => ['Allocation quantity must be at least 1 unit.']]);
        }

        return DB::transaction(function () use ($staff, $job, $jobPart, $workshopPartId, $quantity) {
            /** @var WorkshopPart $part */
            $part = WorkshopPart::where('id', $workshopPartId)->lockForUpdate()->firstOrFail();

            $available = $part->on_hand - $part->allocated;
            if ($available < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ["Insufficient available workshop stock. Available: {$available}, Requested: {$quantity}"],
                ]);
            }

            $beforeOnHand = $part->on_hand;
            $beforeAllocated = $part->allocated;

            $part->allocated += $quantity;
            $part->movement_version += 1;
            $part->save();

            WorkshopPartMovement::create([
                'workshop_part_id' => $part->id,
                'movement_type' => WorkshopPartMovement::TYPE_JOB_ALLOCATION,
                'movement_version' => $part->movement_version,
                'delta_on_hand' => 0,
                'delta_allocated' => $quantity,
                'before_on_hand' => $beforeOnHand,
                'after_on_hand' => $part->on_hand,
                'before_allocated' => $beforeAllocated,
                'after_allocated' => $part->allocated,
                'reason' => "Allocated to service job {$job->reference}",
                'reference_id' => $job->reference,
                'staff_id' => $staff->id,
                'service_job_id' => $job->id,
                'notes' => "Reserved {$quantity} unit(s) of {$part->name} for job {$job->reference}",
                'created_at' => now(),
            ]);

            $jobPart->update([
                'stocked_part_id' => $part->id,
                'quantity_allocated' => $jobPart->quantity_allocated + $quantity,
                'status' => ServiceJobPart::STATUS_ALLOCATED,
                'source_type' => ServiceJobPart::SOURCE_WORKSHOP_STOCK,
            ]);

            AuditLog::create([
                'user_id' => $staff->id,
                'action' => 'service_job_part.allocated',
                'auditable_type' => ServiceJobPart::class,
                'auditable_id' => $jobPart->id,
                'service_job_id' => $job->id,
                'new_values' => [
                    'stocked_part_id' => $part->id,
                    'quantity_allocated' => $quantity,
                ],
            ]);

            // Re-evaluate job status: if all parts ready, return to in_repair
            $this->synchronizeJobStatus($job, $staff, "Part allocated from workshop stock: {$part->name}");

            return $jobPart->fresh();
        });
    }

    /**
     * Record an external supplier purchase order for a required part (Owner or Sales).
     */
    public function recordSupplierOrder(
        User $staff,
        ServiceJob $job,
        ServiceJobPart $jobPart,
        array $orderData
    ): ServiceJobPart {
        if (!$staff->is_active || (!$staff->isOwner() && !$staff->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff can record parts orders.');
        }

        $supplierCost = $staff->isOwner() ? ($orderData['supplier_cost_kobo'] ?? null) : null;

        $jobPart->update([
            'supplier_name' => trim((string) ($orderData['supplier_name'] ?? '')),
            'order_reference' => trim((string) ($orderData['order_reference'] ?? '')),
            'supplier_cost_kobo' => $supplierCost,
            'source_type' => ServiceJobPart::SOURCE_SUPPLIER_ORDER,
            'status' => ServiceJobPart::STATUS_ORDERED,
            'ordered_at' => now(),
            'ordered_by_id' => $staff->id,
        ]);

        AuditLog::create([
            'user_id' => $staff->id,
            'action' => 'service_job_part.ordered',
            'auditable_type' => ServiceJobPart::class,
            'auditable_id' => $jobPart->id,
            'service_job_id' => $job->id,
            'new_values' => [
                'supplier_name' => $jobPart->supplier_name,
                'order_reference' => $jobPart->order_reference,
            ],
        ]);

        $this->synchronizeJobStatus($job, $staff, "Part ordered from supplier: {$jobPart->supplier_name}");

        return $jobPart->fresh();
    }

    /**
     * POL-3.3-01: Three-stage receiving inspection.
     * Only accepted quantities enter usable stock; damaged/wrong-spec items post zero stock.
     */
    public function recordReceivingInspection(
        User $staff,
        ServiceJobPart $jobPart,
        array $inspectionData
    ): ServicePartReceipt {
        if (!$staff->is_active || (!$staff->isOwner() && !$staff->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff can record receiving inspections.');
        }

        $qtyReceived = max(1, (int) ($inspectionData['quantity_received'] ?? 1));
        $condition = $inspectionData['condition_check'] ?? ServicePartReceipt::CONDITION_MATCHES_SPEC;

        if (!in_array($condition, ServicePartReceipt::CONDITIONS, true)) {
            throw ValidationException::withMessages(['condition_check' => ['Invalid inspection condition check.']]);
        }

        // POL-3.3-01: Calculate accepted vs rejected
        $qtyAccepted = 0;
        $qtyRejected = 0;

        if ($condition === ServicePartReceipt::CONDITION_MATCHES_SPEC) {
            $qtyAccepted = $qtyReceived;
            $qtyRejected = 0;
        } elseif (in_array($condition, [ServicePartReceipt::CONDITION_WRONG_SPEC, ServicePartReceipt::CONDITION_DAMAGED], true)) {
            $qtyAccepted = 0;
            $qtyRejected = $qtyReceived;

            if (empty($inspectionData['defect_notes'])) {
                throw ValidationException::withMessages([
                    'defect_notes' => ['Defect notes are mandatory when receiving damaged or incorrect-spec parts.'],
                ]);
            }
        } elseif ($condition === ServicePartReceipt::CONDITION_SHORT_QUANTITY) {
            $qtyAccepted = max(0, min($qtyReceived, (int) ($inspectionData['quantity_accepted'] ?? $qtyReceived)));
            $qtyRejected = $qtyReceived - $qtyAccepted;
        }

        $supplierCost = $staff->isOwner() ? ($inspectionData['supplier_cost_kobo'] ?? null) : null;

        return DB::transaction(function () use ($staff, $jobPart, $qtyReceived, $qtyAccepted, $qtyRejected, $condition, $inspectionData, $supplierCost) {
            $receipt = ServicePartReceipt::create([
                'service_job_part_id' => $jobPart->id,
                'stocked_part_id' => $jobPart->stocked_part_id,
                'quantity_received' => $qtyReceived,
                'quantity_accepted' => $qtyAccepted,
                'quantity_rejected' => $qtyRejected,
                'condition_check' => $condition,
                'defect_notes' => $inspectionData['defect_notes'] ?? null,
                'action_taken' => $inspectionData['action_taken'] ?? null,
                'supplier_name' => $jobPart->supplier_name,
                'supplier_invoice_ref' => $inspectionData['supplier_invoice_ref'] ?? null,
                'supplier_cost_kobo' => $supplierCost,
                'received_by_id' => $staff->id,
                'received_at' => now(),
            ]);

            // Only accepted stock updates the job part's received counter
            if ($qtyAccepted > 0) {
                $newReceived = $jobPart->quantity_received + $qtyAccepted;
                $newStatus = ($newReceived >= $jobPart->quantity_needed)
                    ? ServiceJobPart::STATUS_RECEIVED
                    : $jobPart->status;

                $jobPart->update([
                    'quantity_received' => $newReceived,
                    'status' => $newStatus,
                ]);
            }

            AuditLog::create([
                'user_id' => $staff->id,
                'action' => 'service_job_part.received_inspected',
                'auditable_type' => ServicePartReceipt::class,
                'auditable_id' => $receipt->id,
                'service_job_id' => $jobPart->service_job_id,
                'new_values' => [
                    'condition_check' => $condition,
                    'quantity_received' => $qtyReceived,
                    'quantity_accepted' => $qtyAccepted,
                    'quantity_rejected' => $qtyRejected,
                ],
            ]);

            // If job requirements are fully satisfied, return to in_repair
            $this->synchronizeJobStatus($jobPart->serviceJob, $staff, "Part received and inspected: {$jobPart->part_name} ({$condition})");

            return $receipt;
        });
    }

    /**
     * Mark a part physically fitted into the device.
     * Enforces Supplementary Estimate Gate and performs atomic stock consumption.
     */
    public function markPartFitted(
        User $staff,
        ServiceJob $job,
        ServiceJobPart $jobPart,
        int $quantity = 1
    ): ServiceJobPart {
        if (!$staff->is_active) {
            throw new AuthorizationException('Inactive staff cannot mark parts fitted.');
        }

        // Strict role isolation: Technicians can ONLY fit parts on assigned jobs
        if ($staff->isTechnician() && $job->assigned_technician_id !== $staff->id) {
            throw new AuthorizationException('SECURITY VIOLATION: Technicians can only fit parts for their assigned jobs.');
        }

        if (!$staff->isTechnician() && !$staff->isOwner() && !$staff->isSales()) {
            throw new AuthorizationException('Unauthorized role for fitting service parts.');
        }

        // Invariant: Part must be in allocated or received status
        if (!$jobPart->isReadyToFit()) {
            throw ValidationException::withMessages([
                'part' => ["Part {$jobPart->part_name} is in status '{$jobPart->status}' and cannot be fitted until allocated or received."],
            ]);
        }

        // Supplementary Estimate Gate: Part must be covered by approved estimate
        $this->validateSupplementaryEstimateCovered($job, $jobPart);

        return DB::transaction(function () use ($staff, $job, $jobPart, $quantity) {
            // If drawn from workshop stocked parts, perform simultaneous atomic consumption
            if ($jobPart->stocked_part_id) {
                /** @var WorkshopPart $part */
                $part = WorkshopPart::where('id', $jobPart->stocked_part_id)->lockForUpdate()->firstOrFail();

                if ($part->allocated < $quantity || $part->on_hand < $quantity) {
                    throw new LogicException(
                        "Cannot fit part: allocated ({$part->allocated}) or on_hand ({$part->on_hand}) less than quantity ({$quantity})"
                    );
                }

                $beforeOnHand = $part->on_hand;
                $beforeAllocated = $part->allocated;

                // Simultaneous decrement: Available stock is NOT double-decremented!
                $part->on_hand -= $quantity;
                $part->allocated -= $quantity;
                $part->movement_version += 1;
                $part->save();

                WorkshopPartMovement::create([
                    'workshop_part_id' => $part->id,
                    'movement_type' => WorkshopPartMovement::TYPE_JOB_FITTED,
                    'movement_version' => $part->movement_version,
                    'delta_on_hand' => -$quantity,
                    'delta_allocated' => -$quantity,
                    'before_on_hand' => $beforeOnHand,
                    'after_on_hand' => $part->on_hand,
                    'before_allocated' => $beforeAllocated,
                    'after_allocated' => $part->allocated,
                    'reason' => "Part fitted into customer device on job {$job->reference}",
                    'reference_id' => $job->reference,
                    'staff_id' => $staff->id,
                    'service_job_id' => $job->id,
                    'notes' => "Fitted {$quantity} unit(s) of {$part->name} into job {$job->reference}",
                    'created_at' => now(),
                ]);

                // Check low-stock alert against on_hand
                $this->workshopPartsService->evaluateStock($part);
            }

            $newFitted = $jobPart->quantity_fitted + $quantity;
            $isFullyFitted = $newFitted >= $jobPart->quantity_needed;

            $jobPart->update([
                'quantity_fitted' => $newFitted,
                'status' => $isFullyFitted ? ServiceJobPart::STATUS_FITTED : $jobPart->status,
                'fitted_at' => now(),
                'fitted_by_id' => $staff->id,
            ]);

            AuditLog::create([
                'user_id' => $staff->id,
                'action' => 'service_job_part.fitted',
                'auditable_type' => ServiceJobPart::class,
                'auditable_id' => $jobPart->id,
                'service_job_id' => $job->id,
                'new_values' => [
                    'quantity_fitted' => $quantity,
                    'fitted_by_id' => $staff->id,
                ],
            ]);

            return $jobPart->fresh();
        });
    }

    /**
     * Remove / cancel a part requirement (Owner or Sales). Releases reserved stock.
     */
    public function removePart(User $staff, ServiceJob $job, ServiceJobPart $jobPart, string $reason): ServiceJobPart
    {
        if (!$staff->is_active || (!$staff->isOwner() && !$staff->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff can cancel part requirements.');
        }

        return DB::transaction(function () use ($staff, $job, $jobPart, $reason) {
            // If part had allocated stock, release it back to available
            if ($jobPart->stocked_part_id && $jobPart->quantity_allocated > 0) {
                /** @var WorkshopPart $part */
                $part = WorkshopPart::where('id', $jobPart->stocked_part_id)->lockForUpdate()->firstOrFail();

                $beforeOnHand = $part->on_hand;
                $beforeAllocated = $part->allocated;

                $releaseQty = $jobPart->quantity_allocated;
                $part->allocated = max(0, $part->allocated - $releaseQty);
                $part->movement_version += 1;
                $part->save();

                WorkshopPartMovement::create([
                    'workshop_part_id' => $part->id,
                    'movement_type' => WorkshopPartMovement::TYPE_JOB_DEALLOCATION,
                    'movement_version' => $part->movement_version,
                    'delta_on_hand' => 0,
                    'delta_allocated' => -$releaseQty,
                    'before_on_hand' => $beforeOnHand,
                    'after_on_hand' => $part->on_hand,
                    'before_allocated' => $beforeAllocated,
                    'after_allocated' => $part->allocated,
                    'reason' => "Allocation released upon part removal for job {$job->reference}",
                    'reference_id' => $job->reference,
                    'staff_id' => $staff->id,
                    'service_job_id' => $job->id,
                    'notes' => "Released {$releaseQty} unit(s) back to available stock. Reason: {$reason}",
                    'created_at' => now(),
                ]);
            }

            $jobPart->update([
                'status' => ServiceJobPart::STATUS_REMOVED,
                'removal_reason' => $reason,
                'removed_by_id' => $staff->id,
                'removed_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $staff->id,
                'action' => 'service_job_part.removed',
                'auditable_type' => ServiceJobPart::class,
                'auditable_id' => $jobPart->id,
                'service_job_id' => $job->id,
                'new_values' => ['removal_reason' => $reason],
            ]);

            $this->synchronizeJobStatus($job, $staff, "Part requirement removed: {$jobPart->part_name}");

            return $jobPart->fresh();
        });
    }

    /**
     * Synchronize job status between awaiting_parts and in_repair.
     */
    public function synchronizeJobStatus(ServiceJob $job, ?User $actor = null, ?string $reason = null): void
    {
        $hasUnsatisfied = $job->hasUnsatisfiedParts();

        if ($hasUnsatisfied && $job->status !== ServiceJob::STATUS_AWAITING_PARTS) {
            $fromStatus = $job->status;
            $job->update(['status' => ServiceJob::STATUS_AWAITING_PARTS]);

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => ServiceJob::STATUS_AWAITING_PARTS,
                'staff_id' => $actor?->id,
                'customer_note' => 'Your device is awaiting replacement components before repair work continues.',
                'internal_note' => $reason ?? 'Automated transition: pending needed or ordered repair parts.',
            ]);
        } elseif (!$hasUnsatisfied && $job->status === ServiceJob::STATUS_AWAITING_PARTS) {
            // All required parts are allocated, received, or fitted
            $fromStatus = $job->status;
            $job->update(['status' => ServiceJob::STATUS_IN_REPAIR]);

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => ServiceJob::STATUS_IN_REPAIR,
                'staff_id' => $actor?->id,
                'customer_note' => 'All necessary replacement parts have been received. Repair work has resumed.',
                'internal_note' => $reason ?? 'Automated transition: all required parts fulfilled.',
            ]);
        }
    }

    /**
     * Supplementary estimate gate validation.
     */
    protected function validateSupplementaryEstimateCovered(ServiceJob $job, ServiceJobPart $jobPart): void
    {
        // If linked directly to an approved estimate item, it is covered
        if ($jobPart->service_estimate_item_id) {
            $estimateItem = ServiceEstimateItem::find($jobPart->service_estimate_item_id);
            if ($estimateItem && $estimateItem->estimate?->isApproved()) {
                return;
            }
        }

        // Check if an approved estimate has an unlinked part line matching this description
        $approvedEstimate = $job->estimates()->where('status', 'approved')->latest('version')->first();
        if ($approvedEstimate) {
            $matchingItem = $approvedEstimate->items()
                ->where('item_type', ServiceEstimateItem::TYPE_PART)
                ->where('description', 'like', '%' . $jobPart->part_name . '%')
                ->first();

            if ($matchingItem) {
                // Associate with the matching estimate item
                $jobPart->update(['service_estimate_item_id' => $matchingItem->id]);
                return;
            }
        }

        // If part is not in approved estimate and would increase customer charges, block fitting
        throw ValidationException::withMessages([
            'part' => [
                "Part '{$jobPart->part_name}' is not covered by an approved customer estimate. Fitting unquoted parts requires customer approval of a supplementary estimate first."
            ],
        ]);
    }
}
