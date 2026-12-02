<?php

namespace App\Http\Controllers\Admin;

use App\Models\Branch;
use App\Models\User;

class BranchController extends MasterController
{
    protected string $icon = 'geo-alt';
    protected ?string $description = 'Branches, plants and sites. Latitude/longitude + radius define the attendance geofence.';

    protected function model(): string { return Branch::class; }
    protected function title(): string { return 'Branch & Location'; }
    protected function routeBase(): string { return 'branches'; }

    protected function fields(): array
    {
        return [
            'code' => ['label' => 'Branch Code', 'rules' => 'required|string|max:20|unique:branches,code', 'col' => 4],
            'name' => ['label' => 'Branch Name', 'rules' => 'required|string|max:120', 'col' => 8],
            'type' => ['label' => 'Type', 'type' => 'select', 'rules' => 'required', 'col' => 4,
                'options' => ['office' => 'Office', 'factory' => 'Factory', 'plant' => 'Plant', 'site' => 'Project Site', 'client_site' => 'Client Site']],
            'city' => ['label' => 'City', 'rules' => 'nullable|string|max:60', 'col' => 4],
            'state' => ['label' => 'State', 'rules' => 'nullable|string|max:60', 'col' => 4, 'help' => 'Used for Professional Tax slabs'],
            'address' => ['label' => 'Address', 'type' => 'textarea', 'rules' => 'nullable|string|max:500', 'col' => 12],
            'latitude' => ['label' => 'Latitude', 'type' => 'number', 'step' => 'any', 'rules' => 'nullable|numeric|between:-90,90', 'col' => 4],
            'longitude' => ['label' => 'Longitude', 'type' => 'number', 'step' => 'any', 'rules' => 'nullable|numeric|between:-180,180', 'col' => 4],
            'geofence_radius_m' => ['label' => 'Geofence Radius (m)', 'type' => 'number', 'rules' => 'required|integer|min:10|max:50000', 'col' => 4],
            'hr_manager_id' => ['label' => 'Branch HR Manager', 'type' => 'select', 'col' => 6,
                'options' => User::whereIn('role', ['hr_manager', 'super_admin'])->pluck('name', 'id')->all(), 'rules' => 'nullable|tenant_exists:users'],
            'pt_applicable' => ['label' => 'Professional Tax applicable', 'type' => 'checkbox', 'col' => 3],
            'lwf_applicable' => ['label' => 'LWF applicable', 'type' => 'checkbox', 'col' => 3],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 3, 'default' => true],
        ];
    }

    protected function columns(): array
    {
        return [
            'Code' => fn ($r) => $r->code,
            'Name' => fn ($r) => $r->name,
            'City / State' => fn ($r) => trim($r->city.', '.$r->state, ', '),
            'Geofence' => fn ($r) => $r->hasGeofence() ? "{$r->latitude}, {$r->longitude} ({$r->geofence_radius_m} m)" : 'Not set',
            'Employees' => fn ($r) => (string) $r->employees()->count(),
            'Status' => fn ($r) => self::badge($r->is_active),
        ];
    }
}
