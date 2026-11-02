<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Order;
use App\Support\IdempotencyManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Tests\TestCase;

class IdempotencyManagerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_computes_deterministic_scope(): void
    {
        $scope1 = IdempotencyManager::computeScope(1, 'sess-abc');
        $scope2 = IdempotencyManager::computeScope(1, 'sess-different'); // User ID binds scope
        $scopeGuest = IdempotencyManager::computeScope(null, 'sess-abc');

        $this->assertSame(64, strlen($scope1));
        $this->assertSame($scope1, IdempotencyManager::computeScope(1, 'sess-xyz'));
        $this->assertNotSame($scope1, $scopeGuest);
    }

    public function test_computes_canonical_payload_checksum(): void
    {
        // Two payloads with items in different order must produce the exact same checksum
        $payload1 = [
            'items' => [
                ['product_id' => 2, 'quantity' => 1],
                ['product_id' => 1, 'quantity' => 3],
            ],
            'fulfilment_type' => 'delivery',
            'customer_email' => 'Customer@Example.com ',
            'customer_phone' => '08012345678',
        ];

        $payload2 = [
            'items' => [
                ['product_id' => 1, 'quantity' => 3],
                ['product_id' => 2, 'quantity' => 1],
            ],
            'fulfilment_type' => 'delivery',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '08012345678',
        ];

        $checksum1 = IdempotencyManager::computePayloadChecksum($payload1);
        $checksum2 = IdempotencyManager::computePayloadChecksum($payload2);

        $this->assertSame(64, strlen($checksum1));
        $this->assertSame($checksum1, $checksum2);
    }

    public function test_rejects_idempotency_key_reused_with_different_payload(): void
    {
        $key = 'idemp-key-999';
        $scope = 'scope-hash-111';
        $checksum1 = hash('sha256', 'payload-1');
        $checksum2 = hash('sha256', 'payload-2');

        Order::create([
            'reference' => 'ASH-2026-0777',
            'idempotency_key' => $key,
            'idempotency_scope' => $scope,
            'payload_checksum' => $checksum1,
            'customer_name' => 'Original Customer',
            'customer_email' => 'orig@example.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 10000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 10000000,
            'expires_at' => now()->addHours(24),
        ]);

        // Same key + same scope + matching checksum => returns existing order
        $existing = IdempotencyManager::resolveExistingOrder($key, $scope, $checksum1);
        $this->assertNotNull($existing);
        $this->assertSame('ASH-2026-0777', $existing->reference);

        // Same key + same scope + MISMATCHED checksum => throws InvalidArgumentException
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Idempotency key '{$key}' was previously used with a different request payload.");
        IdempotencyManager::resolveExistingOrder($key, $scope, $checksum2);
    }
}
