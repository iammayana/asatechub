<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Models\Order;

/**
 * Result DTO returned by CheckoutService.
 * Contains the created Order, transient plaintext guest access token (if guest checkout),
 * and an isRetry flag indicating whether an idempotent existing order was returned.
 */
final class CheckoutResult
{
    public function __construct(
        public readonly Order $order,
        public readonly ?string $rawGuestToken = null,
        public readonly bool $isRetry = false
    ) {}
}
