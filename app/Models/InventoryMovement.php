<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventoryMovement extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'movement_type',
        'inventory_version',
        'delta_on_hand',
        'delta_reserved',
        'before_on_hand',
        'after_on_hand',
        'before_reserved',
        'after_reserved',
        'reason',
        'reference_id',
        'staff_id',
        'notes',
        'created_at',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'inventory_version' => 'integer',
        'delta_on_hand' => 'integer',
        'delta_reserved' => 'integer',
        'before_on_hand' => 'integer',
        'after_on_hand' => 'integer',
        'before_reserved' => 'integer',
        'after_reserved' => 'integer',
        'staff_id' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (InventoryMovement $movement) {
            // Strict transaction boundary enforcement:
            // Do NOT permit silent auto-allocation outside the locked inventory transaction.
            if (empty($movement->inventory_version) || (int) $movement->inventory_version <= 0) {
                throw new LogicException(
                    "InventoryMovement requires an explicit positive inventory_version allocated within the locked inventory transaction."
                );
            }
        });

        // Immutable append-only audit ledger
        static::updating(function () {
            throw new LogicException('Inventory movements are immutable and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Inventory movements are permanent and cannot be deleted.');
        });
    }

    public function newEloquentBuilder($query): Builder
    {
        return new class($query) extends Builder {
            public function update(array $values): int
            {
                throw new LogicException('Bulk updating of inventory movements is forbidden.');
            }

            public function delete(): mixed
            {
                throw new LogicException('Bulk deletion of inventory movements is forbidden.');
            }
        };
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
