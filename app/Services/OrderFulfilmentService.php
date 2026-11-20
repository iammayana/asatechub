<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderCollectionCode;
use App\Models\OrderHandover;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class OrderFulfilmentService
{
    public function __construct(
        protected OrderCollectionCodeService $collectionCodeService
    ) {}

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
            $staffUser->role?->slug ?? 'staff',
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
            $staffUser->role?->slug ?? 'staff',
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
            $order->save();

            // Generate dedicated collection code
            $this->collectionCodeService->generateForOrder($order, $staffUser);

            $order->recordStatusHistory(
                'fulfilment',
                Order::FULFILMENT_PACKED,
                Order::FULFILMENT_READY_FOR_COLLECTION,
                $staffUser->role?->slug ?? 'staff',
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
                $staffUser->role?->slug ?? 'staff',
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
     * Dispatch a delivery order to the courier, executing physical inventory deduction.
     */
    public function dispatchDeliveryOrder(Order $order, array $data, User $staffUser): Order
    {
        return DB::transaction(function () use ($order, $data, $staffUser) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if (!$lockedOrder->canDispatch()) {
                throw new LogicException("Order [{$lockedOrder->reference}] is not eligible for courier dispatch.");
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
                    'notes' => "Courier dispatch for order {$lockedOrder->reference}",
                    'created_at' => now(),
                ]);
            }

            $lockedOrder->courier_name = $data['courier_name'];
            $lockedOrder->courier_tracking_reference = $data['courier_tracking_reference'] ?? null;
            $lockedOrder->dispatched_at = now();
            $lockedOrder->fulfilment_status = Order::FULFILMENT_SHIPPED;
            $lockedOrder->stock_reservation_status = Order::STOCK_DEDUCTED;
            $lockedOrder->save();

            $trackingMsg = !empty($lockedOrder->courier_tracking_reference)
                ? " Tracking ref: {$lockedOrder->courier_tracking_reference}."
                : '';

            $lockedOrder->recordStatusHistory(
                'fulfilment',
                Order::FULFILMENT_READY,
                Order::FULFILMENT_SHIPPED,
                $staffUser->role?->slug ?? 'staff',
                "Your package has been dispatched via {$lockedOrder->courier_name}.{$trackingMsg}",
                "Dispatched via {$lockedOrder->courier_name}.",
                $staffUser->id
            );

            AuditLog::record(
                'order.dispatched',
                $lockedOrder,
                null,
                [
                    'courier' => $lockedOrder->courier_name,
                    'tracking' => $lockedOrder->courier_tracking_reference,
                ],
                $staffUser->id
            );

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
                $staffUser->role?->slug ?? 'staff',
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
            $staffUser->role?->slug ?? 'staff',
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
}
