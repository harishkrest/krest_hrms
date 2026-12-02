<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\SalaryStructure;
use App\Models\SalaryStructureRule;

/**
 * Picks the salary structure for an employee: the rule matching the most
 * criteria (grade, designation, department, branch, category) wins, then
 * priority; falls back to the grade's default structure.
 */
class SalaryStructureResolver
{
    public function resolve(Employee $e): ?SalaryStructure
    {
        $best = SalaryStructureRule::with('structure')->get()
            ->map(fn ($r) => ['rule' => $r, 'score' => $r->score($e)])
            ->filter(fn ($x) => $x['score'] !== null && $x['rule']->structure?->is_active)
            ->sortByDesc(fn ($x) => $x['score'] * 1000 + $x['rule']->priority)
            ->first();

        return $best['rule']->structure ?? $e->grade?->salaryStructure;
    }
}
