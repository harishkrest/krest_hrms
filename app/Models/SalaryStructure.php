<?php

namespace App\Models;

use App\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryStructure extends Model
{
    use \App\Concerns\BelongsToCompany;
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function items(): HasMany
    {
        return $this->hasMany(SalaryStructureItem::class)->orderBy('sort_order');
    }

    public function grades(): HasMany { return $this->hasMany(Grade::class); }
}
