<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalWorkflow extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['min_value' => 'float', 'is_active' => 'boolean'];

    public const MODULES = [
        'leave' => 'Leave', 'regularization' => 'Attendance Regularisation', 'gate_pass' => 'Employee Gate Pass',
        'material_pass' => 'Material Pass', 'visit' => 'Visitor Approval (Host)',
    ];

    public const APPROVER_TYPES = [
        'reporting_manager' => 'Reporting Manager',
        'host_employee'     => 'Host Employee (visitors)',
        'role'              => 'Role',
    ];
}
