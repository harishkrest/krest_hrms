<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleEntry extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['entry_at' => 'datetime', 'exit_at' => 'datetime'];
}
