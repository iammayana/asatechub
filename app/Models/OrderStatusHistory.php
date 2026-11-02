<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderStatusHistory extends Model
{
    use HasFactory;

    public $timestamps = false;
    protected $table = 'order_status_history';

    protected $fillable = [
        'order_id',
        'status_type',
        'from_status',
        'to_status',
        'actor_id',
        'actor_role',
        'customer_message',
        'internal_note',
        'delay_reason',
        'new_eta',
        'created_at',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'actor_id' => 'integer',
        'created_at' => 'datetime',
        'new_eta' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Order status history records are immutable audit logs and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Order status history records are permanent audit logs and cannot be deleted.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
