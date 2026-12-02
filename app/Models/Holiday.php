<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Holiday extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['date' => 'date', 'is_optional' => 'boolean'];

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
}
