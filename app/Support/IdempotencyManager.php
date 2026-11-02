<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;
use InvalidArgumentException;

/**
 * Manages checkout idempotency scoping and payload checksum verification.
 * Enforces that identical retries return the original order, while reusing
 * an idempotency key with a mismatched payload is strictly rejected.
 */
final class IdempotencyManager
{
    /**
     * Compute a deterministic scope identifier for a user or guest session.
     */
    public static function computeScope(?int $userId, string $sessionIdentifier): string
    {
        $idStr = $userId !== null ? "user:{$userId}" : "guest:{$sessionIdentifier}";
        return hash('sha256', $idStr);
    }

    /**
     * Compute a canonical SHA-256 checksum of the checkout payload.
     * Consolidates and sorts items to ensure deterministic hashing.
     *
     * @param array{
     *     items: array<int, array{product_id: int, quantity: int}>,
     *     fulfilment_type: string,
     *     customer_email: string,
     *     customer_phone: string
     * } $payload
     */
    public static function computePayloadChecksum(array $payload): string
    {
        $consolidatedItems = CartConsolidator::consolidate($payload['items'] ?? []);

        $canonical = [
            'items' => array_values($consolidatedItems),
            'fulfilment_type' => $payload['fulfilment_type'] ?? '',
            'customer_email' => strtolower(trim($payload['customer_email'] ?? '')),
            'customer_phone' => trim($payload['customer_phone'] ?? ''),
        ];

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    /**
     * Check whether an idempotency key has been used.
     *
     * @throws InvalidArgumentException When the key is reused with a different payload checksum.
     */
    public static function resolveExistingOrder(string $key, string $scope, string $payloadChecksum): ?Order
    {
        $existing = Order::where('idempotency_key', $key)
            ->where('idempotency_scope', $scope)
            ->first();

        if (!$existing) {
            return null;
        }

        if ($existing->payload_checksum !== $payloadChecksum) {
            throw new InvalidArgumentException(
                "Idempotency key '{$key}' was previously used with a different request payload."
            );
        }

        return $existing;
    }
}
