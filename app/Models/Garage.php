<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Garage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class);
    }

    /** All garages in display order, for pickers; empty before the migration has run. */
    public static function choices()
    {
        return Schema::hasTable('garages') ? static::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'enabled']) : collect();
    }
}
