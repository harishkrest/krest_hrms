<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Services\ApprovalService;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        return view('approvals.index', [
            'pending' => Approval::with('approvable')->pendingFor($user)
                ->when($request->module, fn ($q, $m) => $q->where('module', $m))
                ->latest()->paginate(25)->withQueryString(),
            'history' => Approval::with('approvable')->where('acted_by', $user->id)->latest('acted_at')->limit(15)->get(),
        ]);
    }

    public function act(Request $request, Approval $approval, ApprovalService $service)
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'remarks' => 'nullable|required_if:decision,rejected|string|max:500',
        ]);
        $service->act($approval, $request->user(), $data['decision'], $data['remarks'] ?? null);
        return back()->with('success', 'Request '.$data['decision'].'.');
    }

    public function bulk(Request $request, ApprovalService $service)
    {
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer', 'decision' => 'required|in:approved,rejected']);
        $done = 0;
        foreach (Approval::whereIn('id', $data['ids'])->get() as $a) {
            if ($service->canAct($a, $request->user())) {
                $service->act($a, $request->user(), $data['decision'], $data['decision'] === 'rejected' ? 'Bulk rejected' : null);
                $done++;
            }
        }
        return back()->with('success', "{$done} request(s) {$data['decision']}.");
    }
}
