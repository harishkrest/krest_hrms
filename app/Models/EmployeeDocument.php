<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['expiry_date' => 'date', 'verified_at' => 'datetime'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
