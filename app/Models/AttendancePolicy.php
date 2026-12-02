<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendancePolicy extends Model
{
    use \App\Concerns\BelongsToCompany;

    protected $guarded = ['id'];
    protected $casts = [
        'geofence_on_checkout' => 'boolean', 'field_staff_bypass_geofence' => 'boolean',
        'block_poor_accuracy' => 'boolean', 'block_mock_location' => 'boolean',
        'allow_weekly_off_punch' => 'boolean', 'allow_holiday_punch' => 'boolean',
        'overtime_requires_approval' => 'boolean', 'auto_checkout' => 'boolean',
    ];

    public const MOBILE_MODES = [
        'qr_geofence' => 'Dynamic QR at gate + geofence (recommended)',
        'geofence' => 'GPS geofence only',
        'disabled' => 'Mobile attendance disabled (machines / web only)',
    ];

    /** Policy for the current company (created with defaults on first use). */
    public static function current(): self
    {
        return static::firstOrCreate(['company_id' => Company::current()->id]);
    }

    public function requiresQr(): bool
    {
        return $this->mobile_mode === 'qr_geofence';
    }
}
