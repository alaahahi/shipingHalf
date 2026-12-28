<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /** Cars that are now at a location where garages are used. */
    public static function arrivedCars(): Builder
    {
        return Vehicle::query()->whereHas('location', fn (Builder $location) => $location->where('has_garage', true));
    }

    /** How many arrived cars each garage holds, and how many have none yet. */
    public static function statistics(): array
    {
        if (! Schema::hasTable('garages')) return ['garages' => [], 'unassigned' => 0, 'total' => 0];

        $counts = static::arrivedCars()->selectRaw('garage_id, count(*) as total')->groupBy('garage_id')->pluck('total', 'garage_id');

        return [
            'garages' => static::choices()->map(fn (Garage $garage) => [
                'id' => $garage->id, 'name' => $garage->name, 'enabled' => $garage->enabled, 'count' => (int) ($counts[$garage->id] ?? 0),
            ])->values()->all(),
            'unassigned' => (int) ($counts[''] ?? 0),
            'total' => (int) $counts->sum(),
        ];
    }
}
