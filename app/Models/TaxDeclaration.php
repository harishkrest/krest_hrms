<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxDeclaration extends Model
{
    use \App\Concerns\BelongsToCompany;

    protected $guarded = ['id'];
    protected $casts = ['items' => 'array', 'previous_employer_income' => 'float', 'previous_employer_tds' => 'float'];

    public const ITEMS = [
        'sec_80c' => 'Sec 80C (PF, PPF, LIC, ELSS, tuition…)',
        'sec_80d' => 'Sec 80D (medical insurance)',
        'sec_80ccd1b' => 'Sec 80CCD(1B) (NPS)',
        'sec_24b' => 'Sec 24(b) home-loan interest',
        'sec_80e' => 'Sec 80E education-loan interest',
        'sec_80g' => 'Sec 80G donations (eligible amount)',
        'rent_paid_monthly' => 'Rent paid per month (HRA)',
        'other_income' => 'Other income (interest etc.)',
    ];

    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }

    public function item(string $k): float
    {
        return (float) ($this->items[$k] ?? 0);
    }
}
