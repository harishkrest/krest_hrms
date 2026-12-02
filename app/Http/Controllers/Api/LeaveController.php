<?php

namespace App\Http\Controllers\Api;

use App\Models\LeaveApplication;
use App\Services\LeaveService;
use Illuminate\Http\Request;

class LeaveController extends ApiController
{
    public function types(Request $request, LeaveService $svc)
    {
        return $this->ok($svc->summary($this->employee($request)));
    }

    public function index(Request $request)
    {
        $rows = LeaveApplication::with('leaveType')->where('employee_id', $this->employee($request)->id)
            ->latest()->limit(100)->get();
        return $this->ok($rows->map->toApiArray()->values());
    }

    public function store(Request $request, LeaveService $svc)
    {
        $data = $request->validate([
            'leave_type_id' => 'required|integer',
            'from_date' => 'required|date',
            'to_date' => 'required|date',
            'is_half_day' => 'nullable|boolean',
            'half_day_session' => 'nullable|in:first,second',
            'reason' => 'required|string|max:500',
            'document' => 'nullable|file|max:4096|mimes:jpg,jpeg,png,pdf',
        ]);
        if ($request->hasFile('document')) {
            $data['document_path'] = $request->file('document')->store('leave-docs', 'public');
        }
        $data['is_half_day'] = $request->boolean('is_half_day');
        $app = $svc->apply($this->employee($request), $data);
        return $this->ok($app->toApiArray(), $app->status === 'approved' ? 'Leave approved' : 'Leave applied. Sent for approval.', 201);
    }

    public function cancel(Request $request, LeaveApplication $leave, LeaveService $svc)
    {
        abort_unless($leave->employee_id == $this->employee($request)->id, 404);
        $svc->cancel($leave);
        return $this->ok($leave->fresh('leaveType')->toApiArray(), 'Leave cancelled');
    }
}
