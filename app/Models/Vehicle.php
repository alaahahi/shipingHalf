<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class Vehicle extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $appends = ['total_cost'];

    protected static function booted(): void
    {
        static::creating(function (Vehicle $vehicle) {
            if (! $vehicle->vehicle_location_id && Schema::hasTable('vehicle_locations')) {
                $vehicle->vehicle_location_id = VehicleLocation::query()->where('enabled', true)->orderBy('sort_order')->value('id');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'purchased_at' => 'date', 'entry_date' => 'date', 'container_opened_date' => 'date',
            'border_arrival_date' => 'date', 'arrival_date' => 'date', 'purchase_price' => 'decimal:2',
            'sale_price' => 'decimal:2', 'sold_at' => 'date',
            'unloaded_at' => 'date', 'delivery_approved_at' => 'date',
        ];
    }

    public function trader()
    {
        return $this->belongsTo(Trader::class);
    }

    public function consigneeTrader()
    {
        return $this->belongsTo(Trader::class, 'consignee_trader_id');
    }

    public function container()
    {
        return $this->belongsTo(Container::class);
    }

    public function roadShipment()
    {
        return $this->belongsTo(RoadShipment::class);
    }

    public function messageLogs()
    {
        return $this->hasMany(VehicleMessageLog::class);
    }

    public function attachments()
    {
        return $this->hasMany(VehicleAttachment::class);
    }

    public function transportReceipts()
    {
        return $this->hasMany(TransportReceipt::class)->latest('paid_at')->latest('id');
    }

    public function salePayments()
    {
        return $this->hasMany(VehicleSalePayment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }

    public function location()
    {
        return $this->belongsTo(VehicleLocation::class, 'vehicle_location_id');
    }

    public function locationHistory()
    {
        return $this->hasMany(VehicleLocationHistory::class);
    }

    public function getTotalCostAttribute(): string
    {
        return number_format(collect(['purchase_price', 'direct_expenses', 'container_cost', 'road_cost', 'penalties'])->sum(fn ($field) => (float) $this->{$field}), 2, '.', '');
    }
}
