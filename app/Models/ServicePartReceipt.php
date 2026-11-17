<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePartReceipt extends Model
{
    use HasFactory;

    public const CONDITION_MATCHES_SPEC = 'matches_spec_undamaged';
    public const CONDITION_WRONG_SPEC = 'wrong_spec';
    public const CONDITION_DAMAGED = 'damaged';
    public const CONDITION_SHORT_QUANTITY = 'short_quantity';

    public const CONDITIONS = [
        self::CONDITION_MATCHES_SPEC,
        self::CONDITION_WRONG_SPEC,
        self::CONDITION_DAMAGED,
        self::CONDITION_SHORT_QUANTITY,
    ];

    protected $fillable = [
        'service_job_part_id',
        'stocked_part_id',
        'quantity_received',
        'quantity_accepted',
        'quantity_rejected',
        'condition_check',
        'defect_notes',
        'action_taken',
        'supplier_name',
        'supplier_invoice_ref',
        'supplier_cost_kobo',
        'received_by_id',
        'received_at',
    ];

    protected $casts = [
        'quantity_received' => 'integer',
        'quantity_accepted' => 'integer',
        'quantity_rejected' => 'integer',
        'supplier_cost_kobo' => 'integer',
        'received_at' => 'datetime',
    ];

    public function jobPart(): BelongsTo
    {
        return $this->belongsTo(ServiceJobPart::class, 'service_job_part_id');
    }

    public function stockedPart(): BelongsTo
    {
        return $this->belongsTo(WorkshopPart::class, 'stocked_part_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    public function isAccepted(): bool
    {
        return $this->condition_check === self::CONDITION_MATCHES_SPEC
            || ($this->condition_check === self::CONDITION_SHORT_QUANTITY && $this->quantity_accepted > 0);
    }
}
