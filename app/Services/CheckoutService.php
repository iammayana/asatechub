<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\CheckoutResult;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\CartConsolidator;
use App\Support\GuestTokenManager;
use App\Support\IdempotencyManager;
use App\Support\Money;
use App\Support\ReferenceGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    /**
     * Executes server-authoritative checkout.
     *
     * @param array{
     *     items: array<int, array{product_id: int, quantity: int}>,
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone: string,
     *     fulfilment_type: string,
     *     delivery_address?: string|null,
     *     delivery_city?: string|null,
     *     delivery_state?: string|null,
     *     idempotency_key?: string|null,
     *     session_id?: string|null
     * } $payload
     * @throws ValidationException
     */
    public function placeOrder(array $payload): CheckoutResult
    {
        // 1. Launch Gate Check: Bank details must be configured
        if (!LaunchSetting::areBankDetailsConfigured()) {
            throw ValidationException::withMessages([
                'checkout' => ['Direct order placement via bank transfer is temporarily unavailable. Please contact ASATECHUB.']
            ]);
        }

        // 2. Validate basic input presence
        if (empty($payload['customer_name']) || empty($payload['customer_email']) || empty($payload['customer_phone'])) {
            throw ValidationException::withMessages([
                'customer' => ['Customer full name, email address, and phone number are required.']
            ]);
        }

        $fulfilmentType = $payload['fulfilment_type'] ?? '';
        if (!in_array($fulfilmentType, ['delivery', 'collection'], true)) {
            throw ValidationException::withMessages([
                'fulfilment_type' => ['Please choose a valid fulfilment type: delivery or collection.']
            ]);
        }

        // 3. Consolidate cart items and validate quantities
        $consolidatedItems = CartConsolidator::consolidate($payload['items'] ?? []);
        if (empty($consolidatedItems)) {
            throw ValidationException::withMessages([
                'cart' => ['Cart cannot be empty.']
            ]);
        }

        // 4. Resolve Idempotency Scope and Payload Checksum
        $idempotencyKey = $payload['idempotency_key'] ?? null;
        $userId = auth()->id();
        $sessionId = $payload['session_id'] ?? null;
        $scope = IdempotencyManager::computeScope($userId, $sessionId);
        $payloadChecksum = IdempotencyManager::computePayloadChecksum($payload);

        // Check if an existing order was already created with this idempotency key
        if ($idempotencyKey) {
            $existing = IdempotencyManager::resolveExistingOrder($idempotencyKey, $scope, $payloadChecksum);
            if ($existing) {
                return new CheckoutResult($existing, null, true);
            }
        }

        // 5. Execute Atomic Checkout Transaction with Bounded Retries for Deadlocks
        try {
            return DB::transaction(function () use (
                $payload,
                $consolidatedItems,
                $fulfilmentType,
                $idempotencyKey,
                $scope,
                $payloadChecksum,
                $userId
            ) {
            // Lock products in deterministic ID-sorted order
            $productIds = array_keys($consolidatedItems);
            sort($productIds, SORT_NUMERIC);

            $products = Product::whereIn('id', $productIds)
                ->where('is_published', true)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Verify all items exist and are published
            foreach ($consolidatedItems as $productId => $item) {
                if (!$products->has($productId)) {
                    throw ValidationException::withMessages([
                        'cart' => ['One or more items in your cart are unavailable or no longer published.']
                    ]);
                }
            }

            // Lock inventories in deterministic order
            $inventories = Inventory::whereIn('product_id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            // Check availability (badge-only customer disclosure: never disclose exact warehouse counts!)
            foreach ($consolidatedItems as $productId => $item) {
                $product = $products->get($productId);
                $inv = $inventories->get($productId);

                $available = $inv ? ($inv->on_hand - $inv->reserved) : 0;
                if ($available < $item['quantity']) {
                    throw ValidationException::withMessages([
                        'cart' => ["'{$product->name}' does not have sufficient stock available. Please adjust your cart."]
                    ]);
                }
            }

            // Server-authoritative price calculation
            $subtotalKobo = 0;
            $orderItemsData = [];

            foreach ($consolidatedItems as $productId => $item) {
                $product = $products->get($productId);
                $qty = $item['quantity'];

                $unitPriceKobo = $product->base_price_kobo; // From server DB only
                $lineTotalKobo = $unitPriceKobo * $qty;
                $subtotalKobo += $lineTotalKobo;

                $orderItemsData[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_spec_summary' => $product->spec_summary,
                    'unit_price_kobo' => $unitPriceKobo,
                    'quantity' => $qty,
                    'line_total_kobo' => $lineTotalKobo,
                ];
            }

            // Authoritative delivery fee calculation
            $deliveryFeeKobo = 0;
            if ($fulfilmentType === 'delivery') {
                $configuredFee = LaunchSetting::get('delivery_fee_kaduna_kobo')
                    ?? LaunchSetting::get('delivery_fee_kaduna');

                if ($configuredFee === null) {
                    throw ValidationException::withMessages([
                        'fulfilment_type' => ['Standard delivery is currently unconfigured. Please select in-store collection.']
                    ]);
                }

                // If stored as string Naira in launch_settings, parse via Money::fromNaira; otherwise integer kobo
                $deliveryFeeKobo = is_numeric($configuredFee) && (int) $configuredFee > 10000
                    ? (int) $configuredFee
                    : Money::fromNaira((string) $configuredFee)->getKobo();
            }

            $totalAmountKobo = $subtotalKobo + $deliveryFeeKobo;

            // Generate order reference and guest security token
            $reference = ReferenceGenerator::generateOrderReference();

            $rawGuestToken = null;
            $guestTokenHash = null;

            if ($userId === null) {
                $tokenData = GuestTokenManager::generateToken();
                $rawGuestToken = $tokenData['token'];
                $guestTokenHash = $tokenData['hash'];
            }

            // Reserve stock and append inventory movements
            foreach ($consolidatedItems as $productId => $item) {
                $inv = $inventories->get($productId);
                $qty = $item['quantity'];

                $beforeReserved = $inv->reserved;
                $inv->movement_version += 1;
                $inv->reserved += $qty;
                $inv->save();

                InventoryMovement::create([
                    'product_id' => $productId,
                    'movement_type' => 'reservation',
                    'inventory_version' => $inv->movement_version,
                    'delta_on_hand' => 0,
                    'delta_reserved' => $qty,
                    'before_on_hand' => $inv->on_hand,
                    'after_on_hand' => $inv->on_hand,
                    'before_reserved' => $beforeReserved,
                    'after_reserved' => $inv->reserved,
                    'reason' => 'order_reserved',
                    'reference_id' => $reference,
                    'notes' => "Stock reserved atomically for order {$reference}",
                ]);

                // Phase 2 Stock Alert evaluation on Available stock reduction (Available = On Hand - Reserved)
                app(\App\Services\StockAlertService::class)->evaluateStock($productId);
            }

            // Atomic Receiving Bank Account Snapshot (Option B: per-order immutable snapshot)
            $bankSnapshot = LaunchSetting::getActiveBankSnapshot();
            if ($bankSnapshot === null) {
                throw ValidationException::withMessages([
                    'cart' => ['ASATECHUB receiving bank account is currently unconfigured. Please contact support to complete your order.']
                ]);
            }

            // Create Order
            $order = Order::create([
                'reference' => $reference,
                'user_id' => $userId,
                'idempotency_key' => $idempotencyKey,
                'idempotency_scope' => $scope,
                'payload_checksum' => $payloadChecksum,
                'guest_token_hash' => $guestTokenHash,
                'customer_name' => trim($payload['customer_name']),
                'customer_email' => strtolower(trim($payload['customer_email'])),
                'customer_phone' => trim($payload['customer_phone']),
                'fulfilment_type' => $fulfilmentType,
                'delivery_address' => $payload['delivery_address'] ?? null,
                'delivery_city' => $payload['delivery_city'] ?? null,
                'delivery_state' => $payload['delivery_state'] ?? null,
                'subtotal_kobo' => $subtotalKobo,
                'delivery_fee_kobo' => $deliveryFeeKobo,
                'total_amount_kobo' => $totalAmountKobo,
                'receiving_bank_name' => $bankSnapshot['bank_name'],
                'receiving_account_name' => $bankSnapshot['account_name'],
                'receiving_account_number' => $bankSnapshot['account_number'],
                'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
                'evidence_review_status' => Order::EVIDENCE_NONE,
                'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
                'stock_reservation_status' => Order::STOCK_RESERVED,
                'expires_at' => now()->addHours(24),
            ]);

            // Create Order Items snapshots
            foreach ($orderItemsData as $itemData) {
                $order->items()->create($itemData);
            }

            // Record initial status history
            $order->recordStatusHistory(
                statusType: 'payment',
                from: 'none',
                to: Order::PAYMENT_AWAITING_PAYMENT,
                actorRole: $userId ? 'customer' : 'guest',
                customerMessage: 'Order created. Payment via bank transfer required within 24 hours.',
                internalNote: "Created via CheckoutService. Reference: {$reference}"
            );

            // Record outbox notification and dispatch via afterCommit
            app(OrderNotificationService::class)->notifyOrderPlaced($order);

            return new CheckoutResult($order, $rawGuestToken, false);
        }, attempts: 3);
        } catch (QueryException $e) {
            // Handle race condition: If a concurrent request created the order with this exact idempotency key
            if ($idempotencyKey && ($e->getCode() === '23000' || str_contains($e->getMessage(), 'uq_order_idempotency') || str_contains($e->getMessage(), '1062'))) {
                $existing = IdempotencyManager::resolveExistingOrder($idempotencyKey, $scope, $payloadChecksum);
                if ($existing) {
                    return new CheckoutResult($existing, null, true);
                }
            }

            throw $e;
        }
    }
}
