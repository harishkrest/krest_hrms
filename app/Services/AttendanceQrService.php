<?php

namespace App\Services;

use App\Models\AttendancePoint;
use App\Models\AttendancePolicy;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

/**
 * Dynamic (rotating) attendance QR shown on the gate / store kiosk screen.
 *
 *   KQR1.<CompanyID>.<pointId>.<window>.<signature>
 *
 * window = floor(unix time / rotate seconds). The signature is an HMAC of
 * point + window with the point's secret, so a photographed or forwarded
 * code stops working after one rotation, and codes can't be forged.
 */
class AttendanceQrService
{
    public function payload(AttendancePoint $point, ?int $time = null): array
    {
        $rotate = $this->rotateSeconds();
        $time ??= time();
        $window = intdiv($time, $rotate);
        $companyUid = $point->company?->company_uid ?? Tenant::company()?->company_uid;

        return [
            'code' => sprintf('KQR1.%s.%d.%d.%s', $companyUid, $point->id, $window, $this->sign($point, $window)),
            'expires_in' => $rotate - ($time % $rotate),
            'rotate_seconds' => $rotate,
        ];
    }

    /** @throws ValidationException */
    public function verify(string $code): AttendancePoint
    {
        $parts = explode('.', trim($code));
        if (count($parts) !== 5 || $parts[0] !== 'KQR1') {
            throw ValidationException::withMessages(['qr_code' => 'This is not an attendance QR code. Scan the code shown on the gate screen.']);
        }
        [, $companyUid, $pointId, $window, $sig] = $parts;

        if ($companyUid !== Tenant::company()?->company_uid) {
            throw ValidationException::withMessages(['qr_code' => 'This QR code belongs to a different company.']);
        }
        $point = AttendancePoint::with('branch')->where('is_active', true)->find((int) $pointId);
        if (! $point) {
            throw ValidationException::withMessages(['qr_code' => 'Attendance point not found or disabled.']);
        }

        $current = intdiv(time(), $this->rotateSeconds());
        // Accept the current and previous window (scan near the rotation edge) plus one ahead for clock skew.
        if ((int) $window < $current - 1 || (int) $window > $current + 1) {
            throw ValidationException::withMessages(['qr_code' => 'QR code expired. Scan the live code on the gate screen again.']);
        }
        if (! hash_equals($this->sign($point, (int) $window), $sig)) {
            throw ValidationException::withMessages(['qr_code' => 'Invalid QR code.']);
        }
        return $point;
    }

    private function sign(AttendancePoint $point, int $window): string
    {
        return substr(hash_hmac('sha256', $point->id.'.'.$window, $point->qr_secret), 0, 20);
    }

    private function rotateSeconds(): int
    {
        return max(10, (int) (Tenant::check() ? AttendancePolicy::current()->qr_rotate_seconds : 30));
    }
}
