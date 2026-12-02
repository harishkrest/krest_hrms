<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Variable pay for a month: arrears, incentive, reimbursement, bonus, recovery. */
class PayrollInput extends Model
{
    use \App\Concerns\BelongsToCompany;

    protected $guarded = ['id'];
    protected $casts = ['amount' => 'float', 'is_taxable' => 'boolean'];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
