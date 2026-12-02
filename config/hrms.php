<?php

/*
|--------------------------------------------------------------------------
| Krest HRMS configuration
|--------------------------------------------------------------------------
| Roles and the modules each role may open. A module key matches the
| `permission:<module>` middleware used in routes/web.php. Super Admin
| always passes. Edit this map (or move it to a DB table later) to change
| who sees what, without touching controllers.
*/

return [

    'roles' => [
        'super_admin'     => 'Super Admin',
        'hr_manager'      => 'HR Manager',
        'payroll_manager' => 'Payroll Manager',
        'manager'         => 'Reporting Manager',
        'security'        => 'Security Guard',
        'employee'        => 'Employee',
    ],

    'permissions' => [
        'hr_manager' => [
            'dashboard', 'organisation', 'configuration', 'employees', 'attendance',
            'leave', 'shifts', 'gate', 'approvals', 'reports', 'payroll.view',
        ],
        'payroll_manager' => [
            'dashboard', 'payroll', 'payroll.view', 'configuration', 'reports', 'approvals',
        ],
        'manager' => [
            'dashboard', 'attendance', 'leave', 'approvals', 'reports',
        ],
        'security' => [
            'gate',
        ],
        'employee' => [],
    ],

    'gps' => [
        // Attendance is flagged when the phone reports worse accuracy than this.
        'min_accuracy_m'         => (int) env('HRMS_GPS_MIN_ACCURACY_M', 100),
        // When true, check-in outside every permitted geofence is refused.
        // When false it is accepted but flagged for the manager.
        'block_outside_geofence' => (bool) env('HRMS_BLOCK_OUTSIDE_GEOFENCE', true),
    ],

    'gate_pass_types' => [
        'personal'     => 'Personal Exit',
        'official'     => 'Official Work',
        'lunch'        => 'Lunch Exit',
        'emergency'    => 'Emergency Exit',
        'medical'      => 'Medical Exit',
        'short'        => 'Short Duration',
        'half_day'     => 'Half-day Exit',
        'outside_duty' => 'Full-day Outside Duty',
    ],

    'visitor_types' => [
        'guest' => 'Guest', 'customer' => 'Customer', 'vendor' => 'Vendor',
        'supplier' => 'Supplier', 'contractor' => 'Contractor',
        'candidate' => 'Interview Candidate', 'delivery' => 'Delivery',
        'government' => 'Government Official', 'auditor' => 'Auditor',
        'service' => 'Service Engineer', 'other' => 'Other',
    ],

    'material_pass_types' => [
        'inward' => 'Material Inward', 'outward' => 'Material Outward',
        'asset' => 'Company Asset Movement', 'personal' => 'Personal Belongings',
        'repair' => 'Repair / Service', 'vendor_delivery' => 'Vendor Delivery',
        'scrap' => 'Scrap Movement',
    ],

    'employee_categories' => [
        'permanent' => 'Permanent', 'probationary' => 'Probationary',
        'contractual' => 'Contractual', 'temporary' => 'Temporary',
        'trainee' => 'Trainee', 'intern' => 'Intern', 'consultant' => 'Consultant',
        'part_time' => 'Part-time', 'field' => 'Field Employee', 'wfh' => 'Work-from-home',
    ],
];
