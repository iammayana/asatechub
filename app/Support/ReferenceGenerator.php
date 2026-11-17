<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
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
    public const PREFIX_RECEIPT = 'RCP';
    public const PREFIX_EXCESS = 'EXC';
    public const PREFIX_WARRANTY = 'WAR';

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

    /**
     * Atomically allocate the next service reference (SRV-YYYY-XXXX) using the
     * persistent sequence counter table with pessimistic row-locking.
     * Must be called within an active database transaction.
     */
    public static function allocateServiceReference(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');

        // 1. Ensure yearly sequence row exists atomically
        DB::table('service_reference_sequences')->insertOrIgnore([
            'year' => $year,
            'last_sequence' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Lock the persistent sequence row within the active transaction
        $sequenceRow = DB::table('service_reference_sequences')
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        $nextSeq = (int) $sequenceRow->last_sequence + 1;

        // 3. Atomically advance counter
        DB::table('service_reference_sequences')
            ->where('year', $year)
            ->update([
                'last_sequence' => $nextSeq,
                'updated_at' => now(),
            ]);

        $reference = sprintf('%s-%04d-%04d', self::PREFIX_SERVICE, $year, $nextSeq);
        self::validate($reference, self::PREFIX_SERVICE);

        return $reference;
    }

    /**
     * Atomically allocate the next official service receipt reference (RCP-YYYY-XXXX) using the
     * persistent sequence counter table with pessimistic row-locking.
     * Must be called within an active database transaction.
     */
    public static function allocateReceiptReference(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');

        // 1. Ensure yearly sequence row exists atomically
        DB::table('service_receipt_sequences')->insertOrIgnore([
            'year' => $year,
            'last_sequence' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Lock the persistent sequence row within the active transaction
        $sequenceRow = DB::table('service_receipt_sequences')
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        $nextSeq = (int) $sequenceRow->last_sequence + 1;

        // 3. Atomically advance counter
        DB::table('service_receipt_sequences')
            ->where('year', $year)
            ->update([
                'last_sequence' => $nextSeq,
                'updated_at' => now(),
            ]);

        $reference = sprintf('%s-%04d-%04d', self::PREFIX_RECEIPT, $year, $nextSeq);
        self::validate($reference, self::PREFIX_RECEIPT);

        return $reference;
    }

    /**
     * Allocate an excess liability reference (EXC-YYYY-XXXX).
     */
    public static function allocateExcessReference(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');

        $latest = DB::table('service_payments')
            ->where('excess_reference', 'like', self::PREFIX_EXCESS . "-{$year}-%")
            ->orderBy('excess_reference', 'desc')
            ->value('excess_reference');

        $nextSeq = 1;
        if ($latest && preg_match('/^' . self::PREFIX_EXCESS . '-(\d{4})-(\d{4,})$/', $latest, $matches)) {
            $nextSeq = (int) $matches[2] + 1;
        }

        $reference = sprintf('%s-%04d-%04d', self::PREFIX_EXCESS, $year, $nextSeq);
        self::validate($reference, self::PREFIX_EXCESS);

        return $reference;
    }

    /**
     * Atomically allocate the next service warranty reference (WAR-YYYY-XXXX) using the
     * persistent sequence counter table with pessimistic row-locking.
     * Must be called within an active database transaction.
     */
    public static function allocateWarrantyReference(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');

        // 1. Ensure yearly sequence row exists atomically
        DB::table('service_warranty_sequences')->insertOrIgnore([
            'year' => $year,
            'last_sequence' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2. Lock the persistent sequence row within the active transaction
        $sequenceRow = DB::table('service_warranty_sequences')
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        $nextSeq = (int) $sequenceRow->last_sequence + 1;

        // 3. Atomically advance counter
        DB::table('service_warranty_sequences')
            ->where('year', $year)
            ->update([
                'last_sequence' => $nextSeq,
                'updated_at' => now(),
            ]);

        $reference = sprintf('%s-%04d-%04d', self::PREFIX_WARRANTY, $year, $nextSeq);
        self::validate($reference, self::PREFIX_WARRANTY);

        return $reference;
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
            self::PREFIX_RECEIPT => '/^RCP-\d{4}-\d{4,}$/',
            self::PREFIX_EXCESS => '/^EXC-\d{4}-\d{4,}$/',
            self::PREFIX_WARRANTY => '/^WAR-\d{4}-\d{4,}$/',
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
