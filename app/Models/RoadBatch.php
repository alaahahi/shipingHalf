<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoadBatch extends Model
{
    protected $fillable = ['name', 'fingerprint', 'groups'];
    protected $casts = ['groups' => 'array'];
    protected $hidden = ['fingerprint'];
}
