<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DeliveryProblem;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderCollectionCode;
use App\Models\OrderHandover;
use App\Models\OrderItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class OrderFulfilmentService
{
    public const DELAY_REASONS = [
        'stock_picking' => 'Stock / picking delay',
        'courier_transport' => 'Courier / transport delay',
        'customer_unavailable' => 'Customer unavailable',
        'weather_road' => 'Weather / road issue',
        'other' => 'Other delay reason',
    ];

    public function __construct(
        protected OrderCollectionCodeService $collectionCodeService,
        protected ?OrderNotificationService $notificationService = null
    ) {
        $this->notificationService ??= app(OrderNotificationService::class);
    }

    /**
     * Start the warehouse picking process for a verified paid order.
     */
    public function startPicking(Order $order, User $staffUser): Order
    {
        if (!$order->canStartPicking()) {
            throw new LogicException("Order [{$order->reference}] is not eligible to start picking.");
        }

        $order->fulfilment_status = Order::FULFILMENT_PICKING;
        $order->save();

        $order->recordStatusHistory(
            'fulfilment',
            Order::FULFILMENT_PROCESSING,
            Order::FULFILMENT_PICKING,
            $staffUser->role?->name ?? 'staff',
            'Order items are being picked from warehouse inventory.',
            'Staff initiated picking.',
            $staffUser->id
        );

        AuditLog::record(
            'order.fulfilment_picking_started',
            $order,
            null,
            ['reference' => $order->reference],
            $staffUser->id
        );

        return $order;
    }

    /**
     * Record picking progress for a specific line item.
     */
    public function recordItemPick(Order $order, int $itemId, int $pickedQty, User $staffUser): OrderItem
    {
        if ($order->fulfilment_status !== Order::FULFILMENT_PICKING) {
            throw new LogicException("Cannot update picked quantities when order is not in picking status.");
        }

        $item = $order->items()->where('id', $itemId)->firstOrFail();

        if ($pickedQty < 0 || $pickedQty > $item->quantity) {
            throw new LogicException("Picked quantity [{$pickedQty}] exceeds line item quantity [{$item->quantity}].");
        }

        $item->picked_quantity = $pickedQty;
        $item->save();

        AuditLog::record(
            'order.item_picked',
            $order,
            null,
            [
                'order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'picked_quantity' => $pickedQty,
                'total_quantity' => $item->quantity,
            ],
            $staffUser->id
        );

        return $item;
    }

    /**
     * Pack an order once all line items are fully picked.
     */
    public function packOrder(Order $order, User $staffUser): Order
    {
        if (!$order->canPack()) {
            throw new LogicException("Order [{$order->reference}] cannot be packed. All items must be fully picked.");
        }

        $order->fulfilment_status = Order::FULFILMENT_PACKED;
        $order->save();

        $order->recordStatusHistory(
            'fulfilment',
            Order::FULFILMENT_PICKING,
            Order::FULFILMENT_PACKED,
            $staffUser->role?->name ?? 'staff',
            'All items have been picked and packed securely.',
            'Warehouse staff marked order packed.',
            $staffUser->id
        );

        AuditLog::record(
            'order.fulfilment_packed',
            $order,
            null,
            ['reference' => $order->reference],
            $staffUser->id
        );

        return $order;
    }

    /**
     * Mark an order ready for collection or courier dispatch.
     */
    public function markReady(Order $order, User $staffUser): Order
    {
        if (!$order->canMarkReady()) {
            throw new LogicException("Order [{$order->reference}] must be in packed status before being marked ready.");
        }

        if ($order->fulfilment_type === 'collection') {
            $order->fulfilment_status = Order::FULFILMENT_READY_FOR_COLLECTION;
            $order->ready_for_collection_at ??= now();
            $order->save();

            // Generate dedicated collection code
            $this->collectionCodeService->generateForOrder($order, $staffUser);

            $order->recordStatusHistory(
                'fulfilment',
                Order::FULFILMENT_PACKED,
                Order::FULFILMENT_READY_FOR_COLLECTION,
                $staffUser->role?->name ?? 'staff',
                'Your order is ready for pickup at our ASATECHUB Kaduna Centre. Please present your 6-digit collection code.',
                'Order staged for customer pickup. Collection code generated.',
                $staffUser->id
            );
        } else {
            $order->fulfilment_status = Order::FULFILMENT_READY;
            $order->save();

            $order->recordStatusHistory(
                'fulfilment',
                Order::FULFILMENT_PACKED,
                Order::FULFILMENT_READY,
                $staffUser->role?->name ?? 'staff',
                'Your order is packed and staged for courier handover.',
                'Order staged for courier dispatch.',
                $staffUser->id
            );
        }

        AuditLog::record(
            'order.fulfilment_ready',
            $order,
            null,
            [
                'reference' => $order->reference,
                'fulfilment_type' => $order->fulfilment_type,
                'fulfilment_status' => $order->fulfilment_status,
            ],
            $staffUser->id
        );

        return $order;
    }

    /**
     * Dispatch a delivery order to the courier, executing physical inventory deduction on initial dispatch
     * while strictly preventing duplicate inventory deduction on redelivery cycles.
     */
    public function dispatchDeliveryOrder(Order $order, array $data, User $staffUser): Order
    {
        return DB::transaction(function () use ($order, $data, $staffUser) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if (!$lockedOrder->canDispatch()) {
                throw new LogicException("Order [{$lockedOrder->reference}] is not eligible for courier dispatch.");
            }

            $fromStatus = $lockedOrder->fulfilment_status;
            $isRedeliveryCycle = $lockedOrder->stock_reservation_status === Order::STOCK_DEDUCTED
                && $lockedOrder->fulfilment_cycle === 'redelivery';

            if (!$isRedeliveryCycle) {
                // Lock inventories in canonical numerical order (Deadlock Prevention)
                $productIds = $lockedOrder->items->pluck('product_id')->unique()->sort()->values()->all();
                $inventories = Inventory::whereIn('product_id', $productIds)
                    ->orderBy('product_id', 'asc')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('product_id');

                // Non-negativity assertions
                foreach ($lockedOrder->items as $item) {
                    $inv = $inventories->get($item->product_id);
                    if (!$inv || $inv->on_hand < $item->quantity || $inv->reserved < $item->quantity) {
                        throw new LogicException("Insufficient inventory on hand/reserved for product ID {$item->product_id}.");
                    }
                }

                // Execute atomic inventory deduction
                foreach ($lockedOrder->items as $item) {
                    $inv = $inventories->get($item->product_id);
                    $beforeOnHand = $inv->on_hand;
                    $beforeReserved = $inv->reserved;

                    $inv->movement_version += 1;
                    $inv->on_hand -= $item->quantity;
                    $inv->reserved -= $item->quantity;
                    $inv->save();

                    InventoryMovement::create([
                        'product_id' => $item->product_id,
                        'movement_type' => 'physical',
                        'inventory_version' => $inv->movement_version,
                        'delta_on_hand' => -$item->quantity,
                        'delta_reserved' => -$item->quantity,
                        'before_on_hand' => $beforeOnHand,
                        'after_on_hand' => $inv->on_hand,
                        'before_reserved' => $beforeReserved,
                        'after_reserved' => $inv->reserved,
                        'reason' => 'order_fulfilled',
                        'reference_id' => $lockedOrder->reference,
                        'staff_id' => $staffUser->id,
                        'notes' => "Courier dispatch for order {$lockedOrder->reference}",
                        'created_at' => now(),
                    ]);
                }
            }

            $promisedEta = !empty($data['promised_eta'])
                ? Carbon::parse($data['promised_eta'], config('app.timezone', 'Africa/Lagos'))->endOfDay()
                : $lockedOrder->promised_eta;

            $lockedOrder->courier_name = $data['courier_name'];
            $lockedOrder->courier_tracking_reference = $data['courier_tracking_reference'] ?? null;
            $lockedOrder->promised_eta = $promisedEta;
            $lockedOrder->dispatched_at = now();
            $lockedOrder->fulfilment_status = Order::FULFILMENT_SHIPPED;
            $lockedOrder->stock_reservation_status = Order::STOCK_DEDUCTED;

            if ($lockedOrder->is_delayed) {
                $lockedOrder->is_delayed = false;
                $lockedOrder->delay_resolved_at = now();
            }

            $lockedOrder->save();

            $trackingMsg = !empty($lockedOrder->courier_tracking_reference)
                ? " Tracking ref: {$lockedOrder->courier_tracking_reference}."
                : '';

            $customPrefix = !empty($data['customer_message']) ? trim($data['customer_message']) . ' ' : '';
            $defaultActionText = $isRedeliveryCycle
                ? "Your redelivery package has been dispatched via {$lockedOrder->courier_name}.{$trackingMsg}"
                : "Your package has been dispatched via {$lockedOrder->courier_name}.{$trackingMsg}";

            $lockedOrder->recordStatusHistory(
                'fulfilment',
                $fromStatus,
                Order::FULFILMENT_SHIPPED,
                $staffUser->role?->name ?? 'staff',
                trim($customPrefix . $defaultActionText),
                ($isRedeliveryCycle ? 'Redelivery dispatched (no duplicate stock deduction) via ' : 'Dispatched via ') . $lockedOrder->courier_name . '.',
                $staffUser->id,
                null,
                $promisedEta?->toDateTimeString()
            );

            AuditLog::record(
                $isRedeliveryCycle ? 'order.redelivered_without_duplicate_deduction' : 'order.dispatched',
                $lockedOrder,
                null,
                [
                    'courier' => $lockedOrder->courier_name,
                    'tracking' => $lockedOrder->courier_tracking_reference,
                    'promised_eta' => $promisedEta?->toIso8601String(),
                    'is_redelivery' => $isRedeliveryCycle,
                    'inventory_deducted_again' => false,
                ],
                $staffUser->id
            );

            $this->notificationService->notifyOrderShipped($lockedOrder, $data['customer_message'] ?? null);

            return $lockedOrder;
        });
    }

    /**
     * Non-consuming collection code pre-check endpoint.
     * Safely commits failed attempt counts on mismatch without consuming the code.
     */
    public function checkCollectionCode(Order $order, string $code): array
    {
        $validated = false;
        $activeCode = null;

        DB::transaction(function () use ($order, $code, &$validated, &$activeCode) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
            $activeCode = OrderCollectionCode::where('order_id', $lockedOrder->id)
                ->where('status', OrderCollectionCode::STATUS_ACTIVE)
                ->lockForUpdate()
                ->first();

            if (!$activeCode) {
                throw ValidationException::withMessages([
                    'collection_code' => 'No active collection code found for this order.',
                ]);
            }

            if ($activeCode->isLocked()) {
                throw ValidationException::withMessages([
                    'collection_code' => "Verification locked until {$activeCode->locked_until->format('H:i WAT')} due to 5 failed attempts.",
                ]);
            }

            if ($activeCode->isExpired()) {
                $activeCode->update(['status' => OrderCollectionCode::STATUS_EXPIRED]);
                throw ValidationException::withMessages([
                    'collection_code' => 'Collection code has expired. Staff must reissue a fresh code.',
                ]);
            }

            if (!$this->collectionCodeService->verifyCode($activeCode, $lockedOrder, $code)) {
                $activeCode->failed_attempts += 1;
                if ($activeCode->failed_attempts >= OrderCollectionCodeService::MAX_FAILED_ATTEMPTS) {
                    $activeCode->status = OrderCollectionCode::STATUS_LOCKED;
                    $activeCode->locked_until = now()->addMinutes(OrderCollectionCodeService::LOCKOUT_MINUTES);
                }
                $activeCode->save();
                $validated = false;
                return;
            }

            $validated = true;
        });

        if (!$validated) {
            $attemptsLeft = max(0, OrderCollectionCodeService::MAX_FAILED_ATTEMPTS - ($activeCode->failed_attempts ?? 0));
            throw ValidationException::withMessages([
                'collection_code' => $activeCode->isLocked()
                    ? 'Code verification locked for 30 minutes due to 5 failed attempts.'
                    : "Invalid collection code. {$attemptsLeft} attempt(s) remaining.",
            ]);
        }

        return [
            'valid' => true,
            'expires_at' => $activeCode->expires_at->format('d M Y, H:i WAT'),
            'message' => 'Collection code verified. Ready for physical handover.',
        ];
    }

    /**
     * Execute physical product collection handover atomically.
     * Enforces two-phase safety: durable attempt commit on code mismatch + atomic Phase B execution.
     */
    public function executeHandover(Order $order, array $data, User $staffUser): OrderHandover
    {
        if ($order->hasOpenDeliveryProblem()) {
            throw new LogicException("Cannot mark order [{$order->reference}] Collected while a reported delivery/collection problem is still open. Resolve it via Delivery Problem Triage first.");
        }

        $isOverride = !empty($data['is_owner_override']);
        $activeCode = null;

        // PHASE A: Verify Collection Code (unless authorized Owner override)
        if (!$isOverride) {
            $codeVerified = false;

            DB::transaction(function () use ($order, $data, &$codeVerified, &$activeCode) {
                $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
                $activeCode = OrderCollectionCode::where('order_id', $lockedOrder->id)
                    ->where('status', OrderCollectionCode::STATUS_ACTIVE)
                    ->lockForUpdate()
                    ->first();

                if (!$activeCode) {
                    throw ValidationException::withMessages([
                        'collection_code' => 'No active collection code found for this order.',
                    ]);
                }

                if ($activeCode->isLocked()) {
                    throw ValidationException::withMessages([
                        'collection_code' => "Verification locked until {$activeCode->locked_until->format('H:i WAT')} due to 5 failed attempts.",
                    ]);
                }

                if ($activeCode->isExpired()) {
                    $activeCode->update(['status' => OrderCollectionCode::STATUS_EXPIRED]);
                    throw ValidationException::withMessages([
                        'collection_code' => 'Collection code has expired. Staff must reissue a fresh code.',
                    ]);
                }

                if (!$this->collectionCodeService->verifyCode($activeCode, $lockedOrder, $data['collection_code'])) {
                    $activeCode->failed_attempts += 1;
                    if ($activeCode->failed_attempts >= OrderCollectionCodeService::MAX_FAILED_ATTEMPTS) {
                        $activeCode->locked_until = now()->addMinutes(OrderCollectionCodeService::LOCKOUT_MINUTES);
                    }
                    $activeCode->save();
                    $codeVerified = false;
                    return;
                }

                $codeVerified = true;
            });

            if (!$codeVerified) {
                $attemptsLeft = max(0, OrderCollectionCodeService::MAX_FAILED_ATTEMPTS - ($activeCode->failed_attempts ?? 0));
                throw ValidationException::withMessages([
                    'collection_code' => $activeCode->isLocked()
                        ? 'Code verification locked for 30 minutes due to 5 failed attempts.'
                        : "Invalid collection code. {$attemptsLeft} attempt(s) remaining.",
                ]);
            }
        } else {
            // Strict Owner-only authorization check
            if (!$staffUser->isOwner()) {
                abort(403, 'Only an authenticated Owner can authorize an emergency handover override.');
            }
        }

        // PHASE B: Atomic Handover, Inventory Deduction, Code Consumption, and State Change
        return DB::transaction(function () use ($order, $data, $staffUser, $isOverride, $activeCode) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if (!$lockedOrder->canHandover()) {
                if ($lockedOrder->hasOpenDeliveryProblem()) {
                    throw new LogicException("Cannot mark order [{$lockedOrder->reference}] Collected while a reported delivery/collection problem is still open. Resolve it via Delivery Problem Triage first.");
                }
                throw new LogicException("Order [{$lockedOrder->reference}] is not eligible for collection handover.");
            }

            if (OrderHandover::where('order_id', $lockedOrder->id)->exists()) {
                throw new LogicException("A completed handover record already exists for order [{$lockedOrder->reference}].");
            }

            // Lock inventories in canonical numerical order (Deadlock Prevention)
            $productIds = $lockedOrder->items->pluck('product_id')->unique()->sort()->values()->all();
            $inventories = Inventory::whereIn('product_id', $productIds)
                ->orderBy('product_id', 'asc')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            // Non-negativity assertions
            foreach ($lockedOrder->items as $item) {
                $inv = $inventories->get($item->product_id);
                if (!$inv || $inv->on_hand < $item->quantity || $inv->reserved < $item->quantity) {
                    throw new LogicException("Insufficient inventory on hand/reserved for product ID {$item->product_id}.");
                }
            }

            // Execute atomic inventory deduction
            foreach ($lockedOrder->items as $item) {
                $inv = $inventories->get($item->product_id);
                $beforeOnHand = $inv->on_hand;
                $beforeReserved = $inv->reserved;

                $inv->movement_version += 1;
                $inv->on_hand -= $item->quantity;
                $inv->reserved -= $item->quantity;
                $inv->save();

                InventoryMovement::create([
                    'product_id' => $item->product_id,
                    'movement_type' => 'physical',
                    'inventory_version' => $inv->movement_version,
                    'delta_on_hand' => -$item->quantity,
                    'delta_reserved' => -$item->quantity,
                    'before_on_hand' => $beforeOnHand,
                    'after_on_hand' => $inv->on_hand,
                    'before_reserved' => $beforeReserved,
                    'after_reserved' => $inv->reserved,
                    'reason' => 'order_fulfilled',
                    'reference_id' => $lockedOrder->reference,
                    'staff_id' => $staffUser->id,
                    'notes' => "Product collection handover for order {$lockedOrder->reference}",
                    'created_at' => now(),
                ]);
            }

            // Create Handover record (enforces unique order_id constraint)
            $handover = OrderHandover::create([
                'order_id' => $lockedOrder->id,
                'handover_type' => 'collection',
                'collection_code_id' => $activeCode?->id,
                'collector_name' => $data['collector_name'],
                'collector_phone' => $data['collector_phone'],
                'collector_relationship' => $data['collector_relationship'] ?? null,
                'id_type_presented' => $data['id_type_presented'] ?? null,
                'id_reference_masked' => $data['id_reference_masked'] ?? null,
                'recipient_signature_present' => (bool) ($data['recipient_signature_present'] ?? false),
                'is_owner_override' => $isOverride,
                'owner_override_reason' => $data['owner_override_reason'] ?? null,
                'staff_user_id' => $staffUser->id,
                'handed_over_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            // Consume collection code (if not override)
            if ($activeCode) {
                $activeCode->status = OrderCollectionCode::STATUS_USED;
                $activeCode->verified_at = now();
                $activeCode->verified_by_user_id = $staffUser->id;
                $activeCode->save();
            }

            // Transition order status
            $lockedOrder->fulfilment_status = Order::FULFILMENT_COLLECTED;
            $lockedOrder->stock_reservation_status = Order::STOCK_DEDUCTED;
            $lockedOrder->collected_at = now();
            if ($lockedOrder->is_delayed) {
                $lockedOrder->is_delayed = false;
                $lockedOrder->delay_resolved_at = now();
            }
            $lockedOrder->save();

            $customerMsg = $isOverride
                ? 'Your order has been released via Owner emergency authorization at the ASATECHUB Kaduna Centre.'
                : 'Your order has been successfully collected from the ASATECHUB Kaduna Centre.';

            $internalMsg = $isOverride
                ? "Owner emergency override executed by {$staffUser->name}. Reason: {$data['owner_override_reason']}"
                : "Handover verified via collection code by {$staffUser->name}.";

            $lockedOrder->recordStatusHistory(
                'fulfilment',
                Order::FULFILMENT_READY_FOR_COLLECTION,
                Order::FULFILMENT_COLLECTED,
                $staffUser->role?->name ?? 'staff',
                $customerMsg,
                $internalMsg,
                $staffUser->id
            );

            AuditLog::record(
                $isOverride ? 'order.handover_owner_override' : 'order.handover_collected',
                $lockedOrder,
                null,
                [
                    'collector_name' => $data['collector_name'],
                    'handover_id' => $handover->id,
                    'is_owner_override' => $isOverride,
                ],
                $staffUser->id
            );

            return $handover;
        });
    }

    /**
     * Reissue a fresh collection code for an order.
     */
    public function reissueCollectionCode(Order $order, User $staffUser): OrderCollectionCode
    {
        if ($order->fulfilment_type !== 'collection' || $order->fulfilment_status !== Order::FULFILMENT_READY_FOR_COLLECTION) {
            throw new LogicException("Cannot reissue collection code for order not ready for collection.");
        }

        $existing = $order->collectionCodes()->where('status', OrderCollectionCode::STATUS_ACTIVE)->first();

        $newCode = $this->collectionCodeService->generateForOrder($order, $staffUser, $existing);

        $order->recordStatusHistory(
            'fulfilment',
            Order::FULFILMENT_READY_FOR_COLLECTION,
            Order::FULFILMENT_READY_FOR_COLLECTION,
            $staffUser->role?->name ?? 'staff',
            'A fresh 6-digit collection code has been generated for your pickup.',
            "Staff reissued collection code. Old code revoked.",
            $staffUser->id
        );

        AuditLog::record(
            'order.collection_code_reissued',
            $order,
            null,
            [
                'order_reference' => $order->reference,
                'reissued_code_id' => $newCode->id,
            ],
            $staffUser->id
        );

        return $newCode;
    }

    /**
     * Record a parallel Delayed state on a paid order in active fulfilment.
     * Preserves the underlying fulfilment_status while recording mandatory reason, revised ETA, and append-only history.
     */
    public function markDelayed(Order $order, array $data, User $staffUser): Order
    {
        if (!$staffUser->is_active || (!$staffUser->isOwner() && !$staffUser->isSales())) {
            abort(403, 'Only active Owner or Sales staff may record fulfilment delays.');
        }

        return DB::transaction(function () use ($order, $data, $staffUser) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if (!$lockedOrder->canMarkDelayed()) {
                throw new LogicException("Order [{$lockedOrder->reference}] is not in an active paid fulfilment stage eligible for delay reporting.");
            }

            $tz = config('app.timezone', 'Africa/Lagos');
            $newEta = Carbon::parse($data['delay_new_eta'], $tz)->endOfDay();
            $previousEta = $lockedOrder->delay_new_eta ?? $lockedOrder->promised_eta;

            $lockedOrder->is_delayed = true;
            $lockedOrder->delay_reason = $data['delay_reason'];
            $lockedOrder->delay_new_eta = $newEta;
            $lockedOrder->delay_customer_message = trim($data['delay_customer_message']);
            $lockedOrder->delayed_at = now();
            $lockedOrder->delay_resolved_at = null;
            $lockedOrder->save();

            $reasonLabel = self::DELAY_REASONS[$data['delay_reason']] ?? $data['delay_reason'];

            $lockedOrder->recordStatusHistory(
                'delay',
                $lockedOrder->fulfilment_status,
                $lockedOrder->fulfilment_status,
                $staffUser->role?->name ?? 'staff',
                $lockedOrder->delay_customer_message,
                trim(($data['internal_note'] ?? '') . " [Delay Reason: {$reasonLabel}; New ETA: {$newEta->format('d M Y')}]"),
                $staffUser->id,
                $data['delay_reason'],
                $newEta->toDateTimeString()
            );

            AuditLog::record(
                'order.fulfilment_delayed',
                $lockedOrder,
                null,
                [
                    'order_reference' => $lockedOrder->reference,
                    'underlying_fulfilment_status' => $lockedOrder->fulfilment_status,
                    'delay_reason' => $data['delay_reason'],
                    'previous_eta' => $previousEta?->toIso8601String(),
                    'new_eta' => $newEta->toIso8601String(),
                ],
                $staffUser->id
            );

            $this->notificationService->notifyOrderDelayed($lockedOrder, $reasonLabel);

            return $lockedOrder;
        });
    }

    /**
     * Record an append-only transit update, failed delivery attempt, or controlled resumption from delay.
     */
    public function recordDeliveryUpdate(Order $order, array $data, User $staffUser): Order
    {
        if (!$staffUser->is_active || (!$staffUser->isOwner() && !$staffUser->isSales())) {
            abort(403, 'Only active Owner or Sales staff may record delivery updates.');
        }

        return DB::transaction(function () use ($order, $data, $staffUser) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
            $tz = config('app.timezone', 'Africa/Lagos');
            $updateType = $data['update_type'];
            $roleName = $staffUser->role?->name ?? 'staff';

            if ($updateType === 'resume_delay') {
                if (!$lockedOrder->is_delayed) {
                    throw new LogicException("Order [{$lockedOrder->reference}] does not currently have an active delay flag.");
                }

                $lockedOrder->is_delayed = false;
                $lockedOrder->delay_resolved_at = now();
                if (!empty($data['promised_eta'])) {
                    $lockedOrder->promised_eta = Carbon::parse($data['promised_eta'], $tz)->endOfDay();
                }
                $lockedOrder->save();

                $lockedOrder->recordStatusHistory(
                    'delay',
                    $lockedOrder->fulfilment_status,
                    $lockedOrder->fulfilment_status,
                    $roleName,
                    trim($data['customer_message']),
                    trim(($data['internal_note'] ?? '') . ' [Delay resolved / fulfilment resumed]'),
                    $staffUser->id,
                    null,
                    !empty($data['promised_eta']) ? Carbon::parse($data['promised_eta'], $tz)->endOfDay()->toDateTimeString() : null
                );

                AuditLog::record(
                    'order.delay_resolved',
                    $lockedOrder,
                    null,
                    [
                        'order_reference' => $lockedOrder->reference,
                        'resumed_at_status' => $lockedOrder->fulfilment_status,
                    ],
                    $staffUser->id
                );

                return $lockedOrder;
            }

            if ($updateType === 'failed_attempt') {
                if (!$lockedOrder->canRecordFailedAttempt()) {
                    throw new LogicException("Failed delivery attempts can only be recorded on shipped delivery orders.");
                }

                $nextAttemptEta = Carbon::parse($data['promised_eta'], $tz)->endOfDay();
                $failureReason = trim((string) $data['failure_reason']);
                $lockedOrder->failed_attempts_count += 1;
                $lockedOrder->promised_eta ??= $nextAttemptEta;
                if ($lockedOrder->is_delayed) {
                    $lockedOrder->delay_new_eta = $nextAttemptEta;
                }
                $lockedOrder->save();

                $customerText = "Delivery attempt #{$lockedOrder->failed_attempts_count} unsuccessful ({$failureReason}). Next attempt scheduled by {$nextAttemptEta->format('d M Y')}. " . trim($data['customer_message']);

                $lockedOrder->recordStatusHistory(
                    'fulfilment',
                    Order::FULFILMENT_SHIPPED,
                    Order::FULFILMENT_SHIPPED,
                    $roleName,
                    $customerText,
                    trim(($data['internal_note'] ?? '') . " [Failed Delivery Attempt #{$lockedOrder->failed_attempts_count}: {$failureReason}]"),
                    $staffUser->id,
                    'failed_attempt',
                    $nextAttemptEta->toDateTimeString()
                );

                AuditLog::record(
                    'order.delivery_attempt_failed',
                    $lockedOrder,
                    null,
                    [
                        'attempt_number' => $lockedOrder->failed_attempts_count,
                        'failure_reason' => $failureReason,
                        'next_attempt_eta' => $nextAttemptEta->toIso8601String(),
                    ],
                    $staffUser->id
                );

                $this->notificationService->notifyDeliveryFailedAttempt(
                    $lockedOrder,
                    $failureReason,
                    $nextAttemptEta->format('d M Y'),
                    trim($data['customer_message'])
                );

                return $lockedOrder;
            }

            // Standard transit_update (append-only)
            if (!$lockedOrder->canMarkDelayed()) {
                throw new LogicException("Transit updates can only be added to active paid orders.");
            }

            if (!empty($data['promised_eta'])) {
                $lockedOrder->promised_eta = Carbon::parse($data['promised_eta'], $tz)->endOfDay();
                $lockedOrder->save();
            }

            $lockedOrder->recordStatusHistory(
                'fulfilment',
                $lockedOrder->fulfilment_status,
                $lockedOrder->fulfilment_status,
                $roleName,
                trim($data['customer_message']),
                $data['internal_note'] ?? null,
                $staffUser->id,
                null,
                $lockedOrder->promised_eta?->toDateTimeString()
            );

            AuditLog::record(
                'order.delivery_update_recorded',
                $lockedOrder,
                null,
                [
                    'fulfilment_status' => $lockedOrder->fulfilment_status,
                    'promised_eta' => $lockedOrder->promised_eta?->toIso8601String(),
                ],
                $staffUser->id
            );

            return $lockedOrder;
        });
    }

    /**
     * Mark a shipped delivery order as Delivered after physical delivery confirmation.
     */
    public function markDelivered(Order $order, array $data, User $staffUser): Order
    {
        if (!$staffUser->is_active || (!$staffUser->isOwner() && !$staffUser->isSales())) {
            abort(403, 'Only active Owner or Sales staff may mark delivery orders Delivered.');
        }

        return DB::transaction(function () use ($order, $data, $staffUser) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if (!$lockedOrder->canMarkDelivered()) {
                throw new LogicException("Order [{$lockedOrder->reference}] must be a shipped delivery order before being marked Delivered.");
            }

            $tz = config('app.timezone', 'Africa/Lagos');
            $deliveredAt = Carbon::parse($data['delivered_at'], $tz);

            if ($lockedOrder->dispatched_at && $deliveredAt->lt($lockedOrder->dispatched_at)) {
                throw ValidationException::withMessages([
                    'delivered_at' => 'Delivered timestamp cannot be earlier than courier dispatch timestamp.',
                ]);
            }

            $receivedBy = !empty($data['received_by_name']) ? trim($data['received_by_name']) : null;

            $lockedOrder->fulfilment_status = Order::FULFILMENT_DELIVERED;
            $lockedOrder->delivered_at = $deliveredAt;
            $lockedOrder->received_by_name = $receivedBy;
            if ($lockedOrder->is_delayed) {
                $lockedOrder->is_delayed = false;
                $lockedOrder->delay_resolved_at ??= now();
            }
            $lockedOrder->save();

            // If this delivery completes an open redelivery problem task, resolve that problem while keeping history intact
            $openRedelivery = $lockedOrder->deliveryProblems()
                ->where('status', DeliveryProblem::STATUS_TRIAGE_REDELIVER)
                ->lockForUpdate()
                ->first();

            if ($openRedelivery) {
                $openRedelivery->status = DeliveryProblem::STATUS_RESOLVED;
                $openRedelivery->resolved_by_user_id = $staffUser->id;
                $openRedelivery->resolved_at = now();
                $openRedelivery->customer_resolution_note = trim(
                    ($openRedelivery->customer_resolution_note ? $openRedelivery->customer_resolution_note . ' ' : '')
                    . "Redelivery completed and marked Delivered on {$deliveredAt->format('d M Y, H:i WAT')}."
                );
                $openRedelivery->save();
            }

            $defaultMsg = $receivedBy
                ? "Your order was delivered on {$deliveredAt->format('d M Y, H:i WAT')} (Received by: {$receivedBy})."
                : "Your order was delivered on {$deliveredAt->format('d M Y, H:i WAT')}.";

            $customerMsg = !empty($data['customer_message']) ? trim($data['customer_message']) : $defaultMsg;

            $lockedOrder->recordStatusHistory(
                'fulfilment',
                Order::FULFILMENT_SHIPPED,
                Order::FULFILMENT_DELIVERED,
                $staffUser->role?->name ?? 'staff',
                $customerMsg,
                $data['internal_note'] ?? "Marked Delivered by {$staffUser->name}.",
                $staffUser->id
            );

            AuditLog::record(
                'order.delivered',
                $lockedOrder,
                null,
                [
                    'delivered_at' => $deliveredAt->toIso8601String(),
                    'received_by_name' => $receivedBy,
                    'resolved_problem_reference' => $openRedelivery?->reference,
                ],
                $staffUser->id
            );

            $this->notificationService->notifyOrderDelivered($lockedOrder, $receivedBy);

            return $lockedOrder;
        });
    }

    /**
     * Record customer/guest confirmation of physical receipt without forfeiting problem/refund eligibility.
     */
    public function confirmDeliveryReceivedByCustomer(Order $order, ?int $actorId, string $actorRole): Order
    {
        return DB::transaction(function () use ($order, $actorId, $actorRole) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->fulfilment_type !== 'delivery' || $lockedOrder->fulfilment_status !== Order::FULFILMENT_DELIVERED) {
                throw new LogicException("Delivery receipt can only be confirmed after an order has been marked Delivered.");
            }

            if ($lockedOrder->customer_confirmed_receipt_at !== null) {
                return $lockedOrder;
            }

            $lockedOrder->customer_confirmed_receipt_at = now();
            $lockedOrder->save();

            $lockedOrder->recordStatusHistory(
                'fulfilment',
                Order::FULFILMENT_DELIVERED,
                Order::FULFILMENT_DELIVERED,
                $actorRole,
                'Customer confirmed physical delivery receipt.',
                null,
                $actorId
            );

            AuditLog::record(
                'order.delivery_confirmed_by_customer',
                $lockedOrder,
                null,
                ['confirmed_at' => $lockedOrder->customer_confirmed_receipt_at->toIso8601String()],
                $actorId
            );

            return $lockedOrder;
        });
    }
}
