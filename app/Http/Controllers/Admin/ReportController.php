<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\GatePass;
use App\Models\Grade;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Standard reports (PRD §19) with on-screen view + CSV export. */
class ReportController extends Controller
{
    public const REPORTS = [
        'Attendance' => [
            'late-coming' => 'Late-coming report',
            'geofence-exceptions' => 'GPS / geofence exception report',
            'missing-punch' => 'Missing punch (no check-out) report',
        ],
        'Employee' => [
            'employee-master' => 'Employee master',
            'grade-distribution' => 'Grade-wise headcount & salary band',
            'probation-due' => 'Probation ending in next 30 days',
        ],
        'Gate Entry' => [
            'visitor-register' => 'Visitor register',
            'employee-exit-register' => 'Employee gate pass register',
        ],
    ];

    public function index()
    {
        return view('reports.index', ['reports' => self::REPORTS]);
    }

    public function show(Request $request, string $report)
    {
        $from = Carbon::parse($request->input('from', today()->startOfMonth()->toDateString()));
        $to = Carbon::parse($request->input('to', today()->toDateString()));
        [$headers, $rows] = $this->build($report, $from, $to);

        $title = collect(self::REPORTS)->flatMap(fn ($r) => $r)->get($report) ?? abort(404);

        if ($request->input('export') === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $headers);
                foreach ($rows as $r) fputcsv($out, $r);
                fclose($out);
            }, "{$report}-{$from->toDateString()}-{$to->toDateString()}.csv");
        }

        return view('reports.show', compact('report', 'title', 'headers', 'rows', 'from', 'to'));
    }

    private function build(string $report, Carbon $from, Carbon $to): array
    {
        $cid = $this->companyId();
        $range = [$from->toDateString(), $to->toDateString()];
        $att = fn () => Attendance::with('employee.department')->whereBetween('date', $range)
            ->whereHas('employee', fn ($q) => $q->where('company_id', $cid))->orderBy('date');

        return match ($report) {
            'late-coming' => [
                ['Date', 'Code', 'Employee', 'Department', 'Check-in', 'Late (min)'],
                $att()->where('late_minutes', '>', 0)->get()->map(fn ($a) => [
                    $a->date->format('d-m-Y'), $a->employee->employee_code, $a->employee->full_name,
                    $a->employee->department?->name, $a->check_in_at?->format('H:i'), $a->late_minutes])->all(),
            ],
            'geofence-exceptions' => [
                ['Date', 'Code', 'Employee', 'Check-in', 'Distance (m)', 'GPS Accuracy (m)', 'Lat, Lng'],
                $att()->where(fn ($q) => $q->where('outside_geofence', true)->orWhere('poor_gps_accuracy', true))->get()->map(fn ($a) => [
                    $a->date->format('d-m-Y'), $a->employee->employee_code, $a->employee->full_name, $a->check_in_at?->format('H:i'),
                    $a->check_in_distance_m, $a->check_in_accuracy, "{$a->check_in_lat}, {$a->check_in_lng}"])->all(),
            ],
            'missing-punch' => [
                ['Date', 'Code', 'Employee', 'Department', 'Check-in', 'Auto check-out'],
                $att()->where(fn ($q) => $q->whereNull('check_out_at')->orWhere('auto_checked_out', true))->get()->map(fn ($a) => [
                    $a->date->format('d-m-Y'), $a->employee->employee_code, $a->employee->full_name,
                    $a->employee->department?->name, $a->check_in_at?->format('H:i'), $a->auto_checked_out ? 'Yes' : 'No'])->all(),
            ],
            'employee-master' => [
                ['Code', 'Name', 'Department', 'Designation', 'Grade', 'Branch', 'DOJ', 'Mobile', 'Status'],
                Employee::with(['department', 'designation', 'grade', 'branch'])->where('company_id', $cid)->orderBy('employee_code')->get()->map(fn ($e) => [
                    $e->employee_code, $e->full_name, $e->department?->name, $e->designation?->name, $e->grade?->code,
                    $e->branch?->name, $e->date_of_joining?->format('d-m-Y'), $e->mobile, $e->status])->all(),
            ],
            'grade-distribution' => [
                ['Grade', 'Name', 'Headcount', 'Min CTC', 'Max CTC'],
                Grade::withCount(['employees' => fn ($q) => $q->active()])->where('company_id', $cid)->orderBy('level')->get()->map(fn ($g) => [
                    $g->code, $g->name, $g->employees_count, $g->min_salary, $g->max_salary])->all(),
            ],
            'probation-due' => [
                ['Code', 'Name', 'Department', 'DOJ', 'Probation Ends', 'Manager'],
                Employee::with(['department', 'manager'])->where('company_id', $cid)->where('status', 'probation')
                    ->whereBetween('probation_end_date', [today(), today()->addDays(30)])->get()->map(fn ($e) => [
                        $e->employee_code, $e->full_name, $e->department?->name, $e->date_of_joining?->format('d-m-Y'),
                        $e->probation_end_date?->format('d-m-Y'), $e->manager?->full_name])->all(),
            ],
            'visitor-register' => [
                ['Date', 'Visitor', 'Mobile', 'Company', 'Purpose', 'Host', 'In', 'Out', 'Duration', 'Status'],
                Visit::with(['visitor', 'host'])->whereBetween('created_at', [$from->startOfDay(), $to->copy()->endOfDay()])->orderBy('created_at')->get()->map(fn ($v) => [
                    $v->created_at->format('d-m-Y'), $v->visitor->name, $v->visitor->mobile, $v->visitor->company_name, $v->purpose,
                    $v->host?->full_name, $v->checked_in_at?->format('H:i'), $v->checked_out_at?->format('H:i'), $v->durationLabel(), $v->status])->all(),
            ],
            'employee-exit-register' => [
                ['Pass No', 'Date', 'Employee', 'Type', 'Out', 'Expected Return', 'Returned', 'Status'],
                GatePass::with('employee')->whereBetween('date', $range)->orderBy('date')->get()->map(fn ($p) => [
                    $p->pass_number, $p->date->format('d-m-Y'), $p->employee->full_name, $p->typeLabel(),
                    $p->actual_out_at?->format('H:i'), $p->expected_return_at?->format('H:i'), $p->actual_return_at?->format('H:i'), $p->status])->all(),
            ],
            default => abort(404),
        };
    }
}
