<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use \App\Concerns\BelongsToCompany;
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = [
        'latitude' => 'float', 'longitude' => 'float',
        'pt_applicable' => 'boolean', 'lwf_applicable' => 'boolean', 'is_active' => 'boolean',
    ];

    public function employees(): HasMany { return $this->hasMany(Employee::class); }

    public function hasGeofence(): bool
    {
        return $this->latitude !== null && $this->longitude !== null && $this->geofence_radius_m > 0;
    }
}
