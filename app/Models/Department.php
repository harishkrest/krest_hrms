<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use \App\Concerns\BelongsToCompany;
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function parent(): BelongsTo { return $this->belongsTo(Department::class, 'parent_id'); }
    public function head(): BelongsTo { return $this->belongsTo(Employee::class, 'head_employee_id'); }
    public function employees(): HasMany { return $this->hasMany(Employee::class); }
    public function designations(): HasMany { return $this->hasMany(Designation::class); }
}
