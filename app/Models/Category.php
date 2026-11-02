<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    public const CATEGORY_LAPTOPS = 'Laptops';
    public const CATEGORY_DESKTOPS = 'Desktops';
    public const CATEGORY_PROJECTORS = 'Projectors';
    public const CATEGORY_PRINTERS = 'Printers';
    public const CATEGORY_ACCESSORIES = 'Accessories';
    public const CATEGORY_OTHER_ICT = 'Other ICT Equipment';

    public const SIX_TAXONOMY_CATEGORIES = [
        self::CATEGORY_LAPTOPS => 'Computing solutions for students, professionals, businesses, and everyday users.',
        self::CATEGORY_DESKTOPS => 'Desktop computer systems for home, office, educational, and business use.',
        self::CATEGORY_PROJECTORS => 'Presentation equipment for meetings, classrooms, training, and business presentations.',
        self::CATEGORY_PRINTERS => 'Printing equipment for personal, educational, and office requirements.',
        self::CATEGORY_ACCESSORIES => 'Essential accessories, monitors, keyboards, mice, cables, hubs, stands, bags, and chargers.',
        self::CATEGORY_OTHER_ICT => 'Specialized technology equipment selected according to customer requirements and availability.',
    ];

    protected $fillable = [
        'name',
        'slug',
        'description',
        'display_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'display_order' => 'integer',
    ];
}
