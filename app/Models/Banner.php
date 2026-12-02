<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Homepage promotional banner with single-active database lock invariant.
 */
class Banner extends Model
{
    use HasFactory;

    protected $fillable = [
        'headline',
        'subtext',
        'button_text',
        'button_link',
        'image_path',
        'image_alt_text',
        'start_date',
        'expiry_date',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'expiry_date' => 'date',
            'is_active' => 'boolean',
            'active_lock_key' => 'integer',
            'activated_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function scopeCurrentlyVisible(Builder $query, ?Carbon $date = null): Builder
    {
        $today = ($date ?? Carbon::today('Africa/Lagos'))->toDateString();

        return $query->where('is_active', true)
            ->where(function (Builder $q) use ($today) {
                $q->whereNull('start_date')
                    ->orWhere('start_date', '<=', $today);
            })
            ->where(function (Builder $q) use ($today) {
                $q->whereNull('expiry_date')
                    ->orWhere('expiry_date', '>=', $today);
            });
    }
}
