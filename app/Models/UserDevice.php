<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserDevice extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['is_blocked' => 'boolean', 'last_seen_at' => 'datetime'];
}
