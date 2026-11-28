<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailChangeRequest extends Model
{
    use HasFactory;

    public const TOKEN_EXPIRY_MINUTES = 60;

    protected $fillable = [
        'user_id',
        'current_email',
        'new_email',
        'token_hash',
        'expires_at',
        'consumed_at',
        'invalidated_at',
        'requested_ip',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
        'invalidated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return $this->consumed_at === null
            && $this->invalidated_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
