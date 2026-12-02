<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionInvoice extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['period_from' => 'date', 'period_to' => 'date', 'paid_at' => 'datetime',
        'amount' => 'float', 'tax' => 'float', 'total' => 'float'];

    public function plan(): BelongsTo { return $this->belongsTo(Plan::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
}
