<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DeliveryProblem;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;

class DeliveryProblemService
{
    public function __construct(
        protected OrderNotificationService $notificationService
    ) {}

    /**
     * Submit a customer/guest/counter delivery problem report.
     * Enforces single open problem per order, item ownership validation, and private file storage.
     *
     * @param  UploadedFile[]  $files
     */
    public function reportProblem(
        Order $order,
        array $data,
        array $files = [],
        ?User $actorUser = null,
        string $actorType = 'customer'
    ): DeliveryProblem {
        if ($actorUser && $actorUser->isTechnician()) {
            throw new AuthorizationException('Technicians are not authorized to report or manage order delivery problems.');
        }

        // Validate and stage private files before entering lock transaction
        $storedFiles = [];
        try {
            $limitedFiles = array_slice($files, 0, 3);
            foreach ($limitedFiles as $file) {
                if (!$file instanceof UploadedFile) {
                    continue;
                }
                if ($file->getSize() > 5 * 1024 * 1024) {
                    throw ValidationException::withMessages([
                        'evidence_files' => 'Each evidence file must not exceed 5MB.',
                    ]);
                }
                $mime = $file->getMimeType();
                if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
                    throw ValidationException::withMessages([
                        'evidence_files' => 'Evidence files must be JPG, PNG, or PDF documents.',
                    ]);
                }

                $path = $file->store("delivery_problems/{$order->id}", 'private');
                $storedFiles[] = [
                    'path' => $path,
                    'mime' => $mime,
                    'size' => $file->getSize(),
                    'original_name' => basename((string) $file->getClientOriginalName()),
                ];
            }

            return DB::transaction(function () use ($order, $data, $storedFiles, $actorUser, $actorType) {
                $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

                if (!$lockedOrder->isPaid()) {
                    throw ValidationException::withMessages([
                        'problem' => 'Delivery problems can only be reported on paid orders.',
                    ]);
                }

                if ($lockedOrder->deliveryProblems()->whereIn('status', DeliveryProblem::OPEN_STATUSES)->exists()) {
                    throw ValidationException::withMessages([
                        'problem' => 'An open delivery problem report already exists for this order and is awaiting review.',
                    ]);
                }

                if (!$lockedOrder->canReportDeliveryProblem($actorType === 'staff')) {
                    throw ValidationException::withMessages([
                        'problem' => 'A delivery or collection problem cannot be reported at this order stage.',
                    ]);
                }

                $affectedItemId = !empty($data['affected_order_item_id']) ? (int) $data['affected_order_item_id'] : null;
                if ($affectedItemId !== null) {
                    $belongs = $lockedOrder->items()->where('id', $affectedItemId)->exists();
                    if (!$belongs) {
                        throw ValidationException::withMessages([
                            'affected_order_item_id' => 'Selected item does not belong to this order.',
                        ]);
                    }
                }

                $reference = $this->generateUniqueReference();

                $problem = DeliveryProblem::create([
                    'reference' => $reference,
                    'order_id' => $lockedOrder->id,
                    'affected_order_item_id' => $affectedItemId,
                    'submitted_by_user_id' => $actorUser?->id,
                    'submitted_by_actor_type' => $actorType,
                    'problem_type' => $data['problem_type'],
                    'description' => trim((string) $data['description']),
                    'evidence_paths' => !empty($storedFiles) ? $storedFiles : null,
                    'status' => DeliveryProblem::STATUS_REPORTED,
                ]);

                $actorRole = $actorUser?->isStaff()
                    ? ($actorUser->role?->name ?? 'staff')
                    : $actorType;

                $lockedOrder->recordStatusHistory(
                    'problem',
                    $lockedOrder->fulfilment_status,
                    $lockedOrder->fulfilment_status,
                    $actorRole,
                    "Delivery problem reported ({$problem->reference}): {$problem->problem_type_label}.",
                    "Problem submitted by {$actorType} — {$problem->description}",
                    $actorUser?->id
                );

                AuditLog::record(
                    'order.delivery_problem_reported',
                    $lockedOrder,
                    null,
                    [
                        'problem_reference' => $problem->reference,
                        'problem_type' => $problem->problem_type,
                        'evidence_count' => count($storedFiles),
                        'actor_type' => $actorType,
                    ],
                    $actorUser?->id
                );

                $this->notificationService->notifyDeliveryProblemReported($lockedOrder, $problem);

                return $problem;
            });
        } catch (\Throwable $e) {
            foreach ($storedFiles as $item) {
                Storage::disk('private')->delete($item['path']);
            }
            throw $e;
        }
    }

    /**
     * Triage a reported delivery/collection problem.
     * Strictly Owner/Sales only; never duplicates stock deduction on redelivery,
     * never silently swaps products, and never auto-refunds or bypasses Owner refund approval.
     */
    public function triageProblem(DeliveryProblem $problem, array $data, User $staffUser): DeliveryProblem
    {
        if (!$staffUser->is_active || (!$staffUser->isOwner() && !$staffUser->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff may triage delivery problems.');
        }

        return DB::transaction(function () use ($problem, $data, $staffUser) {
            $lockedProblem = DeliveryProblem::where('id', $problem->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::where('id', $lockedProblem->order_id)->lockForUpdate()->firstOrFail();

            if (!$lockedProblem->isOpen()) {
                throw new LogicException("Problem report [{$lockedProblem->reference}] is already {$lockedProblem->status} and cannot be re-triaged.");
            }

            $decision = $data['triage_decision'];
            $roleName = $staffUser->role?->name ?? 'staff';
            $affectedItemId = !empty($data['affected_order_item_id'])
                ? (int) $data['affected_order_item_id']
                : $lockedProblem->affected_order_item_id;

            if ($affectedItemId !== null && !$lockedOrder->items()->where('id', $affectedItemId)->exists()) {
                throw ValidationException::withMessages([
                    'affected_order_item_id' => 'Affected item does not belong to this order.',
                ]);
            }

            $customerNote = trim((string) $data['customer_resolution_note']);
            $internalNote = trim((string) $data['triage_notes']);

            if ($decision === DeliveryProblem::DECISION_REDELIVER) {
                if ($lockedOrder->fulfilment_type !== 'delivery') {
                    throw ValidationException::withMessages([
                        'triage_decision' => 'Redeliver triage applies to delivery orders only. Use collection counter resolution for pickup orders.',
                    ]);
                }

                $fromStatus = $lockedOrder->fulfilment_status;

                // Initiate a redelivery fulfilment cycle WITHOUT duplicating physical inventory deduction.
                $lockedOrder->fulfilment_cycle = 'redelivery';
                $lockedOrder->redelivery_count += 1;
                $lockedOrder->fulfilment_status = Order::FULFILMENT_PROCESSING;
                $lockedOrder->is_delayed = false;
                $lockedOrder->save();

                // Reset line-item pick checklist for physical re-pick verification without mutating inventory levels
                $lockedOrder->items()->update(['picked_quantity' => 0]);

                $lockedProblem->status = DeliveryProblem::STATUS_TRIAGE_REDELIVER;

                $lockedOrder->recordStatusHistory(
                    'problem',
                    $fromStatus,
                    Order::FULFILMENT_PROCESSING,
                    $roleName,
                    "Problem {$lockedProblem->reference} triaged for redelivery (Attempt/Cycle #{$lockedOrder->redelivery_count}): {$customerNote}",
                    "Redeliver triage by {$staffUser->name} (stock remains deducted cleanly — zero duplicate deduction). Notes: {$internalNote}",
                    $staffUser->id
                );
            } elseif ($decision === DeliveryProblem::DECISION_REPLACE) {
                // Critical Gate Safeguard:
                // - Never silently substitute a different SKU/product
                // - Never auto-ship or auto-deduct unapproved replacement stock
                // Hold replacement task pending item return/inspection and Owner-approved stock movement/policy sign-off.
                $lockedProblem->status = DeliveryProblem::STATUS_TRIAGE_REPLACE;

                $lockedOrder->recordStatusHistory(
                    'problem',
                    $lockedOrder->fulfilment_status,
                    $lockedOrder->fulfilment_status,
                    $roleName,
                    "Replacement review opened for problem {$lockedProblem->reference}: {$customerNote}",
                    "Replace triage recorded by {$staffUser->name} (no silent product swap or auto stock deduction; held for return inspection / Owner stock authorization). Notes: {$internalNote}",
                    $staffUser->id
                );
            } elseif ($decision === DeliveryProblem::DECISION_REFUND) {
                // Critical Gate & REFUND-EXECUTION-SPEC Safeguard:
                // - Never mark payment_status as refunded/partially_refunded automatically
                // - Never execute bank transfer or bypass Owner verification/approval & customer bank destination
                $lockedProblem->status = DeliveryProblem::STATUS_TRIAGE_REFUND;

                $lockedOrder->recordStatusHistory(
                    'problem',
                    $lockedOrder->fulfilment_status,
                    $lockedOrder->fulfilment_status,
                    $roleName,
                    "Problem {$lockedProblem->reference} escalated for formal Refund Workflow review: {$customerNote}",
                    "Refund workflow escalation recorded by {$staffUser->name} (awaiting customer bank destination & Owner verification/execution — no auto-refund). Notes: {$internalNote}",
                    $staffUser->id
                );
            } else {
                // Investigate
                $lockedProblem->status = DeliveryProblem::STATUS_INVESTIGATING;

                $lockedOrder->recordStatusHistory(
                    'problem',
                    $lockedOrder->fulfilment_status,
                    $lockedOrder->fulfilment_status,
                    $roleName,
                    "Investigation opened for problem {$lockedProblem->reference}: {$customerNote}",
                    "Investigation note by {$staffUser->name}: {$internalNote}",
                    $staffUser->id
                );
            }

            $lockedProblem->affected_order_item_id = $affectedItemId;
            $lockedProblem->triage_decision = $decision;
            $lockedProblem->triage_notes = $internalNote;
            $lockedProblem->customer_resolution_note = $customerNote;
            $lockedProblem->triaged_by_user_id = $staffUser->id;
            $lockedProblem->triaged_at = now();
            $lockedProblem->save();

            AuditLog::record(
                "order.delivery_problem_triaged_{$decision}",
                $lockedOrder,
                null,
                [
                    'problem_reference' => $lockedProblem->reference,
                    'decision' => $decision,
                    'problem_status' => $lockedProblem->status,
                    'affected_order_item_id' => $affectedItemId,
                    'payment_status_unchanged' => $lockedOrder->payment_status,
                ],
                $staffUser->id
            );

            $this->notificationService->notifyDeliveryProblemTriaged($lockedOrder, $lockedProblem);

            return $lockedProblem;
        });
    }

    /**
     * Resolve an open problem report once its follow-up task is completed.
     * Preserves the problem record on the order history permanently and never mutates payment/stock directly.
     */
    public function resolveProblem(DeliveryProblem $problem, array $data, User $staffUser): DeliveryProblem
    {
        if (!$staffUser->is_active || (!$staffUser->isOwner() && !$staffUser->isSales())) {
            throw new AuthorizationException('Only active Owner or Sales staff may resolve delivery problems.');
        }

        return DB::transaction(function () use ($problem, $data, $staffUser) {
            $lockedProblem = DeliveryProblem::where('id', $problem->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = Order::where('id', $lockedProblem->order_id)->lockForUpdate()->firstOrFail();

            if (!$lockedProblem->isOpen()) {
                throw new LogicException("Problem report [{$lockedProblem->reference}] is already {$lockedProblem->status}.");
            }

            $customerNote = trim((string) ($data['customer_resolution_note'] ?? 'Delivery problem case has been resolved.'));
            $internalNote = trim((string) ($data['triage_notes'] ?? 'Resolved by staff.'));

            $lockedProblem->status = DeliveryProblem::STATUS_RESOLVED;
            $lockedProblem->customer_resolution_note = $customerNote;
            if (!empty($data['triage_notes'])) {
                $lockedProblem->triage_notes = trim(
                    ($lockedProblem->triage_notes ? $lockedProblem->triage_notes . "\n" : '')
                    . "[Resolved by {$staffUser->name}]: {$internalNote}"
                );
            }
            $lockedProblem->resolved_by_user_id = $staffUser->id;
            $lockedProblem->resolved_at = now();
            $lockedProblem->save();

            $lockedOrder->recordStatusHistory(
                'problem',
                $lockedOrder->fulfilment_status,
                $lockedOrder->fulfilment_status,
                $staffUser->role?->name ?? 'staff',
                "Problem {$lockedProblem->reference} resolved: {$customerNote}",
                $internalNote,
                $staffUser->id
            );

            AuditLog::record(
                'order.delivery_problem_resolved',
                $lockedOrder,
                null,
                [
                    'problem_reference' => $lockedProblem->reference,
                    'prior_decision' => $lockedProblem->triage_decision,
                ],
                $staffUser->id
            );

            $this->notificationService->notifyDeliveryProblemTriaged($lockedOrder, $lockedProblem);

            return $lockedProblem;
        });
    }

    protected function generateUniqueReference(): string
    {
        $year = now('Africa/Lagos')->format('Y');
        $prefix = "PRB-{$year}-";

        $latest = DeliveryProblem::where('reference', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->orderBy('id', 'desc')
            ->value('reference');

        $nextNumber = 1;
        if ($latest && preg_match('/^PRB-\d{4}-(\d+)$/', $latest, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        }

        return sprintf('%s%05d', $prefix, $nextNumber);
    }
}
