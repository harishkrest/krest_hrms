<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\StatutoryChallan;
use App\Services\StatutoryReportService;
use App\Services\TdsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Statutory compliance hub: returns, challans / filing status, Form 16, gratuity. */
class StatutoryController extends Controller
{
    public function index(Request $request, StatutoryReportService $svc)
    {
        return view('payroll.statutory-hub', [
            'runs' => PayrollRun::where('status', 'locked')->orderByDesc('year')->orderByDesc('month')->limit(24)->get(),
            'challans' => StatutoryChallan::orderByDesc('year')->orderByDesc('month')->orderBy('code')->limit(60)->get(),
            'due' => $svc->dueDates(),
            'fy' => $request->input('fy', TdsService::financialYear(now()->year, now()->month)),
            'employees' => Employee::orderBy('employee_code')->get(['id', 'employee_code', 'first_name', 'last_name']),
        ]);
    }

    public function download(Request $request, PayrollRun $payroll, string $report, StatutoryReportService $svc)
    {
        abort_unless($payroll->status === 'locked', 403, 'Lock the payroll first.');
        $tag = "{$payroll->year}-".str_pad((string) $payroll->month, 2, '0', STR_PAD_LEFT);
        return match ($report) {
            'pf-ecr' => response(implode("\n", $svc->pfEcr($payroll)['lines']), 200, [
                'Content-Type' => 'text/plain', 'Content-Disposition' => "attachment; filename=\"ECR-{$tag}.txt\""]),
            'esi' => $this->csv("ESIC-{$tag}.csv", $svc->esi($payroll)),
            'pt' => $this->csv("PT-{$tag}.csv", $svc->stateRegister($payroll, 'PT')['rows']),
            'lwf' => $this->csv("LWF-{$tag}.csv", $svc->stateRegister($payroll, 'LWF')['rows']),
            default => abort(404),
        };
    }

    public function summary(PayrollRun $payroll, StatutoryReportService $svc)
    {
        return view('payroll.statutory-summary', [
            'run' => $payroll,
            'pf' => $svc->pfEcr($payroll),
            'esi' => $svc->esi($payroll),
            'pt' => $svc->stateRegister($payroll, 'PT'),
            'lwf' => $svc->stateRegister($payroll, 'LWF'),
            'tds' => $payroll->payslips()->sum('tds'),
        ]);
    }

    public function tds(Request $request, StatutoryReportService $svc)
    {
        $data = $request->validate(['fy' => 'required|regex:/^\d{4}-\d{2}$/', 'quarter' => 'required|integer|between:1,4']);
        $r = $svc->tdsQuarter($data['fy'], (int) $data['quarter']);
        return $this->csv("24Q-FY{$data['fy']}-Q{$data['quarter']}.csv", $r['rows']);
    }

    public function form16(Request $request, StatutoryReportService $svc)
    {
        $data = $request->validate(['employee_id' => 'required|tenant_exists:employees', 'fy' => 'required|regex:/^\d{4}-\d{2}$/']);
        return view('payroll.form16', $svc->form16(Employee::findOrFail($data['employee_id']), $data['fy']) + ['company' => Company::current()]);
    }

    public function gratuity(Request $request, StatutoryReportService $svc)
    {
        $asOf = Carbon::parse($request->input('as_of', today()->toDateString()));
        $r = $svc->gratuity($asOf);
        if ($request->input('export') === 'csv') return $this->csv('gratuity-'.$asOf->toDateString().'.csv', $r['rows']);
        return view('reports.show', ['report' => 'gratuity', 'title' => 'Gratuity liability as on '.$asOf->format('d M Y').' (₹'.number_format($r['total']).')',
            'headers' => $r['rows'][0], 'rows' => array_slice($r['rows'], 1), 'from' => $asOf, 'to' => $asOf]);
    }

    public function saveChallan(Request $request, ?StatutoryChallan $challan = null)
    {
        $data = $request->validate([
            'code' => 'required|in:PF,ESI,PT,LWF,TDS', 'state' => 'nullable|string|max:60',
            'period' => 'required|date_format:Y-m', 'quarter' => 'nullable|integer|between:1,4',
            'amount' => 'required|numeric|min:0', 'due_date' => 'nullable|date', 'challan_number' => 'nullable|string|max:60',
            'paid_on' => 'nullable|date', 'payment_status' => 'required|in:pending,paid', 'filing_status' => 'required|in:pending,filed',
            'acknowledgement' => 'nullable|string|max:80', 'remarks' => 'nullable|string|max:300',
        ]);
        [$y, $m] = array_map('intval', explode('-', $data['period']));
        $payload = collect($data)->except('period')->all() + ['year' => $y, 'month' => $m];
        $challan?->exists ? $challan->update($payload) : StatutoryChallan::create($payload);
        return back()->with('success', 'Challan / filing status saved.');
    }

    private function csv(string $name, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) fputcsv($out, $r);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
