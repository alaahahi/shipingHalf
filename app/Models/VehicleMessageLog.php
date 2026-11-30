<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleMessageLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'replied_at' => 'datetime'];
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function trader()
    {
        return $this->belongsTo(Trader::class);
    }
}
