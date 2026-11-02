<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'product_spec_summary',
        'unit_price_kobo',
        'quantity',
        'line_total_kobo',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'product_id' => 'integer',
        'unit_price_kobo' => 'integer',
        'quantity' => 'integer',
        'line_total_kobo' => 'integer',
    ];

    protected static function booted(): void
    {
        // Immutable price and product snapshot
        static::updating(function () {
            throw new LogicException('Order line items are immutable snapshots and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Order line items are permanent financial snapshots and cannot be deleted.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getUnitPriceMoneyAttribute(): Money
    {
        return Money::fromKobo($this->unit_price_kobo);
    }

    public function getLineTotalMoneyAttribute(): Money
    {
        return Money::fromKobo($this->line_total_kobo);
    }
}
