<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayslipItem extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['amount' => 'float', 'full_amount' => 'float'];
}
