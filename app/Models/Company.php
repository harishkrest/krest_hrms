<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function branches(): HasMany { return $this->hasMany(Branch::class); }
    public function departments(): HasMany { return $this->hasMany(Department::class); }
    public function grades(): HasMany { return $this->hasMany(Grade::class); }
    public function employees(): HasMany { return $this->hasMany(Employee::class); }

    /** Current company for single-company installs; extend for multi-company switching. */
    public static function current(): self
    {
        $id = session('company_id');
        return ($id ? static::find($id) : null) ?? static::where('is_active', true)->orderBy('id')->firstOrFail();
    }
}
