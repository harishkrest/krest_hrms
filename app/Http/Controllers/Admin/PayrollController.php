<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll Processing wizard (mock-up screen): 1 Select Month -> 2 Review -> 3 Process.
 */
class PayrollController extends Controller
{
    public function index()
    {
        return view('payroll.index', [
            'runs' => PayrollRun::with('branch')->where('company_id', $this->companyId())
                ->orderByDesc('year')->orderByDesc('month')->paginate(15),
            'branches' => Branch::where('company_id', $this->companyId())->orderBy('name')->get(),
        ]);
    }

    /** Step 1 -> calculate and open review. */
    public function store(Request $request, PayrollService $service)
    {
        $data = $request->validate([
            'period' => 'required|date_format:Y-m',
            'branch_id' => 'nullable|exists:branches,id',
            'payment_mode' => 'required|in:bank_transfer,cheque,cash',
        ]);
        [$y, $m] = array_map('intval', explode('-', $data['period']));

        try {
            $run = $service->prepare($this->companyId(), $y, $m, $data['branch_id'] ?? null, $data['payment_mode']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('payroll.show', $run)->with('success', "Payroll calculated for {$run->employee_count} employee(s).");
    }

    /** Step 2: review. */
    public function show(PayrollRun $payroll)
    {
        $this->authorizeRun($payroll);
        $slips = $payroll->payslips()->with(['employee.department', 'employee.grade', 'items'])->get()
            ->sortBy(fn ($s) => $s->employee->employee_code);

        $exceptions = $slips->filter(fn ($s) => $s->lop_days > 0 || $s->net_pay <= 0 || ! $s->employee->bank_account_number || $s->is_on_hold);

        return view('payroll.review', ['run' => $payroll, 'slips' => $slips, 'exceptions' => $exceptions]);
    }

    /** Variable earnings / deductions / hold for one employee, then recalculate. */
    public function adjust(Request $request, PayrollRun $payroll, Payslip $payslip, PayrollService $service)
    {
        $this->authorizeRun($payroll);
        abort_unless($payslip->payroll_run_id == $payroll->id, 404);
        if (! $payroll->isEditable()) {
            return back()->with('error', 'Payroll is locked.');
        }
        $data = $request->validate([
            'other_earnings' => 'nullable|numeric|min:0',
            'other_deductions' => 'nullable|numeric|min:0',
        ]);
        $service->calculateEmployee($payroll, $payslip->employee, (float) ($data['other_earnings'] ?? 0),
            (float) ($data['other_deductions'] ?? 0), $request->boolean('is_on_hold'));
        $service->refreshTotals($payroll);
        $payroll->update(['status' => 'reviewed']);

        return back()->with('success', "Recalculated {$payslip->employee->full_name}.");
    }

    public function recalculate(PayrollRun $payroll, PayrollService $service)
    {
        $this->authorizeRun($payroll);
        if (! $payroll->isEditable()) {
            return back()->with('error', 'Payroll is locked.');
        }
        $service->calculateRun($payroll);
        return back()->with('success', 'Payroll recalculated with latest attendance and leave.');
    }

    /** Step 3: lock. */
    public function process(Request $request, PayrollRun $payroll, PayrollService $service)
    {
        $this->authorizeRun($payroll);
        $request->validate(['confirm' => 'accepted']);
        try {
            $service->process($payroll, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('payroll.show', $payroll)->with('success', 'Payroll processed and locked. Payslips are now visible in the mobile app.');
    }

    public function bankFile(PayrollRun $payroll, PayrollService $service): StreamedResponse
    {
        $this->authorizeRun($payroll);
        abort_unless($payroll->status === 'locked', 403, 'Process the payroll before downloading the bank file.');
        return $this->csv("bank-transfer-{$payroll->year}-{$payroll->month}.csv", $service->bankFileRows($payroll));
    }

    public function register(PayrollRun $payroll): StreamedResponse
    {
        $this->authorizeRun($payroll);
        $slips = $payroll->payslips()->with(['employee', 'items'])->get();
        $codes = $slips->flatMap(fn ($s) => $s->items->map(fn ($i) => $i->type.'|'.$i->code.'|'.$i->name))->unique()->sort()->values();

        $rows = [array_merge(['Code', 'Name', 'Paid Days', 'LOP'], $codes->map(fn ($c) => explode('|', $c)[2])->all(), ['Gross', 'Deductions', 'Net Pay'])];
        foreach ($slips as $s) {
            $byCode = $s->items->keyBy(fn ($i) => $i->type.'|'.$i->code.'|'.$i->name);
            $rows[] = array_merge(
                [$s->employee->employee_code, $s->employee->full_name, $s->paid_days, $s->lop_days],
                $codes->map(fn ($c) => $byCode[$c]->amount ?? 0)->all(),
                [$s->gross_earnings, $s->total_deductions, $s->net_pay]
            );
        }
        return $this->csv("salary-register-{$payroll->year}-{$payroll->month}.csv", $rows);
    }

    public function payslip(Payslip $payslip)
    {
        $payslip->load(['run', 'items', 'employee']);
        $this->authorizeRun($payslip->run);
        return view('payroll.payslip', ['slip' => $payslip, 'company' => Company::find($payslip->run->company_id)]);
    }

    private function authorizeRun(PayrollRun $run): void
    {
        abort_unless($run->company_id == $this->companyId(), 404);
    }

    private function csv(string $name, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel-friendly UTF-8
            foreach ($rows as $r) fputcsv($out, $r);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
