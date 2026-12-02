<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserDevice extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['is_blocked' => 'boolean', 'last_seen_at' => 'datetime'];
}
