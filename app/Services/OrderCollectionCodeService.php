<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\OrderCollectionCode;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

class OrderCollectionCodeService
{
    public const DEFAULT_EXPIRY_DAYS = 14;
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCKOUT_MINUTES = 30;

    /**
     * Resolve the dedicated HMAC secret for a specific key version.
     * Strictly fails closed if the key version is missing, empty, or has insufficient entropy.
     *
     * @throws RuntimeException
     */
    public function getSecretForVersion(int $version): string
    {
        $secrets = config('auth.collection_code_secrets', []);

        if (!isset($secrets[$version])) {
            throw new RuntimeException(
                "Cryptographic failure: Unknown, missing, or revoked collection code key version [{$version}]. Operation failed closed."
            );
        }

        $secret = $secrets[$version];

        if (!is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException(
                "Cryptographic failure: Collection code secret for version [{$version}] has insufficient entropy (< 32 characters). Operation failed closed."
            );
        }

        return $secret;
    }

    /**
     * Resolve active secret and key version for new code generation.
     */
    public function getActiveSecret(): array
    {
        $currentVersion = (int) config('auth.current_collection_key_version', 1);

        return [
            'version' => $currentVersion,
            'secret' => $this->getSecretForVersion($currentVersion),
        ];
    }

    /**
     * Compute order-bound HMAC-SHA-256 for a collection code.
     */
    public function computeHash(string $orderReference, string $code, string $secret): string
    {
        $payload = "asatechub:order:{$orderReference}:code:{$code}";

        return hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Generate a cryptographically secure collection code for a paid order.
     */
    public function generateForOrder(
        Order $order,
        ?User $staffUser = null,
        ?OrderCollectionCode $reissuedFrom = null
    ): OrderCollectionCode {
        // Revoke any existing active codes for this order
        OrderCollectionCode::where('order_id', $order->id)
            ->where('status', OrderCollectionCode::STATUS_ACTIVE)
            ->update(['status' => OrderCollectionCode::STATUS_REVOKED]);

        $plainCode = sprintf('%06d', random_int(100000, 999999));
        $activeKey = $this->getActiveSecret();

        $codeHash = $this->computeHash($order->reference, $plainCode, $activeKey['secret']);
        $codeEncrypted = Crypt::encryptString($plainCode);

        return OrderCollectionCode::create([
            'order_id' => $order->id,
            'code_hash' => $codeHash,
            'code_encrypted' => $codeEncrypted,
            'key_version' => $activeKey['version'],
            'failed_attempts' => 0,
            'locked_until' => null,
            'expires_at' => now()->addDays(self::DEFAULT_EXPIRY_DAYS),
            'status' => OrderCollectionCode::STATUS_ACTIVE,
            'reissued_from_id' => $reissuedFrom?->id,
            'created_by_user_id' => $staffUser?->id,
        ]);
    }

    /**
     * Validate an input collection code in constant time against a stored record.
     */
    public function verifyCode(OrderCollectionCode $codeRecord, Order $order, string $inputCode): bool
    {
        $secret = $this->getSecretForVersion($codeRecord->key_version);
        $expectedHash = $this->computeHash($order->reference, $inputCode, $secret);

        return hash_equals($codeRecord->code_hash, $expectedHash);
    }

    /**
     * Decrypt collection code for authorized customer view.
     */
    public function decryptForCustomer(OrderCollectionCode $codeRecord): ?string
    {
        try {
            return Crypt::decryptString($codeRecord->code_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }
}
