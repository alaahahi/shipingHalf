<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleLocationHistory extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime'];
    }

    public function fromLocation() { return $this->belongsTo(VehicleLocation::class, 'from_location_id')->withoutGlobalScope('currentLocations'); }
    public function toLocation() { return $this->belongsTo(VehicleLocation::class, 'to_location_id')->withoutGlobalScope('currentLocations'); }
}
