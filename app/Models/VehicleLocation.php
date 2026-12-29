<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleLocation extends Model
{
    protected $guarded = [];

    public const RETIRED = ['تم الشراء', 'داخل الحاوية', 'داخل حاوية'];

    protected static function booted(): void
    {
        static::addGlobalScope('currentLocations', fn ($query) => $query->whereNotIn('name_ar', self::RETIRED));
    }

    public static function selectable()
    {
        return \Illuminate\Validation\Rule::exists('vehicle_locations', 'id')
            ->where('enabled', true)->whereNotIn('name_ar', self::RETIRED);
    }

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'is_delivery_default' => 'boolean', 'has_garage' => 'boolean'];
    }
}
