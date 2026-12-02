<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function edit()
    {
        return view('settings.company', ['company' => Company::current()]);
    }

    public function update(Request $request)
    {
        $company = Company::current();
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'legal_name' => 'nullable|string|max:150',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:20',
            'registered_address' => 'nullable|string|max:500',
            'corporate_address' => 'nullable|string|max:500',
            'cin' => 'nullable|string|max:30',
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'tan' => 'nullable|string|max:10',
            'gstin' => 'nullable|string|size:15',
            'pf_reg_no' => 'nullable|string|max:30',
            'esic_reg_no' => 'nullable|string|max:30',
            'pt_reg_no' => 'nullable|string|max:30',
            'lwf_reg_no' => 'nullable|string|max:30',
            'fy_start_month' => 'required|integer|between:1,12',
            'timezone' => 'required|timezone',
            'date_format' => 'required|string|max:20',
            'week_start_day' => 'required|integer|between:0,6',
            'logo' => 'nullable|image|max:1024',
        ]);
        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('company', 'public');
        }
        unset($data['logo']);
        $company->update($data);
        return back()->with('success', 'Company settings saved.');
    }
}
