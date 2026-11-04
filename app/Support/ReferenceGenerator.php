<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

/**
 * Enforces ASATECHUB strict reference namespaces:
 * - Orders: ASH-YYYY-XXXX
 * - Services: SRV-YYYY-XXXX
 * - Quotes: QTE-YYYY-XXXX
 * - Refunds: RFD-YYYY-XXXX
 *
 * Namespaces must NEVER be mixed.
 */
final class ReferenceGenerator
{
    public const PREFIX_ORDER = 'ASH';
    public const PREFIX_SERVICE = 'SRV';
    public const PREFIX_QUOTE = 'QTE';
    public const PREFIX_REFUND = 'RFD';
    public const PREFIX_STOCK_IN = 'REC';
    public const PREFIX_STOCK_COUNT = 'STK';

    public static function generateStockInReference(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');
        $random = strtoupper(bin2hex(random_bytes(3)));

        return sprintf('%s-%04d-%s', self::PREFIX_STOCK_IN, $year, $random);
    }

    public static function generateStockCountReference(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');
        $random = strtoupper(bin2hex(random_bytes(3)));

        return sprintf('%s-%04d-%s', self::PREFIX_STOCK_COUNT, $year, $random);
    }

    public static function generateOrderReference(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');

        // Query the latest order reference for this year
        $latest = Order::where('reference', 'like', self::PREFIX_ORDER . "-{$year}-%")
            ->orderBy('reference', 'desc')
            ->value('reference');

        $nextSeq = 1;
        if ($latest && preg_match('/^' . self::PREFIX_ORDER . '-(\d{4})-(\d{4,})$/', $latest, $matches)) {
            $nextSeq = (int) $matches[2] + 1;
        }

        return sprintf('%s-%04d-%04d', self::PREFIX_ORDER, $year, $nextSeq);
    }

    public static function validate(string $reference, string $expectedPrefix): bool
    {
        $pattern = match ($expectedPrefix) {
            self::PREFIX_ORDER => '/^ASH-\d{4}-\d{4,}$/',
            self::PREFIX_SERVICE => '/^SRV-\d{4}-\d{4,}$/',
            self::PREFIX_QUOTE => '/^QTE-\d{4}-\d{4,}$/',
            self::PREFIX_REFUND => '/^RFD-\d{4}-\d{4,}$/',
            self::PREFIX_STOCK_IN => '/^REC-\d{4}-[A-Z0-9]+$/',
            self::PREFIX_STOCK_COUNT => '/^STK-\d{4}-[A-Z0-9]+$/',
            default => throw new InvalidArgumentException("Unknown reference prefix: {$expectedPrefix}"),
        };

        return (bool) preg_match($pattern, $reference);
    }

    /**
     * Determine if a QueryException is a duplicate reference key constraint violation.
     */
    public static function isDuplicateReferenceError(QueryException $e): bool
    {
        $code = (string) ($e->errorInfo[1] ?? '');
        $msg = $e->getMessage();

        return $code === '1062' || str_contains($msg, 'Duplicate entry') || str_contains($msg, 'UNIQUE constraint failed');
    }
}
