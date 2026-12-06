<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleSalePayment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'date'];
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }
}
