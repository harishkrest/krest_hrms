<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatutoryChallan extends Model
{
    use \App\Concerns\BelongsToCompany;

    protected $guarded = ['id'];
    protected $casts = ['amount' => 'float', 'due_date' => 'date', 'paid_on' => 'date'];

    public function periodLabel(): string
    {
        if ($this->quarter) return "Q{$this->quarter} FY {$this->year}-".substr((string) ($this->year + 1), 2);
        return \Carbon\Carbon::create($this->year, $this->month ?: 1, 1)->format('M Y');
    }
}
