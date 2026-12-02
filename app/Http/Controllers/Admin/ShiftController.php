<?php

namespace App\Http\Controllers\Admin;

use App\Models\Shift;
use Illuminate\Database\Eloquent\Model;

class ShiftController extends MasterController
{
    protected string $icon = 'clock-history';

    protected function model(): string { return Shift::class; }
    protected function title(): string { return 'Shift'; }
    protected function routeBase(): string { return 'shifts'; }

    protected function fields(): array
    {
        return [
            'code' => ['label' => 'Code', 'rules' => 'required|string|max:20|unique:shifts,code', 'col' => 4],
            'name' => ['label' => 'Shift Name', 'rules' => 'required|string|max:60', 'col' => 8],
            'start_time' => ['label' => 'Start Time', 'type' => 'time', 'rules' => 'required', 'col' => 3],
            'end_time' => ['label' => 'End Time', 'type' => 'time', 'rules' => 'required', 'col' => 3],
            'grace_minutes' => ['label' => 'Grace (min)', 'type' => 'number', 'rules' => 'required|integer|min:0', 'col' => 3],
            'break_minutes' => ['label' => 'Break (min)', 'type' => 'number', 'rules' => 'required|integer|min:0', 'col' => 3],
            'half_day_minutes' => ['label' => 'Half-day Minutes', 'type' => 'number', 'rules' => 'required|integer|min:0', 'col' => 4],
            'full_day_minutes' => ['label' => 'Full-day Minutes', 'type' => 'number', 'rules' => 'required|integer|min:0', 'col' => 4],
            'weekly_offs' => ['label' => 'Weekly Offs', 'type' => 'multiselect', 'rules' => 'nullable|array', 'col' => 4,
                'options' => ['0' => 'Sunday', '1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday']],
            'is_night_shift' => ['label' => 'Night shift (crosses midnight)', 'type' => 'checkbox', 'col' => 4],
            'overtime_eligible' => ['label' => 'Overtime eligible', 'type' => 'checkbox', 'col' => 4],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 4, 'default' => true],
        ];
    }

    protected function beforeSave(array $data, ?Model $model): array
    {
        $data['weekly_offs'] = implode(',', $data['weekly_offs'] ?? []);
        return $data;
    }

    protected function columns(): array
    {
        $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        return [
            'Code' => fn ($r) => $r->code,
            'Shift' => fn ($r) => $r->name,
            'Timing' => fn ($r) => substr($r->start_time, 0, 5).' - '.substr($r->end_time, 0, 5),
            'Grace' => fn ($r) => $r->grace_minutes.' min',
            'Weekly Off' => fn ($r) => collect($r->weeklyOffDays())->map(fn ($d) => $days[$d])->implode(', ') ?: '-',
            'Night' => fn ($r) => self::badge($r->is_night_shift, 'Yes', 'No'),
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
