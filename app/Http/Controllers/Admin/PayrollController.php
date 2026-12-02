<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollInput;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll wizard: 1 Select Month → 2 Review (LOP, OT, inputs, hold) →
 * 3 Submit → Approve → Lock → Payment. Plus reopen, variance, journal,
 * bank file and salary register.
 */
class PayrollController extends Controller
{
    public function index()
    {
        return view('payroll.index', [
            'runs' => PayrollRun::with('branch')->orderByDesc('year')->orderByDesc('month')->orderBy('run_type')->paginate(15),
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, PayrollService $service)
    {
        $data = $request->validate([
            'period' => 'required|date_format:Y-m',
            'branch_id' => 'nullable|tenant_exists:branches',
            'payment_mode' => 'required|in:bank_transfer,cheque,cash',
            'run_type' => 'required|in:regular,bonus,off_cycle',
        ]);
        [$y, $m] = array_map('intval', explode('-', $data['period']));
        try {
            $run = $service->prepare($this->companyId(), $y, $m, $data['branch_id'] ?? null, $data['payment_mode'], $data['run_type']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('payroll.show', $run)->with('success', "Payroll calculated for {$run->employee_count} employee(s).");
    }

    public function show(PayrollRun $payroll)
    {
        $slips = $payroll->payslips()->with(['employee.department', 'employee.grade', 'items'])->get()->sortBy(fn ($s) => $s->employee->employee_code);
        $exceptions = $slips->filter(fn ($s) => $s->lop_days > 0 || $s->net_pay <= 0 || ! $s->employee->bank_account_number || $s->is_on_hold);
        return view('payroll.review', [
            'run' => $payroll, 'slips' => $slips, 'exceptions' => $exceptions,
            'approvals' => $payroll->approvals()->with('actor')->get(),
            'inputs' => PayrollInput::with('employee')->where('year', $payroll->year)->where('month', $payroll->month)->latest()->get(),
            'employees' => Employee::active()->orderBy('first_name')->get(),
        ]);
    }

    public function adjust(Request $request, PayrollRun $payroll, Payslip $payslip, PayrollService $service)
    {
        abort_unless((int) $payslip->payroll_run_id === $payroll->id, 404);
        if (! $payroll->isEditable()) return back()->with('error', 'Payroll is not editable in status '.$payroll->status.'.');
        $data = $request->validate(['other_earnings' => 'nullable|numeric|min:0', 'other_deductions' => 'nullable|numeric|min:0']);
        $service->calculateEmployee($payroll, $payslip->employee, (float) ($data['other_earnings'] ?? 0), (float) ($data['other_deductions'] ?? 0), $request->boolean('is_on_hold'));
        $service->refreshTotals($payroll);
        $payroll->update(['status' => 'reviewed']);
        return back()->with('success', "Recalculated {$payslip->employee->full_name}.");
    }

    public function recalculate(PayrollRun $payroll, PayrollService $service)
    {
        if (! $payroll->isEditable()) return back()->with('error', 'Payroll is not editable.');
        $payroll->run_type === 'bonus' ? app(\App\Services\BonusService::class)->calculateRun($payroll) : $service->calculateRun($payroll);
        return back()->with('success', 'Payroll recalculated with latest attendance, leave and inputs.');
    }

    public function submit(PayrollRun $payroll, PayrollService $service)
    {
        try {
            $service->submit($payroll);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $payroll->refresh();
        return back()->with('success', $payroll->status === 'approved' ? 'Payroll approved (no approval levels configured). Lock it to publish payslips.' : 'Payroll submitted for approval.');
    }

    public function lock(Request $request, PayrollRun $payroll, PayrollService $service)
    {
        $request->validate(['confirm' => 'accepted']);
        try {
            $service->lock($payroll, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Payroll locked. Payslips are visible in the mobile app; statutory reports are ready.');
    }

    public function reopen(Request $request, PayrollRun $payroll, PayrollService $service)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:500']);
        try {
            $service->reopen($payroll, $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Payroll reopened as draft. Recalculate, review and submit again.');
    }

    public function pay(Request $request, PayrollRun $payroll, PayrollService $service)
    {
        $data = $request->validate(['payment_date' => 'required|date', 'payment_ref' => 'nullable|string|max:80']);
        try {
            $service->markPaid($payroll, $data['payment_date'], $data['payment_ref'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Payment recorded.');
    }

    public function release(Request $request, Payslip $payslip, PayrollService $service)
    {
        $data = $request->validate(['payment_date' => 'required|date', 'payment_ref' => 'nullable|string|max:80']);
        abort_unless($payslip->run->status === 'locked', 422, 'Lock the payroll first.');
        $service->releaseHold($payslip, $data['payment_date'], $data['payment_ref'] ?? null);
        return back()->with('success', 'Held salary released and marked paid.');
    }

    // ---- variable inputs (arrears, incentives, reimbursements, recoveries)
    public function storeInput(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|tenant_exists:employees',
            'period' => 'required|date_format:Y-m',
            'code' => 'required|alpha_dash|max:20',
            'name' => 'required|string|max:80',
            'type' => 'required|in:earning,deduction',
            'amount' => 'required|numeric|min:0.01',
            'remarks' => 'nullable|string|max:200',
        ]);
        [$y, $m] = array_map('intval', explode('-', $data['period']));
        PayrollInput::create(collect($data)->except('period')->all() + ['year' => $y, 'month' => $m, 'code' => strtoupper($data['code']),
            'is_taxable' => $request->boolean('is_taxable', $data['type'] === 'earning'), 'created_by' => $request->user()->id]);
        return back()->with('success', 'Payroll input added. Recalculate the payroll to include it.');
    }

    public function destroyInput(PayrollInput $input)
    {
        abort_if($input->payroll_run_id, 422, 'Input already paid in a locked payroll.');
        $input->delete();
        return back()->with('success', 'Input removed.');
    }

    // ---- reports
    public function bankFile(PayrollRun $payroll, PayrollService $service): StreamedResponse
    {
        abort_unless($payroll->status === 'locked', 403, 'Lock the payroll before downloading the bank file.');
        return $this->csv("bank-transfer-{$payroll->year}-{$payroll->month}.csv", $service->bankFileRows($payroll));
    }

    public function register(PayrollRun $payroll): StreamedResponse
    {
        $slips = $payroll->payslips()->with(['employee', 'items'])->get();
        $codes = $slips->flatMap(fn ($s) => $s->items->map(fn ($i) => $i->type.'|'.$i->code.'|'.$i->name))->unique()
            ->sortBy(fn ($c) => ['earning' => 1, 'deduction' => 2, 'employer' => 3][explode('|', $c)[0]] ?? 9)->values();
        $rows = [array_merge(['Code', 'Name', 'Paid Days', 'LOP', 'OT Hrs'], $codes->map(fn ($c) => explode('|', $c)[2])->all(), ['Gross', 'Deductions', 'Net Pay', 'Employer Cost'])];
        foreach ($slips as $s) {
            $by = $s->items->keyBy(fn ($i) => $i->type.'|'.$i->code.'|'.$i->name);
            $rows[] = array_merge([$s->employee->employee_code, $s->employee->full_name, $s->paid_days, $s->lop_days, $s->ot_hours],
                $codes->map(fn ($c) => $by[$c]->amount ?? 0)->all(), [$s->gross_earnings, $s->total_deductions, $s->net_pay, $s->gross_earnings + $s->employer_contribution]);
        }
        return $this->csv("salary-register-{$payroll->year}-{$payroll->month}.csv", $rows);
    }

    /** Payroll variance vs previous month, per employee (PRD §10.7). */
    public function variance(PayrollRun $payroll)
    {
        $prevStart = $payroll->periodStart()->subMonth();
        $prev = PayrollRun::where('year', $prevStart->year)->where('month', $prevStart->month)->where('run_type', 'regular')
            ->where('branch_id', $payroll->branch_id)->first();
        $prevSlips = $prev ? $prev->payslips()->get()->keyBy('employee_id') : collect();
        $rows = $payroll->payslips()->with('employee')->get()->map(function ($s) use ($prevSlips) {
            $p = $prevSlips->get($s->employee_id);
            $diff = $s->net_pay - ($p?->net_pay ?? 0);
            return ['slip' => $s, 'prev' => $p, 'diff' => $diff, 'pct' => $p && $p->net_pay > 0 ? round($diff / $p->net_pay * 100, 1) : null];
        })->sortByDesc(fn ($r) => abs($r['diff']));
        $left = $prevSlips->except($payroll->payslips()->pluck('employee_id')->all());
        return view('payroll.variance', ['run' => $payroll, 'prev' => $prev, 'rows' => $rows, 'left' => $left->load('employee')]);
    }

    /** Payroll journal for accounting (debit salary expense, credit payables). */
    public function journal(PayrollRun $payroll): StreamedResponse
    {
        $items = \App\Models\PayslipItem::whereIn('payslip_id', $payroll->payslips()->pluck('id'))->get();
        $rows = [['Account', 'Debit', 'Credit', 'Narration']];
        foreach ($items->where('type', 'earning')->groupBy('name') as $name => $g) $rows[] = ["Salary Expense - {$name}", round($g->sum('amount'), 2), '', $payroll->periodLabel()];
        foreach ($items->where('type', 'employer')->groupBy('name') as $name => $g) $rows[] = ["Employer Contribution - {$name}", round($g->sum('amount'), 2), '', $payroll->periodLabel()];
        foreach ($items->whereIn('type', ['deduction', 'employer'])->groupBy(fn ($i) => in_array($i->code, ['EPF', 'EPF_ER', 'EPS_ER', 'EDLI_ER', 'PFADM_ER']) ? 'PF Payable'
            : (in_array($i->code, ['ESIC', 'ESI_ER']) ? 'ESIC Payable' : (in_array($i->code, ['LWF', 'LWF_ER']) ? 'LWF Payable'
            : ($i->code === 'TDS' ? 'TDS Payable' : ($i->code === 'PT' ? 'Professional Tax Payable' : 'Other Deductions Payable'))))) as $acct => $g) {
            $rows[] = [$acct, '', round($g->sum('amount'), 2), $payroll->periodLabel()];
        }
        $rows[] = ['Salary Payable (Net)', '', round($payroll->total_net, 2), $payroll->periodLabel()];
        return $this->csv("payroll-journal-{$payroll->year}-{$payroll->month}.csv", $rows);
    }

    public function payslip(Payslip $payslip)
    {
        $payslip->load(['run', 'items', 'employee']);
        return view('payroll.payslip', ['slip' => $payslip, 'company' => Company::current()]);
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
