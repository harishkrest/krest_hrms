<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatePass;
use App\Services\GateService;
use Illuminate\Http\Request;

class GatePassController extends Controller
{
    public function index(Request $request)
    {
        return view('gate.passes.index', [
            'passes' => GatePass::with('employee.department')
                ->whereHas('employee', fn ($q) => $q->where('company_id', $this->companyId()))
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->when($request->date, fn ($q, $d) => $q->whereDate('date', $d))
                ->latest()->paginate(25)->withQueryString(),
            'outside' => GatePass::where('status', 'out')->count(),
            'overdue' => GatePass::where('status', 'out')->where('expected_return_at', '<', now())->count(),
        ]);
    }

    public function markOut(GatePass $gatePass, GateService $gate)
    {
        $gate->gatePassOut($gatePass, auth()->user());
        return back()->with('success', 'Exit recorded.');
    }

    public function markReturn(GatePass $gatePass, GateService $gate)
    {
        $gate->gatePassReturn($gatePass, auth()->user());
        return back()->with('success', 'Return recorded.');
    }
}
