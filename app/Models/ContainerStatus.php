<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContainerStatus extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    public function containers()
    {
        return $this->hasMany(Container::class);
    }
}
