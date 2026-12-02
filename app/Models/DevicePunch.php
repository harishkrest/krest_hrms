<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DevicePunch extends Model
{
    use \App\Concerns\BelongsToCompany;

    protected $guarded = ['id'];
    protected $casts = ['punched_at' => 'datetime', 'processed' => 'boolean'];

    public function device(): BelongsTo { return $this->belongsTo(AttendanceDevice::class, 'device_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
