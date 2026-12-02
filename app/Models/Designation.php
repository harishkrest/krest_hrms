<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Designation extends Model
{
    use \App\Concerns\BelongsToCompany;
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
    public function grade(): BelongsTo { return $this->belongsTo(Grade::class); }
    public function reportsTo(): BelongsTo { return $this->belongsTo(Designation::class, 'reports_to_designation_id'); }
    public function employees(): HasMany { return $this->hasMany(Employee::class); }
}
