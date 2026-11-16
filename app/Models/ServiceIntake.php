<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceIntake extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const CONSENT_IN_PERSON_VERBAL = 'in_person_verbal_staff_recorded';
    public const CONSENT_IN_PERSON_DIGITAL = 'in_person_digital_counter_tick';
    public const CONSENT_ONLINE_CHECKBOX = 'online_customer_booking_checkbox';

    public const CONSENT_METHODS = [
        self::CONSENT_IN_PERSON_VERBAL,
        self::CONSENT_IN_PERSON_DIGITAL,
        self::CONSENT_ONLINE_CHECKBOX,
    ];

    protected $fillable = [
        'service_job_id',
        'intake_staff_id',
        'physical_condition_notes',
        'accessories_verified',
        'intake_photos',
        'disclosed_fee_kobo',
        'policy_version',
        'policy_text_snapshot',
        'acknowledged_at',
        'consent_method',
        'staff_attestation_note',
    ];

    protected $casts = [
        'intake_photos' => 'array',
        'disclosed_fee_kobo' => 'integer',
        'acknowledged_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function intakeStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'intake_staff_id');
    }
}
