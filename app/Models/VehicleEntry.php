<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VehicleEntry extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['entry_at' => 'datetime', 'exit_at' => 'datetime'];
}
