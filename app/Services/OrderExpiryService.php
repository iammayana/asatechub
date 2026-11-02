<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Operations\OrderExpiryOperation;
use Illuminate\Support\Facades\Log;

class OrderExpiryService
{
    /**
     * Finds and expires all eligible overdue orders currently in awaiting_payment.
     * Releases reserved inventory atomically.
     *
     * @return int Count of orders transitioned to expired.
     */
    public function expireOverdueOrders(): int
    {
        $overdueOrders = Order::where('payment_status', Order::PAYMENT_AWAITING_PAYMENT)
            ->where('expires_at', '<=', now())
            ->orderBy('id', 'asc')
            ->get();

        $expiredCount = 0;

        foreach ($overdueOrders as $order) {
            $expired = OrderExpiryOperation::execute(
                $order,
                actorRole: 'system',
                reasonNote: 'Automated 24-hour payment window expiration.'
            );

            if ($expired) {
                $expiredCount++;
                Log::info("Order {$order->reference} (ID: {$order->id}) auto-expired. Reserved stock released.");
            }
        }

        return $expiredCount;
    }

    /**
     * Expire a specific order if eligible.
     */
    public function expireOrder(Order|int $order): bool
    {
        return OrderExpiryOperation::execute($order);
    }
}
