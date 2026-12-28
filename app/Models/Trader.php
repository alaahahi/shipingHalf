<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trader extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['opening_balance' => 'decimal:2'];
    }

    public function aliases()
    {
        return $this->hasMany(TraderAlias::class);
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class);
    }

    public function consigneeVehicles()
    {
        return $this->hasMany(Vehicle::class, 'consignee_trader_id');
    }

    protected function phone(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $this->normalizePhone($value),
            set: fn (?string $value) => $this->normalizePhone($value),
        );
    }

    protected function phone2(): Attribute
    {
        return $this->phone();
    }

    /**
     * Every number of this trader, the main one first; messages go to all of them.
     *
     * @return list<string>
     */
    public function phones(): array
    {
        return array_values(array_unique(array_filter([$this->phone, $this->phone2])));
    }

    private function normalizePhone(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        $value = preg_replace('/[^0-9+]/', '', trim($value));

        return str_starts_with($value, '+')
            ? '+'.str_replace('+', '', substr($value, 1))
            : str_replace('+', '', $value);
    }
}
