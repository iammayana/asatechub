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
     * Enforces a stable session-scoped identity rather than mutable contact fields.
     */
    public static function computeScope(?int $userId, ?string $sessionId = null): string
    {
        if ($userId !== null) {
            return hash('sha256', "user:{$userId}");
        }

        $session = !empty($sessionId) ? $sessionId : (session()->isStarted() ? session()->getId() : null);

        if (empty($session)) {
            // Fallback for CLI tests without explicit session
            $session = 'guest-session';
        }

        return hash('sha256', "guest:{$session}");
    }

    /**
     * Compute a canonical SHA-256 checksum of the checkout payload.
     * Consolidates and sorts items, includes fulfilment selections and delivery addresses
     * to ensure deterministic, comprehensive payload fingerprinting.
     *
     * @param array{
     *     items: array<int, array{product_id: int, quantity: int}>,
     *     fulfilment_type: string,
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone: string,
     *     delivery_address?: string|null,
     *     delivery_city?: string|null,
     *     delivery_state?: string|null
     * } $payload
     */
    public static function computePayloadChecksum(array $payload): string
    {
        $consolidatedItems = CartConsolidator::consolidate($payload['items'] ?? []);

        $canonical = [
            'items' => array_values($consolidatedItems),
            'fulfilment_type' => $payload['fulfilment_type'] ?? '',
            'customer_name' => trim($payload['customer_name'] ?? ''),
            'customer_email' => strtolower(trim($payload['customer_email'] ?? '')),
            'customer_phone' => trim($payload['customer_phone'] ?? ''),
            'delivery_address' => isset($payload['delivery_address']) && $payload['delivery_address'] !== null ? trim((string) $payload['delivery_address']) : null,
            'delivery_city' => isset($payload['delivery_city']) && $payload['delivery_city'] !== null ? trim((string) $payload['delivery_city']) : null,
            'delivery_state' => isset($payload['delivery_state']) && $payload['delivery_state'] !== null ? trim((string) $payload['delivery_state']) : null,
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
