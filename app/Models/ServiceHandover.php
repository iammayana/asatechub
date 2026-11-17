<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceHandover extends Model
{
    use HasFactory;

    public const COLLECTOR_CUSTOMER = 'customer';
    public const COLLECTOR_REPRESENTATIVE = 'representative';

    public const ID_TYPE_NATIONAL_ID = 'national_id';
    public const ID_TYPE_DRIVERS_LICENSE = 'drivers_license';
    public const ID_TYPE_VOTERS_CARD = 'voters_card';
    public const ID_TYPE_PASSPORT = 'passport';
    public const ID_TYPE_WORK_STUDENT_ID = 'work_student_id';

    public const ALLOWED_ID_TYPES = [
        self::ID_TYPE_NATIONAL_ID => 'National Identity Card (NIN)',
        self::ID_TYPE_DRIVERS_LICENSE => "Driver's License",
        self::ID_TYPE_VOTERS_CARD => "Voter's Card",
        self::ID_TYPE_PASSPORT => 'International Passport',
        self::ID_TYPE_WORK_STUDENT_ID => 'Workplace / Student ID Card',
    ];

    protected $fillable = [
        'service_job_id',
        'service_collection_code_id',
        'released_by_id',
        'collector_type',
        'collector_name',
        'collector_phone',
        'representative_relationship',
        'id_type_inspected',
        'is_owner_override',
        'override_reason',
        'override_by_id',
        'condition_verified',
        'condition_notes',
        'accessories_reconciled',
        'accessories_notes',
        'power_on_tested',
        'customer_acknowledged',
        'acknowledged_at',
        'released_at',
        'handover_notes',
    ];

    protected $casts = [
        'is_owner_override' => 'boolean',
        'condition_verified' => 'boolean',
        'accessories_reconciled' => 'boolean',
        'power_on_tested' => 'boolean',
        'customer_acknowledged' => 'boolean',
        'acknowledged_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function collectionCode(): BelongsTo
    {
        return $this->belongsTo(ServiceCollectionCode::class, 'service_collection_code_id');
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_id');
    }

    public function overrideBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'override_by_id');
    }

    public function warranty(): HasOne
    {
        return $this->hasOne(ServiceWarranty::class, 'service_handover_id');
    }

    /**
     * Check if collection was performed by an authorized representative.
     */
    public function isRepresentativeCollection(): bool
    {
        return $this->collector_type === self::COLLECTOR_REPRESENTATIVE;
    }
}
