<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceJobDiagnosis extends Model
{
    use HasFactory;

    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_UNREPAIRABLE = 'unrepairable';

    public const STATUSES = [
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_UNREPAIRABLE,
    ];

    protected $fillable = [
        'service_job_id',
        'technician_id',
        'internal_bench_notes',
        'customer_summary',
        'diagnostic_status',
        'completed_at',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function isCompleted(): bool
    {
        return $this->diagnostic_status === self::STATUS_COMPLETED;
    }

    public function isUnrepairable(): bool
    {
        return $this->diagnostic_status === self::STATUS_UNREPAIRABLE;
    }
}
