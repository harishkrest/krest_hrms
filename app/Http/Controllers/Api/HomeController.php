<?php

namespace App\Http\Controllers\Api;

use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\Approval;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Services\LeaveService;
use Illuminate\Http\Request;

class HomeController extends ApiController
{
    /** Employee app dashboard (PRD §11.1). */
    public function index(Request $request, LeaveService $leave)
    {
        $user = $request->user();
        $e = $user->employee;
        $today = $e ? Attendance::where('employee_id', $e->id)->whereDate('date', today())->first() : null;
        $monthPresent = $e ? Attendance::where('employee_id', $e->id)->whereBetween('date', [today()->startOfMonth(), today()])
            ->whereIn('status', ['present', 'on_duty', 'wfh'])->count() : 0;

        return $this->ok([
            'employee' => $e?->load(['designation', 'department', 'grade', 'branch', 'manager', 'shift'])->toApiArray(),
            'today' => [
                'date' => today()->toDateString(),
                'check_in_at' => $today?->check_in_at?->toIso8601String(),
                'check_out_at' => $today?->check_out_at?->toIso8601String(),
                'check_in_time' => $today?->check_in_at?->format('h:i A'),
                'check_out_time' => $today?->check_out_at?->format('h:i A'),
                'status' => $today?->check_out_at ? 'checked_out' : ($today?->check_in_at ? 'checked_in' : 'not_checked_in'),
            ],
            'month_present_days' => $monthPresent,
            'leave_balances' => $e ? $leave->summary($e) : [],
            'pending_approvals' => Approval::pendingFor($user)->count(),
            'unread_notifications' => AppNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
            'announcements' => $e ? Announcement::where('company_id', $e->company_id)->live()->latest('publish_on')->limit(5)->get(['id', 'title', 'body', 'publish_on']) : [],
            'upcoming_holidays' => $e ? Holiday::where('company_id', $e->company_id)
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $e->branch_id))
                ->whereDate('date', '>=', today())->orderBy('date')->limit(5)->get()
                ->map(fn ($h) => ['date' => $h->date->toDateString(), 'name' => $h->name, 'is_optional' => $h->is_optional]) : [],
        ]);
    }

    public function notifications(Request $request)
    {
        $items = AppNotification::where('user_id', $request->user()->id)->latest()->limit(50)->get();
        AppNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);
        return $this->ok($items->map(fn ($n) => [
            'id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'type' => $n->type,
            'created_at' => $n->created_at->toIso8601String(), 'is_read' => $n->read_at !== null,
        ]));
    }
}
