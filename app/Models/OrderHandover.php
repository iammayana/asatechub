<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderHandover extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'handover_type',
        'collection_code_id',
        'collector_name',
        'collector_phone',
        'collector_relationship',
        'id_type_presented',
        'id_reference_masked',
        'recipient_signature_present',
        'is_owner_override',
        'owner_override_reason',
        'staff_user_id',
        'handed_over_at',
        'notes',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'collection_code_id' => 'integer',
        'recipient_signature_present' => 'boolean',
        'is_owner_override' => 'boolean',
        'staff_user_id' => 'integer',
        'handed_over_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Completed handover records are permanent audit records and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Completed handover records are permanent audit records and cannot be deleted.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function collectionCode(): BelongsTo
    {
        return $this->belongsTo(OrderCollectionCode::class, 'collection_code_id');
    }

    public function staffUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }
}
