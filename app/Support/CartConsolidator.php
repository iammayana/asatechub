<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Consolidates duplicate cart entries by product_id and validates quantities.
 * Prevents clients from bypassing quantity limits or inventory availability checks
 * by splitting a single product across multiple cart line items.
 *
 * Produces a sorted array indexed by product_id to ensure deterministic lock acquisition.
 */
final class CartConsolidator
{
    /**
     * @param array<int, array{product_id: int, quantity: int}> $items
     * @return array<int, array{product_id: int, quantity: int}>
     */
    public static function consolidate(array $items): array
    {
        if (empty($items)) {
            return [];
        }

        $consolidated = [];

        foreach ($items as $index => $item) {
            if (!isset($item['product_id']) || !is_int($item['product_id']) || $item['product_id'] <= 0) {
                throw new InvalidArgumentException("Cart item at index {$index} must have a valid positive integer product_id.");
            }

            if (!isset($item['quantity']) || !is_int($item['quantity']) || $item['quantity'] <= 0) {
                throw new InvalidArgumentException("Cart item at index {$index} must have a valid positive integer quantity.");
            }

            $productId = $item['product_id'];
            $qty = $item['quantity'];

            if (!isset($consolidated[$productId])) {
                $consolidated[$productId] = [
                    'product_id' => $productId,
                    'quantity' => 0,
                ];
            }

            // Check for integer overflow
            if ($consolidated[$productId]['quantity'] > PHP_INT_MAX - $qty) {
                throw new InvalidArgumentException("Consolidated quantity for product {$productId} exceeds maximum limit.");
            }

            $consolidated[$productId]['quantity'] += $qty;
        }

        // Sort keys ascending for deterministic deadlock-free lock acquisition order
        ksort($consolidated, SORT_NUMERIC);

        return $consolidated;
    }
}
