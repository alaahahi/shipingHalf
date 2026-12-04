<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleAttachment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['external' => 'boolean'];
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }
}
