<?php

use App\Http\Controllers\Api;
use Illuminate\Support\Facades\Route;

/*
| Mobile API - consumed by the Android (Kotlin) and iOS (SwiftUI) apps.
| Base URL: {APP_URL}/api/v1     Auth: Authorization: Bearer {token}
*/

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [Api\AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'tenant', 'subscribed', 'module:mobile_app', 'throttle:120,1'])->group(function () {
        Route::get('auth/me', [Api\AuthController::class, 'me']);
        Route::post('auth/logout', [Api\AuthController::class, 'logout']);
        Route::post('auth/push-token', [Api\AuthController::class, 'updatePushToken']);
        Route::post('auth/change-password', [Api\AuthController::class, 'changePassword']);

        // Employee
        Route::get('home', [Api\HomeController::class, 'index']);
        Route::get('notifications', [Api\HomeController::class, 'notifications']);

        Route::middleware('module:attendance')->group(function () {
            Route::get('attendance/geofence', [Api\AttendanceController::class, 'geofence']);
            Route::post('attendance/check-in', [Api\AttendanceController::class, 'checkIn']);
            Route::post('attendance/check-out', [Api\AttendanceController::class, 'checkOut']);
            Route::get('attendance', [Api\AttendanceController::class, 'history']);
            Route::post('attendance/regularize', [Api\AttendanceController::class, 'regularize']);
        });

        Route::middleware('module:leave')->group(function () {
            Route::get('leave/types', [Api\LeaveController::class, 'types']);
            Route::get('leave/applications', [Api\LeaveController::class, 'index']);
            Route::post('leave/applications', [Api\LeaveController::class, 'store']);
            Route::post('leave/applications/{leave}/cancel', [Api\LeaveController::class, 'cancel']);
        });

        Route::middleware('module:payroll')->group(function () {
            Route::get('payslips', [Api\PayslipController::class, 'index']);
            Route::get('payslips/{payslip}', [Api\PayslipController::class, 'show']);
        });

        Route::middleware('module:gate')->group(function () {
            Route::get('gate-passes/types', [Api\GatePassController::class, 'types']);
            Route::get('gate-passes', [Api\GatePassController::class, 'index']);
            Route::post('gate-passes', [Api\GatePassController::class, 'store']);
            Route::post('gate-passes/{gatePass}/cancel', [Api\GatePassController::class, 'cancel']);

            Route::get('visitors', [Api\VisitorController::class, 'index']);
            Route::post('visitors/invite', [Api\VisitorController::class, 'invite']);
            Route::get('employees/lookup', [Api\VisitorController::class, 'hosts']);
        });

        // Manager / HR (approvals are role-checked inside ApprovalService)
        Route::get('manager/team', [Api\ManagerController::class, 'team']);
        Route::get('approvals/pending', [Api\ManagerController::class, 'pending']);
        Route::post('approvals/{approval}/{decision}', [Api\ManagerController::class, 'act'])->whereIn('decision', ['approve', 'reject']);

        // Security / Gate
        Route::middleware(['role:security', 'module:gate'])->prefix('security')->group(function () {
            Route::get('dashboard', [Api\SecurityController::class, 'dashboard']);
            Route::post('visits', [Api\SecurityController::class, 'register']);
            Route::get('visits', [Api\SecurityController::class, 'visits']);
            Route::get('visits/{visit}', [Api\SecurityController::class, 'showVisit']);
            Route::post('visits/{visit}/check-in', [Api\SecurityController::class, 'checkIn']);
            Route::post('visits/{visit}/check-out', [Api\SecurityController::class, 'checkOut']);
            Route::post('scan', [Api\SecurityController::class, 'scan']);
            Route::get('gate-passes', [Api\SecurityController::class, 'gatePasses']);
            Route::post('gate-passes/{gatePass}/out', [Api\SecurityController::class, 'gatePassOut']);
            Route::post('gate-passes/{gatePass}/return', [Api\SecurityController::class, 'gatePassReturn']);
        });
    });
});
