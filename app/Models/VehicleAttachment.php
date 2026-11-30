<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleAttachment extends Model
{
    protected $guarded = [];

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }
}
