<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceEstimateItem extends Model
{
    use HasFactory;

    public const TYPE_PART = 'part';
    public const TYPE_LABOUR = 'labour';

    public const TYPES = [
        self::TYPE_PART,
        self::TYPE_LABOUR,
    ];

    protected $fillable = [
        'service_estimate_id',
        'item_type',
        'description',
        'quantity',
        'unit_price_kobo',
        'total_price_kobo',
        'is_absorbed_diagnosis',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_kobo' => 'integer',
        'total_price_kobo' => 'integer',
        'is_absorbed_diagnosis' => 'boolean',
    ];

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(ServiceEstimate::class, 'service_estimate_id');
    }

    public function jobPart(): HasOne
    {
        return $this->hasOne(ServiceJobPart::class, 'service_estimate_item_id');
    }

    public function isPart(): bool
    {
        return $this->item_type === self::TYPE_PART;
    }

    public function isLabour(): bool
    {
        return $this->item_type === self::TYPE_LABOUR;
    }
}
