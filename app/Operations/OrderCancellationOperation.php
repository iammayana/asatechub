<?php

declare(strict_types=1);

namespace App\Operations;

use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OrderCancellationOperation
{
    /**
     * Executes order cancellation / cancellation request.
     *
     * State behavior per CHATGPT-HANDOFF.md §5.4 and AGENTS.md §5:
     * - Awaiting Payment: immediately cancels order and releases reserved stock.
     * - Verification Pending: submits a cancellation request for staff review (does NOT release stock).
     * - Paid: rejects cancellation (paid orders must use refund pathway).
     * - Expired: rejects cancellation (expired orders cannot be cancelled or revived).
     * - Cancelled: idempotent return (no duplicate stock release).
     *
     * @param Order|int $orderOrId
     * @param string $actorRole ('customer', 'guest', or staff role)
     * @param int|null $actorId
     * @param string|null $reasonNote
     * @return array{status: string, message: string}
     * @throws ValidationException
     */
    public static function execute(
        Order|int $orderOrId,
        string $actorRole = 'customer',
        ?int $actorId = null,
        ?string $reasonNote = null
    ): array {
        $orderId = $orderOrId instanceof Order ? $orderOrId->id : $orderOrId;

        return DB::transaction(function () use ($orderId, $actorRole, $actorId, $reasonNote) {
            /** @var Order $order */
            $order = Order::where('id', $orderId)->lockForUpdate()->firstOrFail();

            // 1. Expired Orders: Cannot be cancelled or revived
            if ($order->payment_status === Order::PAYMENT_EXPIRED) {
                throw ValidationException::withMessages([
                    'cancel' => ['Expired orders cannot be cancelled or revived.']
                ]);
            }

            // 2. Paid Orders: Cannot be cancelled directly (must follow refund pathway)
            if ($order->payment_status === Order::PAYMENT_PAID) {
                throw ValidationException::withMessages([
                    'cancel' => ['Paid orders cannot be cancelled directly. Please contact ASATECHUB for assistance with the refund procedure.']
                ]);
            }

            // 3. Idempotency Check: already cancelled
            if ($order->fulfilment_status === Order::FULFILMENT_CANCELLED) {
                return [
                    'status' => 'already_cancelled',
                    'message' => 'Order is already cancelled.',
                ];
            }

            // 4. Verification Pending: Staff-reviewed cancellation request (does NOT release stock)
            if ($order->payment_status === Order::PAYMENT_VERIFICATION_PENDING) {
                $order->cancellation_requested = true;
                $order->cancellation_requested_at = now();
                $order->cancellation_request_reason = $reasonNote ?? 'Customer requested order cancellation while payment verification was pending.';
                $order->save();

                $order->recordStatusHistory(
                    statusType: 'fulfilment',
                    from: $order->fulfilment_status,
                    to: $order->fulfilment_status,
                    actorRole: $actorRole,
                    customerMessage: 'Cancellation requested. ASATECHUB staff will review your payment before processing.',
                    internalNote: $reasonNote ?? 'Customer requested cancellation during verification pending.',
                    actorId: $actorId
                );

                AuditLog::record(
                    action: 'order.cancellation_requested',
                    auditable: $order,
                    oldValues: ['cancellation_requested' => false],
                    newValues: ['cancellation_requested' => true, 'reason' => $reasonNote],
                    userId: $actorId
                );

                // Record outbox notification and dispatch via afterCommit
                app(\App\Services\OrderNotificationService::class)->notifyCancellationRequested($order);

                return [
                    'status' => 'request_submitted',
                    'message' => 'Cancellation request submitted for staff review.',
                ];
            }

            // 5. Awaiting Payment: Immediate cancellation and atomic stock reservation release
            if ($order->payment_status === Order::PAYMENT_AWAITING_PAYMENT) {
                // Release stock reservation if not already released (e.g. race with expiry)
                if ($order->stock_reservation_status === Order::STOCK_RESERVED) {
                    $order->loadMissing('items');
                    $productIds = $order->items->pluck('product_id')->sort()->values()->all();

                    if (!empty($productIds)) {
                        $inventories = Inventory::whereIn('product_id', $productIds)
                            ->lockForUpdate()
                            ->get()
                            ->keyBy('product_id');

                        foreach ($order->items as $item) {
                            $inv = $inventories->get($item->product_id);
                            if ($inv) {
                                $beforeReserved = $inv->reserved;
                                $delta = min($beforeReserved, $item->quantity);
                                $afterReserved = $beforeReserved - $delta;

                                $inv->movement_version += 1;
                                $inv->reserved = $afterReserved;
                                $inv->save();

                                $movement = InventoryMovement::create([
                                    'product_id' => $item->product_id,
                                    'movement_type' => 'reservation',
                                    'inventory_version' => $inv->movement_version,
                                    'delta_on_hand' => 0,
                                    'delta_reserved' => -$delta,
                                    'before_on_hand' => $inv->on_hand,
                                    'after_on_hand' => $inv->on_hand,
                                    'before_reserved' => $beforeReserved,
                                    'after_reserved' => $afterReserved,
                                    'reason' => 'order_cancelled',
                                    'reference_id' => $order->reference,
                                    'staff_id' => $actorId,
                                    'notes' => "Stock reservation released: Order {$order->reference} cancelled by {$actorRole}.",
                                ]);

                                // Phase 2 Stock Alert auto-resolution if Available stock returned above threshold
                                app(\App\Services\StockAlertService::class)->resolveAlertIfRestocked($item->product_id, $movement);
                            }
                        }
                    }

                    $order->stock_reservation_status = Order::STOCK_RELEASED;
                }

                $order->fulfilment_status = Order::FULFILMENT_CANCELLED;
                $order->cancelled_at = now();
                $order->cancellation_reason = $reasonNote ?? "Order cancelled by {$actorRole} while awaiting payment.";
                $order->save();

                $order->recordStatusHistory(
                    statusType: 'fulfilment',
                    from: 'awaiting_payment',
                    to: 'cancelled',
                    actorRole: $actorRole,
                    customerMessage: 'Order cancelled. Reserved items have been released.',
                    internalNote: $reasonNote ?? "Order cancelled by {$actorRole}.",
                    actorId: $actorId
                );

                AuditLog::record(
                    action: 'order.cancelled',
                    auditable: $order,
                    oldValues: ['fulfilment_status' => 'awaiting_payment', 'stock_reservation_status' => 'reserved'],
                    newValues: ['fulfilment_status' => 'cancelled', 'stock_reservation_status' => 'released'],
                    userId: $actorId
                );

                // Record outbox notification and dispatch via afterCommit
                app(\App\Services\OrderNotificationService::class)->notifyOrderCancelled($order);

                return [
                    'status' => 'cancelled',
                    'message' => 'Order has been cancelled and reserved items released.',
                ];
            }

            throw ValidationException::withMessages([
                'cancel' => ['Order cannot be cancelled in its current status.']
            ]);
        });
    }
}
