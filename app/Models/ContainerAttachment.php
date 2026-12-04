<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContainerAttachment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['external' => 'boolean'];
    }

    public function container()
    {
        return $this->belongsTo(Container::class);
    }
}
