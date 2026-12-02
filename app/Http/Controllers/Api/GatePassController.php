<?php

namespace App\Http\Controllers\Api;

use App\Models\GatePass;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class GatePassController extends ApiController
{
    public function index(Request $request)
    {
        $rows = GatePass::with('employee')->where('employee_id', $this->employee($request)->id)->latest()->limit(50)->get();
        return $this->ok($rows->map->toApiArray()->values());
    }

    public function store(Request $request, ApprovalService $approvals)
    {
        $e = $this->employee($request);
        $data = $request->validate([
            'pass_type' => 'required|in:'.implode(',', array_keys(config('hrms.gate_pass_types'))),
            'out_time' => 'required|date|after_or_equal:'.now()->subMinutes(15)->toDateTimeString(),
            'expected_return_at' => 'nullable|date|after:out_time',
            'reason' => 'required|string|max:250',
            'destination' => 'nullable|string|max:150',
            'contact_number' => 'nullable|string|max:20',
        ]);
        $pass = GatePass::create($data + ['employee_id' => $e->id, 'date' => Carbon::parse($data['out_time'])->toDateString(), 'status' => 'pending']);
        $approvals->start($pass, $e->company_id);
        return $this->ok($pass->fresh('employee')->toApiArray(), 'Gate pass requested', 201);
    }

    public function cancel(Request $request, GatePass $gatePass, ApprovalService $approvals)
    {
        abort_unless($gatePass->employee_id == $this->employee($request)->id, 404);
        if (! in_array($gatePass->status, ['pending', 'approved'], true)) {
            return $this->fail('This pass can no longer be cancelled.');
        }
        $approvals->cancel($gatePass);
        $gatePass->update(['status' => 'cancelled']);
        return $this->ok($gatePass->toApiArray(), 'Gate pass cancelled');
    }

    /** Pass-type list for the request form. */
    public function types()
    {
        return $this->ok(collect(config('hrms.gate_pass_types'))->map(fn ($l, $k) => ['code' => $k, 'name' => $l])->values());
    }
}
