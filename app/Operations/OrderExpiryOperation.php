<?php

declare(strict_types=1);

namespace App\Operations;

use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Shared atomic operation for order expiration and reserved inventory release.
 * Can be invoked safely by the scheduler daemon, during evidence upload pre-check,
 * or during payment rejection when the 24-hour window has lapsed.
 *
 * Avoids nested expiry call bugs and ensures atomic inventory release.
 */
final class OrderExpiryOperation
{
    /**
     * Executes the atomic expiration and inventory release.
     *
     * @param Order|int $orderOrId
     * @param string $actorRole ('system' or staff role)
     * @param int|null $actorId
     * @param string|null $reasonNote
     * @return bool True if order was transitioned to expired; false if already handled.
     */
    public static function execute(
        Order|int $orderOrId,
        string $actorRole = 'system',
        ?int $actorId = null,
        ?string $reasonNote = null
    ): bool {
        $orderId = $orderOrId instanceof Order ? $orderOrId->id : $orderOrId;

        $executeLogic = function () use ($orderId, $actorRole, $actorId, $reasonNote) {
            $order = Order::where('id', $orderId)->lockForUpdate()->first();

            if (!$order) {
                return false;
            }

            // Guard: Cannot expire an already Paid, Cancelled, or Expired order
            if ($order->payment_status === Order::PAYMENT_PAID ||
                $order->payment_status === Order::PAYMENT_EXPIRED ||
                $order->fulfilment_status === Order::FULFILMENT_CANCELLED) {
                return false;
            }

            // Guard: If stock was already released, do not double-release
            if ($order->stock_reservation_status === Order::STOCK_RELEASED) {
                return false;
            }

            $fromStatus = $order->payment_status;

            // 1. Transition order status
            $order->payment_status = Order::PAYMENT_EXPIRED;
            $order->stock_reservation_status = Order::STOCK_RELEASED;
            $order->save();

            // 2. Lock products/inventories in sorted order to release reservation
            $order->loadMissing('items');
            $productIds = $order->items->pluck('product_id')->sort()->values()->all();

            if (!empty($productIds)) {
                $inventories = Inventory::whereIn('product_id', $productIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('product_id');

                foreach ($order->items as $item) {
                    $inv = $inventories->get($item->product_id);
                    if (!$inv) {
                        throw new \LogicException("Inventory record not found for product {$item->product_id} during order expiry (Order: {$order->reference}).");
                    }

                    if ($inv->reserved < $item->quantity) {
                        throw new \LogicException("Inventory invariant violation: cannot release {$item->quantity} reserved units for product {$item->product_id} because current reserved balance is {$inv->reserved} (Order: {$order->reference}).");
                    }

                    $beforeReserved = $inv->reserved;
                    $releaseQty = $item->quantity;

                    $inv->movement_version += 1;
                    $inv->reserved -= $releaseQty;
                    $inv->save();

                    $movement = InventoryMovement::create([
                        'product_id' => $item->product_id,
                        'movement_type' => 'reservation',
                        'inventory_version' => $inv->movement_version,
                        'delta_on_hand' => 0,
                        'delta_reserved' => -$releaseQty,
                        'before_on_hand' => $inv->on_hand,
                        'after_on_hand' => $inv->on_hand,
                        'before_reserved' => $beforeReserved,
                        'after_reserved' => $inv->reserved,
                        'reason' => 'order_expired',
                        'reference_id' => $order->reference,
                        'staff_id' => $actorId,
                        'notes' => $reasonNote ?? "Auto-expired: released {$releaseQty} reserved units for order {$order->reference}",
                    ]);

                    // Phase 2 Stock Alert auto-resolution if Available stock returned above threshold
                    app(\App\Services\StockAlertService::class)->resolveAlertIfRestocked($item->product_id, $movement);
                }
            }

            // 3. Record status history
            $order->recordStatusHistory(
                statusType: 'payment',
                from: $fromStatus,
                to: Order::PAYMENT_EXPIRED,
                actorRole: $actorRole,
                customerMessage: 'Order expired as payment was not completed within the 24-hour window.',
                internalNote: $reasonNote ?? 'Expired and reservation released by OrderExpiryOperation.',
                actorId: $actorId
            );

            // 4. Record outbox notification and dispatch via afterCommit
            app(\App\Services\OrderNotificationService::class)->notifyOrderExpired($order);

            return true;
        };

        return DB::transaction($executeLogic);
    }
}
