<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Platform\PlatformController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:20,1');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,10');
});

Route::middleware('auth')->post('/logout', [LoginController::class, 'logout'])->name('logout');

/*
| SaaS owner panel – all companies, plans and invoices.
*/
Route::middleware(['auth', 'tenant', 'platform'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/', [PlatformController::class, 'dashboard'])->name('dashboard');
    Route::get('companies', [PlatformController::class, 'companies'])->name('companies');
    Route::put('companies/{company}', [PlatformController::class, 'updateCompany'])->name('companies.update');
    Route::get('plans', [PlatformController::class, 'plans'])->name('plans');
    Route::post('plans', [PlatformController::class, 'savePlan'])->name('plans.store');
    Route::put('plans/{plan}', [PlatformController::class, 'savePlan'])->name('plans.update');
    Route::get('invoices', [PlatformController::class, 'invoices'])->name('invoices');
    Route::post('invoices/{invoice}/paid', [PlatformController::class, 'markPaid'])->name('invoices.paid');
});

/*
| Company admin panel – every query below is limited to the user's company.
*/
Route::middleware(['auth', 'tenant'])->group(function () {
    // Subscription stays reachable when expired
    Route::get('settings/subscription', [Admin\SubscriptionController::class, 'show'])->name('subscription.show');
    Route::post('settings/subscription', [Admin\SubscriptionController::class, 'request'])->name('subscription.request');

    Route::middleware('subscribed')->group(function () {
        Route::get('/', Admin\HomeController::class)->name('home');
        Route::get('/dashboard', [Admin\DashboardController::class, 'index'])->middleware('permission:dashboard')->name('dashboard');

        /** Simple masters share MasterController: index / store / update / destroy. */
        $master = function (string $uri, string $controller, string $permission) {
            Route::middleware("permission:{$permission}")->controller($controller)->prefix($uri)->name("{$uri}.")->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::put('/{id}', 'update')->name('update');
                Route::delete('/{id}', 'destroy')->name('destroy');
            });
        };

        // Organisation
        $master('branches', Admin\BranchController::class, 'organisation');
        $master('departments', Admin\DepartmentController::class, 'organisation');
        $master('holidays', Admin\HolidayController::class, 'organisation');

        // Configuration
        $master('grades', Admin\GradeController::class, 'configuration');
        $master('designations', Admin\DesignationController::class, 'configuration');
        $master('shifts', Admin\ShiftController::class, 'configuration');
        $master('leave-types', Admin\LeaveTypeController::class, 'configuration');
        $master('salary-components', Admin\SalaryComponentController::class, 'configuration');
        $master('approval-workflows', Admin\ApprovalWorkflowController::class, 'configuration');
        $master('attendance-points', Admin\AttendancePointController::class, 'configuration');
        Route::post('attendance-points/{id}/rotate', [Admin\AttendancePointController::class, 'rotate'])->middleware('permission:configuration')->name('attendance-points.rotate');

        Route::middleware('permission:configuration')->group(function () {
            Route::get('attendance-policy', [Admin\AttendancePolicyController::class, 'edit'])->name('attendance-policy.edit');
            Route::put('attendance-policy', [Admin\AttendancePolicyController::class, 'update'])->name('attendance-policy.update');

            Route::resource('salary-structures', Admin\SalaryStructureController::class)->except(['show', 'destroy']);
            Route::match(['get', 'post'], 'salary-structures/{salaryStructure}/preview', [Admin\SalaryStructureController::class, 'preview'])->name('salary-structures.preview');
            Route::post('salary-structure-rules', [Admin\SalaryStructureController::class, 'storeRule'])->name('salary-structure-rules.store');
            Route::delete('salary-structure-rules/{rule}', [Admin\SalaryStructureController::class, 'destroyRule'])->name('salary-structure-rules.destroy');
            Route::get('statutory-rules', [Admin\StatutoryRuleController::class, 'index'])->name('statutory-rules.index');
            Route::post('statutory-rules', [Admin\StatutoryRuleController::class, 'store'])->name('statutory-rules.store');
            Route::put('statutory-rules/{statutoryRule}', [Admin\StatutoryRuleController::class, 'update'])->name('statutory-rules.update');
        });

        // Attendance machines
        Route::middleware(['permission:devices', 'module:devices'])->prefix('devices')->name('devices.')->group(function () {
            Route::get('/', [Admin\AttendanceDeviceController::class, 'index'])->name('index');
            Route::get('/create', [Admin\AttendanceDeviceController::class, 'create'])->name('create');
            Route::post('/', [Admin\AttendanceDeviceController::class, 'store'])->name('store');
            Route::get('/punches', [Admin\AttendanceDeviceController::class, 'punches'])->name('punches');
            Route::match(['get', 'post'], '/mapping', [Admin\AttendanceDeviceController::class, 'mapping'])->name('mapping');
            Route::get('/{device}/edit', [Admin\AttendanceDeviceController::class, 'edit'])->name('edit');
            Route::put('/{device}', [Admin\AttendanceDeviceController::class, 'update'])->name('update');
            Route::delete('/{device}', [Admin\AttendanceDeviceController::class, 'destroy'])->name('destroy');
            Route::post('/{device}/test', [Admin\AttendanceDeviceController::class, 'test'])->name('test');
            Route::post('/{device}/sync', [Admin\AttendanceDeviceController::class, 'sync'])->name('sync');
            Route::post('/{device}/import', [Admin\AttendanceDeviceController::class, 'import'])->name('import');
        });

        // Employees
        Route::middleware('permission:employees')->group(function () {
            Route::post('employees/salary-preview', [Admin\EmployeeController::class, 'salaryPreview'])->name('employees.salary-preview');
            Route::get('employees/suggest-structure', [Admin\EmployeeController::class, 'suggestStructure'])->name('employees.suggest-structure');
            Route::resource('employees', Admin\EmployeeController::class);
            Route::post('employees/{employee}/salary', [Admin\EmployeeController::class, 'storeSalary'])->name('employees.salary.store');
            Route::put('employees/{employee}/salary/{salary}', [Admin\EmployeeController::class, 'customiseSalary'])->name('employees.salary.customise');
            Route::post('employees/{employee}/documents', [Admin\EmployeeController::class, 'storeDocument'])->name('employees.documents.store');
            Route::get('employees/{employee}/documents/{document}', [Admin\EmployeeController::class, 'downloadDocument'])->name('employees.documents.download');
            Route::patch('employees/{employee}/documents/{document}', [Admin\EmployeeController::class, 'verifyDocument'])->name('employees.documents.verify');
        });

        // Attendance
        Route::middleware(['permission:attendance', 'module:attendance'])->prefix('attendance')->name('attendance.')->group(function () {
            Route::get('/', [Admin\AttendanceController::class, 'index'])->name('index');
            Route::get('/monthly', [Admin\AttendanceController::class, 'monthly'])->name('monthly');
            Route::post('/', [Admin\AttendanceController::class, 'store'])->name('store');
            Route::post('/overtime', [Admin\AttendanceController::class, 'approveOvertime'])->name('overtime');
            Route::get('/regularizations', [Admin\AttendanceController::class, 'regularizations'])->name('regularizations');
        });

        // Leave
        Route::middleware(['permission:leave', 'module:leave'])->prefix('leave')->name('leave.')->group(function () {
            Route::get('/', [Admin\LeaveApplicationController::class, 'index'])->name('index');
            Route::post('/', [Admin\LeaveApplicationController::class, 'store'])->name('store');
            Route::post('/{leaveApplication}/cancel', [Admin\LeaveApplicationController::class, 'cancel'])->name('cancel');
            Route::get('/calendar', [Admin\LeaveApplicationController::class, 'calendar'])->name('calendar');
            Route::get('/balances', [Admin\LeaveApplicationController::class, 'balances'])->name('balances');
            Route::post('/balances/adjust', [Admin\LeaveApplicationController::class, 'adjust'])->name('balances.adjust');
        });

        // Payroll (Phase 2)
        Route::middleware(['permission:payroll', 'module:payroll'])->group(function () {
            Route::prefix('payroll')->name('payroll.')->group(function () {
                Route::get('/', [Admin\PayrollController::class, 'index'])->name('index');
                Route::post('/', [Admin\PayrollController::class, 'store'])->name('store');
                Route::post('/inputs', [Admin\PayrollController::class, 'storeInput'])->name('inputs.store');
                Route::delete('/inputs/{input}', [Admin\PayrollController::class, 'destroyInput'])->name('inputs.destroy');
                Route::post('/payslips/{payslip}/release', [Admin\PayrollController::class, 'release'])->name('release');
                Route::get('/{payroll}', [Admin\PayrollController::class, 'show'])->name('show');
                Route::post('/{payroll}/recalculate', [Admin\PayrollController::class, 'recalculate'])->name('recalculate');
                Route::post('/{payroll}/payslips/{payslip}/adjust', [Admin\PayrollController::class, 'adjust'])->name('adjust');
                Route::post('/{payroll}/submit', [Admin\PayrollController::class, 'submit'])->name('submit');
                Route::post('/{payroll}/lock', [Admin\PayrollController::class, 'lock'])->name('lock');
                Route::post('/{payroll}/reopen', [Admin\PayrollController::class, 'reopen'])->name('reopen');
                Route::post('/{payroll}/pay', [Admin\PayrollController::class, 'pay'])->name('pay');
                Route::get('/{payroll}/bank-file', [Admin\PayrollController::class, 'bankFile'])->name('bank-file');
                Route::get('/{payroll}/register', [Admin\PayrollController::class, 'register'])->name('register');
                Route::get('/{payroll}/variance', [Admin\PayrollController::class, 'variance'])->name('variance');
                Route::get('/{payroll}/journal', [Admin\PayrollController::class, 'journal'])->name('journal');
            });

            Route::get('salary-revisions', [Admin\SalaryRevisionController::class, 'index'])->name('salary-revisions.index');
            Route::post('salary-revisions', [Admin\SalaryRevisionController::class, 'store'])->name('salary-revisions.store');
            Route::post('salary-revisions/bulk', [Admin\SalaryRevisionController::class, 'bulk'])->name('salary-revisions.bulk');
            Route::get('salary-revisions/{revision}/letter', [Admin\SalaryRevisionController::class, 'letter'])->name('salary-revisions.letter');

            Route::get('tax-declarations', [Admin\TaxDeclarationController::class, 'index'])->name('tax-declarations.index');
            Route::get('tax-declarations/{employee}', [Admin\TaxDeclarationController::class, 'edit'])->name('tax-declarations.edit');
            Route::put('tax-declarations/{employee}', [Admin\TaxDeclarationController::class, 'update'])->name('tax-declarations.update');
        });
        Route::get('payslips/{payslip}', [Admin\PayrollController::class, 'payslip'])->middleware(['permission:payroll.view', 'module:payroll'])->name('payslips.show');

        Route::middleware(['permission:statutory', 'module:payroll'])->prefix('statutory')->name('statutory.')->group(function () {
            Route::get('/', [Admin\StatutoryController::class, 'index'])->name('index');
            Route::get('/runs/{payroll}', [Admin\StatutoryController::class, 'summary'])->name('summary');
            Route::get('/runs/{payroll}/{report}', [Admin\StatutoryController::class, 'download'])->name('download');
            Route::get('/tds-24q', [Admin\StatutoryController::class, 'tds'])->name('tds');
            Route::get('/form16', [Admin\StatutoryController::class, 'form16'])->name('form16');
            Route::get('/gratuity', [Admin\StatutoryController::class, 'gratuity'])->name('gratuity');
            Route::post('/challans', [Admin\StatutoryController::class, 'saveChallan'])->name('challans.store');
            Route::put('/challans/{challan}', [Admin\StatutoryController::class, 'saveChallan'])->name('challans.update');
        });

        // Gate entry & visitors
        Route::middleware(['permission:gate', 'module:gate'])->group(function () {
            Route::get('visits', [Admin\VisitController::class, 'index'])->name('visits.index');
            Route::post('visits', [Admin\VisitController::class, 'store'])->name('visits.store');
            Route::get('visits/evacuation', [Admin\VisitController::class, 'evacuation'])->name('visits.evacuation');
            Route::get('visits/{visit}', [Admin\VisitController::class, 'show'])->name('visits.show');
            Route::post('visits/{visit}/check-in', [Admin\VisitController::class, 'checkIn'])->name('visits.check-in');
            Route::post('visits/{visit}/check-out', [Admin\VisitController::class, 'checkOut'])->name('visits.check-out');
            Route::get('gate-passes', [Admin\GatePassController::class, 'index'])->name('gate-passes.index');
            Route::post('gate-passes/{gatePass}/out', [Admin\GatePassController::class, 'markOut'])->name('gate-passes.out');
            Route::post('gate-passes/{gatePass}/return', [Admin\GatePassController::class, 'markReturn'])->name('gate-passes.return');
            Route::get('material-passes', [Admin\MaterialPassController::class, 'index'])->name('material-passes.index');
            Route::post('material-passes', [Admin\MaterialPassController::class, 'store'])->name('material-passes.store');
            Route::post('material-passes/{materialPass}/verify', [Admin\MaterialPassController::class, 'verifyOut'])->name('material-passes.verify');
            Route::post('material-passes/{materialPass}/returned', [Admin\MaterialPassController::class, 'markReturned'])->name('material-passes.returned');
        });

        // Approvals
        Route::middleware('permission:approvals')->group(function () {
            Route::get('approvals', [Admin\ApprovalController::class, 'index'])->name('approvals.index');
            Route::post('approvals/bulk', [Admin\ApprovalController::class, 'bulk'])->name('approvals.bulk');
            Route::post('approvals/{approval}', [Admin\ApprovalController::class, 'act'])->name('approvals.act');
        });

        // Reports
        Route::middleware('permission:reports')->group(function () {
            Route::get('reports', [Admin\ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/{report}', [Admin\ReportController::class, 'show'])->name('reports.show');
        });

        // Company administration – Company Admin only
        Route::middleware('permission:admin')->prefix('settings')->group(function () {
            Route::get('company', [Admin\CompanyController::class, 'edit'])->name('settings.company');
            Route::put('company', [Admin\CompanyController::class, 'update'])->name('settings.company.update');
            Route::get('users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::post('users', [Admin\UserController::class, 'store'])->name('users.store');
            Route::put('users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
            Route::post('users/{user}/revoke-tokens', [Admin\UserController::class, 'revokeTokens'])->name('users.revoke');
            Route::get('audit-logs', [Admin\UserController::class, 'audit'])->name('audit.index');
        });
    });
});
