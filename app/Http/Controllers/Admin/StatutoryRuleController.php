<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StatutoryRule;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Effective-dated PF / ESI / PT / LWF configuration (PRD §10.8).
 * Config is JSON so new slabs or rates need no code change.
 */
class StatutoryRuleController extends Controller
{
    public function index()
    {
        return view('payroll.statutory', [
            'rules' => StatutoryRule::where('company_id', $this->companyId())->orderBy('code')->orderByDesc('effective_from')->get(),
        ]);
    }

    public function store(Request $request)
    {
        StatutoryRule::create($this->validated($request) + ['company_id' => $this->companyId()]);
        return back()->with('success', 'Statutory rule saved.');
    }

    public function update(Request $request, StatutoryRule $statutoryRule)
    {
        abort_unless($statutoryRule->company_id == $this->companyId(), 404);
        $statutoryRule->update($this->validated($request));
        return back()->with('success', 'Statutory rule updated.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'code' => 'required|in:PF,ESI,PT,LWF,TDS,BONUS',
            'state' => 'nullable|required_if:code,PT|required_if:code,LWF|string|max:60',
            'config' => 'required|string',
            'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after:effective_from',
        ]);
        $config = json_decode($data['config'], true);
        if (! is_array($config)) {
            throw ValidationException::withMessages(['config' => 'Config must be valid JSON.']);
        }
        $required = ['PF' => ['employee_rate', 'wage_ceiling'], 'ESI' => ['employee_rate', 'employer_rate', 'gross_limit'], 'PT' => ['slabs'],
            'LWF' => ['deduct_months', 'employee', 'employer'], 'TDS' => ['regimes'], 'BONUS' => ['rate']][$data['code']];
        foreach ($required as $k) {
            if (! array_key_exists($k, $config)) {
                throw ValidationException::withMessages(['config' => "Config for {$data['code']} needs '{$k}'."]);
            }
        }
        $data['config'] = $config;
        $data['is_active'] = $request->boolean('is_active', true);
        return $data;
    }
}
