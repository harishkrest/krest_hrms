<?php

namespace App\Http\Controllers\Admin;

use App\Models\Branch;
use App\Models\Holiday;

class HolidayController extends MasterController
{
    protected string $icon = 'calendar-heart';

    protected function model(): string { return Holiday::class; }
    protected function title(): string { return 'Holiday'; }
    protected function routeBase(): string { return 'holidays'; }
    protected function searchColumns(): array { return ['name']; }

    protected function query(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::query()->reorder()->orderBy('date');
    }

    protected function fields(): array
    {
        return [
            'date' => ['label' => 'Date', 'type' => 'date', 'rules' => 'required|date', 'col' => 4],
            'name' => ['label' => 'Holiday', 'rules' => 'required|string|max:80', 'col' => 8],
            'branch_id' => ['label' => 'Branch (blank = all branches)', 'type' => 'select', 'col' => 8, 'rules' => 'nullable|tenant_exists:branches',
                'options' => Branch::where('company_id', $this->companyId())->pluck('name', 'id')->all()],
            'is_optional' => ['label' => 'Optional / restricted holiday', 'type' => 'checkbox', 'col' => 4],
        ];
    }

    protected function columns(): array
    {
        return [
            'Date' => fn ($r) => $r->date->format('d M Y, D'),
            'Holiday' => fn ($r) => $r->name,
            'Branch' => fn ($r) => $r->branch?->name ?? 'All branches',
            'Type' => fn ($r) => self::badge(! $r->is_optional, 'Mandatory', 'Optional'),
        ];
    }
}
