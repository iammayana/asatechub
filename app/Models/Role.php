<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use HasFactory;

    public const OWNER = 'owner';
    public const SALES = 'sales';
    public const TECHNICIAN = 'technician';

    public const STAFF_ROLES = [
        self::OWNER,
        self::SALES,
        self::TECHNICIAN,
    ];

    protected $fillable = [
        'name',
        'display_name',
        'description',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
