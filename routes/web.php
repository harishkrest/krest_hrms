<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:20,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', [Admin\DashboardController::class, 'index'])->middleware('permission:dashboard')->name('dashboard');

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

    Route::middleware('permission:configuration')->group(function () {
        Route::resource('salary-structures', Admin\SalaryStructureController::class)->except(['show', 'destroy']);
        Route::get('salary-structures/{salaryStructure}/preview', [Admin\SalaryStructureController::class, 'preview'])->name('salary-structures.preview');
        Route::get('statutory-rules', [Admin\StatutoryRuleController::class, 'index'])->name('statutory-rules.index');
        Route::post('statutory-rules', [Admin\StatutoryRuleController::class, 'store'])->name('statutory-rules.store');
        Route::put('statutory-rules/{statutoryRule}', [Admin\StatutoryRuleController::class, 'update'])->name('statutory-rules.update');
    });

    // Employees
    Route::middleware('permission:employees')->group(function () {
        Route::resource('employees', Admin\EmployeeController::class);
        Route::post('employees/{employee}/salary', [Admin\EmployeeController::class, 'storeSalary'])->name('employees.salary.store');
        Route::post('employees/{employee}/documents', [Admin\EmployeeController::class, 'storeDocument'])->name('employees.documents.store');
        Route::get('employees/{employee}/documents/{document}', [Admin\EmployeeController::class, 'downloadDocument'])->name('employees.documents.download');
        Route::patch('employees/{employee}/documents/{document}', [Admin\EmployeeController::class, 'verifyDocument'])->name('employees.documents.verify');
    });

    // Attendance
    Route::middleware('permission:attendance')->prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [Admin\AttendanceController::class, 'index'])->name('index');
        Route::get('/monthly', [Admin\AttendanceController::class, 'monthly'])->name('monthly');
        Route::post('/', [Admin\AttendanceController::class, 'store'])->name('store');
        Route::get('/regularizations', [Admin\AttendanceController::class, 'regularizations'])->name('regularizations');
    });

    // Leave
    Route::middleware('permission:leave')->prefix('leave')->name('leave.')->group(function () {
        Route::get('/', [Admin\LeaveApplicationController::class, 'index'])->name('index');
        Route::post('/', [Admin\LeaveApplicationController::class, 'store'])->name('store');
        Route::post('/{leaveApplication}/cancel', [Admin\LeaveApplicationController::class, 'cancel'])->name('cancel');
        Route::get('/calendar', [Admin\LeaveApplicationController::class, 'calendar'])->name('calendar');
        Route::get('/balances', [Admin\LeaveApplicationController::class, 'balances'])->name('balances');
        Route::post('/balances/adjust', [Admin\LeaveApplicationController::class, 'adjust'])->name('balances.adjust');
    });

    // Payroll
    Route::middleware('permission:payroll')->prefix('payroll')->name('payroll.')->group(function () {
        Route::get('/', [Admin\PayrollController::class, 'index'])->name('index');
        Route::post('/', [Admin\PayrollController::class, 'store'])->name('store');
        Route::get('/{payroll}', [Admin\PayrollController::class, 'show'])->name('show');
        Route::post('/{payroll}/recalculate', [Admin\PayrollController::class, 'recalculate'])->name('recalculate');
        Route::post('/{payroll}/payslips/{payslip}/adjust', [Admin\PayrollController::class, 'adjust'])->name('adjust');
        Route::post('/{payroll}/process', [Admin\PayrollController::class, 'process'])->name('process');
        Route::get('/{payroll}/bank-file', [Admin\PayrollController::class, 'bankFile'])->name('bank-file');
        Route::get('/{payroll}/register', [Admin\PayrollController::class, 'register'])->name('register');
    });
    Route::get('payslips/{payslip}', [Admin\PayrollController::class, 'payslip'])->middleware('permission:payroll.view')->name('payslips.show');

    // Gate entry & visitors
    Route::middleware('permission:gate')->group(function () {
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

    // Settings - Super Admin only (no role has the "admin" module)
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
