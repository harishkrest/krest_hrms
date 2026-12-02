<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\MaterialPass;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaterialPassController extends Controller
{
    public function index(Request $request)
    {
        $cid = $this->companyId();
        return view('gate.materials.index', [
            'passes' => MaterialPass::with(['items', 'employee', 'branch'])
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->when($request->type, fn ($q, $t) => $q->where('pass_type', $t))
                ->latest()->paginate(25)->withQueryString(),
            'employees' => Employee::where('company_id', $cid)->active()->orderBy('first_name')->get(),
            'branches' => Branch::where('company_id', $cid)->get(),
            'pendingReturn' => MaterialPass::where('is_returnable', true)->where('status', 'dispatched')->count(),
        ]);
    }

    public function store(Request $request, ApprovalService $approvals)
    {
        $data = $request->validate([
            'pass_type' => 'required|in:'.implode(',', array_keys(config('hrms.material_pass_types'))),
            'branch_id' => 'nullable|tenant_exists:branches',
            'employee_id' => 'required|tenant_exists:employees',
            'vendor_name' => 'nullable|string|max:120',
            'vehicle_number' => 'nullable|string|max:20',
            'destination' => 'nullable|string|max:150',
            'expected_return_date' => 'nullable|required_if:is_returnable,1|date|after_or_equal:today',
            'remarks' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.description' => 'required|string|max:200',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit' => 'nullable|string|max:15',
            'items.*.serial_number' => 'nullable|string|max:60',
            'items.*.asset_tag' => 'nullable|string|max:60',
        ]);

        DB::transaction(function () use ($data, $request, $approvals) {
            $pass = MaterialPass::create(collect($data)->except('items')->all() + [
                'is_returnable' => $request->boolean('is_returnable'),
                'created_by' => $request->user()->id, 'status' => 'pending',
            ]);
            $pass->items()->createMany($data['items']);
            $approvals->start($pass, $this->companyId());
        });

        return back()->with('success', 'Material pass created and sent for approval.');
    }

    public function verifyOut(MaterialPass $materialPass)
    {
        abort_unless($materialPass->status === 'approved', 422, 'Only approved passes can be dispatched.');
        $materialPass->update(['status' => $materialPass->is_returnable ? 'dispatched' : 'completed']);
        return back()->with('success', 'Material movement verified at gate.');
    }

    public function markReturned(Request $request, MaterialPass $materialPass)
    {
        abort_unless($materialPass->status === 'dispatched', 422);
        $materialPass->update(['status' => 'returned', 'actual_return_date' => today(),
            'remarks' => trim($materialPass->remarks.' | Return condition: '.$request->input('condition', 'OK'))]);
        return back()->with('success', 'Material returned.');
    }
}
