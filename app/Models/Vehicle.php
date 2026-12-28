<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class Vehicle extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $appends = ['total_cost'];

    /** Cars whose location was changed at least once between two dates (inclusive, whole days); either end may be open. */
    public function scopeLocationChangedBetween(Builder $query, ?string $from, ?string $to): Builder
    {
        if (! filled($from) && ! filled($to)) return $query;

        return $query->whereHas('locationHistory', function (Builder $history) use ($from, $to) {
            if (filled($from)) $history->where('changed_at', '>=', Carbon::parse($from)->startOfDay());
            if (filled($to)) $history->where('changed_at', '<=', Carbon::parse($to)->endOfDay());
        });
    }

    public function scopeMatchingSearch(Builder $query, string $term): Builder
    {
        $like = "%{$term}%";

        return $query->where(function (Builder $matches) use ($like, $term) {
            foreach (['vin', 'stock_no', 'lot_no', 'make', 'model', 'color', 'bill_of_lading', 'release_status', 'crossing_point', 'destination', 'consignee_name', 'internal_driver_name', 'source'] as $column) {
                $matches->orWhere($column, 'like', $like);
            }
            if (is_numeric($term)) $matches->orWhere('year', (int) $term);

            $matches->orWhereHas('trader', fn (Builder $trader) => $trader->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('phone2', 'like', $like))
                ->orWhereHas('consigneeTrader', fn (Builder $trader) => $trader->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('phone2', 'like', $like))
                ->orWhereHas('container', fn (Builder $container) => $container->where('container_no', 'like', $like)->orWhere('bill_of_lading', 'like', $like))
                ->orWhereHas('roadShipment', fn (Builder $shipment) => $shipment->where('reference', 'like', $like)->orWhere('carrier_name', 'like', $like)->orWhere('truck_plate', 'like', $like)->orWhere('driver_name', 'like', $like)->orWhere('driver_phone', 'like', $like))
                ->orWhereHas('location', fn (Builder $location) => $location->where('name_ar', 'like', $like)->orWhere('name_en', 'like', $like));
        });
    }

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

    public function garage()
    {
        return $this->belongsTo(Garage::class);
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
