<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockCountItem extends Model
{
    use HasFactory;

    public const REASON_DAMAGED_FAULTY = 'damaged_faulty';
    public const REASON_STOCKTAKE_CORRECTION = 'stocktake_correction';
    public const REASON_DELIVERY_RECEIVED = 'delivery_received';
    public const REASON_IN_STORE_SALE = 'in_store_sale';
    public const REASON_RETURN_TO_STOCK = 'return_to_stock';

    public const REASONS = [
        self::REASON_DAMAGED_FAULTY,
        self::REASON_STOCKTAKE_CORRECTION,
        self::REASON_DELIVERY_RECEIVED,
        self::REASON_IN_STORE_SALE,
        self::REASON_RETURN_TO_STOCK,
    ];

    protected $fillable = [
        'stock_count_id',
        'product_id',
        'snapshot_on_hand',
        'snapshot_reserved',
        'snapshot_version',
        'snapshot_captured_at',
        'counted_quantity',
        'difference',
        'reason_code',
        'notes',
    ];

    protected $casts = [
        'stock_count_id' => 'integer',
        'product_id' => 'integer',
        'snapshot_on_hand' => 'integer',
        'snapshot_reserved' => 'integer',
        'snapshot_version' => 'integer',
        'snapshot_captured_at' => 'datetime',
        'counted_quantity' => 'integer',
        'difference' => 'integer',
    ];

    protected static function booted(): void
    {
        // Guard against altering items of non-draft sessions
        static::updating(function (StockCountItem $item) {
            if ($item->stockCount && $item->stockCount->status !== StockCount::STATUS_DRAFT) {
                throw new LogicException(
                    "Cannot modify count item (ID: {$item->id}) because the associated stock count session '{$item->stockCount->count_reference}' is in '{$item->stockCount->status}' status."
                );
            }
        });

        // Guard against deleting items of non-draft sessions
        static::deleting(function (StockCountItem $item) {
            if ($item->stockCount && $item->stockCount->status !== StockCount::STATUS_DRAFT) {
                throw new LogicException(
                    "Cannot delete count item (ID: {$item->id}) because the associated stock count session '{$item->stockCount->count_reference}' is in '{$item->stockCount->status}' status."
                );
            }
        });
    }

    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
