<?php

namespace App\Http\Controllers\Device;

use App\Http\Controllers\Controller;
use App\Models\AttendancePoint;
use App\Services\AttendanceQrService;
use App\Support\Tenant;

/**
 * Gate / store-entrance display. Open the kiosk URL on a tablet or TV at the
 * main gate; it shows the rotating QR that employees scan in the mobile app.
 */
class KioskController extends Controller
{
    private function point(string $token): AttendancePoint
    {
        $p = AttendancePoint::withoutGlobalScopes()->with(['branch', 'company'])->where('kiosk_token', $token)->where('is_active', true)->firstOrFail();
        abort_if($p->company->isSuspended(), 403, 'Company suspended');
        Tenant::set($p->company);
        return $p;
    }

    public function show(string $token)
    {
        $p = $this->point($token);
        return view('kiosk.show', ['point' => $p, 'token' => $token]);
    }

    public function code(string $token, AttendanceQrService $qr)
    {
        $p = $this->point($token);
        $p->forceFill(['last_seen_at' => now()])->saveQuietly();
        return response()->json($qr->payload($p) + ['server_time' => now()->format('h:i:s A')])->header('Cache-Control', 'no-store');
    }
}
