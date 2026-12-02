<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialPassItem extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['quantity' => 'float'];
}
