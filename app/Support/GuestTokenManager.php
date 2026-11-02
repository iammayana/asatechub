<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;
use InvalidArgumentException;

/**
 * Handles cryptographic guest access token generation, hashing, and verification.
 * Guest tokens are NEVER stored in plaintext in the database.
 * Only the SHA-256 hash is persisted.
 */
final class GuestTokenManager
{
    /**
     * Generate a fresh 64-character cryptographically secure token and its SHA-256 hash.
     *
     * @return array{token: string, hash: string}
     */
    public static function generateToken(): array
    {
        $token = bin2hex(random_bytes(32)); // 64 hex characters (256 bits of entropy)
        $hash = hash('sha256', $token);

        return [
            'token' => $token,
            'hash' => $hash,
        ];
    }

    /**
     * Verify whether a raw token matches the stored token hash using timing-attack safe comparison.
     */
    public static function verifyToken(string $rawToken, ?string $storedHash): bool
    {
        if (empty($rawToken) || empty($storedHash)) {
            return false;
        }

        // SHA-256 hex string is 64 characters
        if (strlen($rawToken) !== 64 || strlen($storedHash) !== 64) {
            return false;
        }

        $calculatedHash = hash('sha256', $rawToken);

        return hash_equals($storedHash, $calculatedHash);
    }

    /**
     * Rotate the guest token for an order.
     * Returns the new plaintext token (to be sent via verified channel).
     */
    public static function rotateToken(Order $order): string
    {
        $generated = self::generateToken();
        $order->guest_token_hash = $generated['hash'];
        $order->save();

        return $generated['token'];
    }

    /**
     * Revoke guest access completely.
     */
    public static function revokeToken(Order $order): void
    {
        $order->guest_token_hash = null;
        $order->save();
    }
}
