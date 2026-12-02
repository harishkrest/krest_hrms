<?php

namespace App\Models;

use App\Concerns\Auditable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    use \App\Concerns\BelongsToCompany;
    use Auditable;

    protected $guarded = ['id'];
    protected $casts = ['is_night_shift' => 'boolean', 'overtime_eligible' => 'boolean', 'is_active' => 'boolean'];

    /** @return int[] 0=Sunday .. 6=Saturday */
    public function weeklyOffDays(): array
    {
        return array_map('intval', array_filter(explode(',', (string) $this->weekly_offs), fn ($v) => $v !== ''));
    }

    public function isWeeklyOff(CarbonInterface $date): bool
    {
        return in_array($date->dayOfWeek, $this->weeklyOffDays(), true);
    }

    public function label(): string
    {
        return sprintf('%s (%s - %s)', $this->name, substr($this->start_time, 0, 5), substr($this->end_time, 0, 5));
    }
}
