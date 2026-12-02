<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['opening' => 'float', 'credited' => 'float', 'used' => 'float', 'adjusted' => 'float'];

    public function leaveType(): BelongsTo { return $this->belongsTo(LeaveType::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    public function getAvailableAttribute(): float
    {
        return round($this->opening + $this->credited + $this->adjusted - $this->used, 1);
    }
}
