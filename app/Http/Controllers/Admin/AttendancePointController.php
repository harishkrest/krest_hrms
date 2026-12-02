<?php

namespace App\Http\Controllers\Admin;

use App\Models\AttendancePoint;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** QR gates: each shows a rotating QR on a kiosk screen at the store / office entrance. */
class AttendancePointController extends MasterController
{
    protected string $icon = 'qr-code-scan';
    protected ?string $description = 'Open the kiosk link on a tablet/TV at the gate. Employees scan the rotating QR in the app; the phone must also be inside the geofence.';

    protected function model(): string { return AttendancePoint::class; }
    protected function title(): string { return 'QR Gate'; }
    protected function routeBase(): string { return 'attendance-points'; }
    protected function searchColumns(): array { return ['name']; }

    protected function fields(): array
    {
        return [
            'branch_id' => ['label' => 'Branch / Store', 'type' => 'select', 'rules' => 'required|tenant_exists:branches', 'col' => 6,
                'options' => Branch::orderBy('name')->pluck('name', 'id')->all()],
            'name' => ['label' => 'Gate Name', 'rules' => 'required|string|max:80', 'col' => 6],
            'latitude' => ['label' => 'Gate Latitude (blank = branch)', 'type' => 'number', 'step' => 'any', 'rules' => 'nullable|numeric|between:-90,90', 'col' => 4],
            'longitude' => ['label' => 'Gate Longitude (blank = branch)', 'type' => 'number', 'step' => 'any', 'rules' => 'nullable|numeric|between:-180,180', 'col' => 4],
            'radius_m' => ['label' => 'Geofence radius m (blank = branch)', 'type' => 'number', 'rules' => 'nullable|integer|min:10|max:5000', 'col' => 4],
            'is_active' => ['label' => 'Active', 'type' => 'checkbox', 'col' => 4, 'default' => true],
        ];
    }

    protected function columns(): array
    {
        return [
            'Gate' => fn ($r) => $r->name,
            'Branch' => fn ($r) => $r->branch?->name,
            'Geofence' => fn ($r) => $r->lat() !== null ? round($r->lat(), 5).', '.round($r->lng(), 5).' · '.$r->radius().' m' : new HtmlString('<span class="text-danger">Set branch/gate location</span>'),
            'Kiosk Screen' => fn ($r) => new HtmlString('<a href="'.e($r->kioskUrl()).'" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-display"></i> Open</a> '
                .'<button type="button" class="btn btn-sm btn-light" onclick="navigator.clipboard.writeText(\''.e($r->kioskUrl()).'\');this.innerText=\'Copied\'">Copy link</button>'),
            'Status' => fn ($r) => new HtmlString($r->isOnline() ? '<span class="badge bg-success">Screen online</span>' : '<span class="badge bg-secondary">Screen offline</span>'),
        ];
    }

    /** Regenerate kiosk link + QR secret (e.g. if the link leaked). */
    public function rotate(int $id)
    {
        $p = AttendancePoint::findOrFail($id);
        $p->update(['kiosk_token' => Str::random(48), 'qr_secret' => Str::random(48)]);
        return back()->with('success', "New kiosk link generated for {$p->name}. Open the new link on the gate screen.");
    }
}
