<?php

namespace App\Http\Controllers\Api;

use App\Models\GatePass;
use App\Models\Visit;
use App\Services\GateService;
use Illuminate\Http\Request;

/** Security / Gate Entry app (PRD §11.5, mock-up section 4). */
class SecurityController extends ApiController
{
    public function dashboard()
    {
        return $this->ok([
            'visitors_inside' => Visit::where('status', 'inside')->count(),
            'expected_today' => Visit::whereIn('status', ['approved', 'pending'])->whereDate('expected_at', today())->count(),
            'pending_host_approval' => Visit::where('status', 'pending')->count(),
            'employees_outside' => GatePass::where('status', 'out')->count(),
            'not_returned' => GatePass::where('status', 'out')->where('expected_return_at', '<', now())->count(),
            'approved_gate_passes' => GatePass::where('status', 'approved')->whereDate('date', today())->count(),
        ]);
    }

    /** Walk-in visitor registration -> returns QR token for the pass. */
    public function register(Request $request, GateService $gate)
    {
        $data = $request->validate(GateService::visitRules());
        $visit = $gate->registerVisit($data, $request->file('photo'), $request->user(), false);
        return $this->ok($visit->toApiArray(), $visit->status === 'approved' ? 'Visitor approved. QR generated.' : 'Host notified. Waiting for approval.', 201);
    }

    public function visits(Request $request)
    {
        $tab = $request->input('tab', 'inside'); // inside | expected | pending | history
        $q = Visit::with(['visitor', 'host.department']);
        match ($tab) {
            'inside' => $q->where('status', 'inside')->orderByDesc('checked_in_at'),
            'expected' => $q->where('status', 'approved')->whereDate('expected_at', today())->orderBy('expected_at'),
            'pending' => $q->where('status', 'pending')->latest(),
            default => $q->whereDate('created_at', '>=', today()->subDays(7))->latest(),
        };
        return $this->ok($q->limit(100)->get()->map->toApiArray()->values());
    }

    public function showVisit(Visit $visit)
    {
        return $this->ok($visit->load(['visitor', 'host.department'])->toApiArray());
    }

    public function checkIn(Request $request, Visit $visit, GateService $gate)
    {
        $gate->checkInVisit($visit->load('visitor', 'host'), $request->user());
        return $this->ok($visit->fresh(['visitor', 'host'])->toApiArray(), 'Visitor Checked In');
    }

    public function checkOut(Visit $visit, GateService $gate)
    {
        $gate->checkOutVisit($visit);
        return $this->ok($visit->fresh(['visitor', 'host'])->toApiArray(), 'Visitor Checked Out');
    }

    public function scan(Request $request, GateService $gate)
    {
        $data = $request->validate(['code' => 'required|string|max:60']);
        $r = $gate->scan($data['code'], $request->user());
        return $this->ok($r, $r['message']);
    }

    public function gatePasses(Request $request)
    {
        $status = $request->input('status', 'approved');
        $rows = GatePass::with('employee')->where('status', $status)
            ->when($status === 'approved', fn ($q) => $q->whereDate('date', today()))
            ->latest()->limit(100)->get();
        return $this->ok($rows->map->toApiArray()->values());
    }

    public function gatePassOut(Request $request, GatePass $gatePass, GateService $gate)
    {
        $gate->gatePassOut($gatePass, $request->user());
        return $this->ok($gatePass->fresh('employee')->toApiArray(), 'Exit recorded');
    }

    public function gatePassReturn(Request $request, GatePass $gatePass, GateService $gate)
    {
        $gate->gatePassReturn($gatePass, $request->user());
        return $this->ok($gatePass->fresh('employee')->toApiArray(), 'Return recorded');
    }
}
