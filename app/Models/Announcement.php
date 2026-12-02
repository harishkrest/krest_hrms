<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    use \App\Concerns\BelongsToCompany;
    protected $guarded = ['id'];
    protected $casts = ['publish_on' => 'date', 'expire_on' => 'date'];

    public function scopeLive($q)
    {
        return $q->whereDate('publish_on', '<=', today())
            ->where(fn ($w) => $w->whereNull('expire_on')->orWhereDate('expire_on', '>=', today()));
    }
}
