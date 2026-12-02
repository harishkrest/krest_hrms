<?php

namespace App\Http\Controllers\Device;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Services\Devices\DeviceSyncService;
use App\Services\Devices\PunchProcessor;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * ZKTeco "ADMS / iClock" push protocol (also eSSL, Biomax, Realtime, Identix,
 * Mantra, Secureye ...). On the machine: Menu → Comm → Cloud Server Setting →
 * Server address = HRMS host, port = 80/443, then register the machine's
 * serial number under Configuration → Attendance Machines. Nothing else.
 *
 *   GET  /iclock/cdata?SN=..&options=all   handshake / options
 *   POST /iclock/cdata?SN=..&table=ATTLOG  attendance lines (tab separated)
 *   GET  /iclock/getrequest?SN=..          command poll
 *   POST /iclock/devicecmd?SN=..           command result
 */
class AdmsController extends Controller
{
    private function device(Request $request): ?AttendanceDevice
    {
        $sn = trim((string) $request->query('SN'));
        if ($sn === '') return null;
        $d = AttendanceDevice::withoutGlobalScopes()->with('company')->where('serial_number', $sn)
            ->where('connection_type', 'adms_push')->where('is_active', true)->first();
        if ($d) {
            Tenant::set($d->company);
            $d->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
        return $d;
    }

    private function text(string $body, int $status = 200): Response
    {
        return response($body, $status)->header('Content-Type', 'text/plain');
    }

    public function handshake(Request $request)
    {
        $d = $this->device($request);
        if (! $d) {
            Log::warning('ADMS: unregistered device '.$request->query('SN'));
            return $this->text('Unknown device', 404);
        }
        $tzHours = Carbon::now($d->timezone)->utcOffset() / 60;
        $stamp = $d->last_punch_at ? $d->last_punch_at->timestamp : 'None';

        return $this->text(implode("\n", [
            'GET OPTION FROM: '.$d->serial_number,
            'ATTLOGStamp='.$stamp,
            'OPERLOGStamp=9999',
            'ATTPHOTOStamp=None',
            'ErrorDelay=30',
            'Delay=10',
            'TransTimes=00:00;14:05',
            'TransInterval=1',
            'TransFlag=TransData AttLog',
            'TimeZone='.$tzHours,
            'Realtime=1',
            'Encrypt=None',
        ]));
    }

    public function receive(Request $request, DeviceSyncService $sync, PunchProcessor $processor)
    {
        $d = $this->device($request);
        if (! $d) return $this->text('Unknown device', 404);

        if (strtoupper((string) $request->query('table')) !== 'ATTLOG') {
            return $this->text('OK'); // OPERLOG, ATTPHOTO, USERINFO ... acknowledged, ignored
        }

        $punches = [];
        foreach (preg_split('/\r\n|\n|\r/', trim($request->getContent())) as $line) {
            $f = explode("\t", trim($line));
            if (count($f) < 2 || $f[0] === '') continue;
            try {
                $time = Carbon::parse($f[1], $d->timezone);
            } catch (\Throwable) {
                continue;
            }
            $punches[] = ['code' => $f[0], 'time' => $time, 'direction' => config('devices.adms_status_map.'.($f[2] ?? '')), 'verify' => $f[3] ?? null];
        }
        $stored = $sync->store($d, $punches);
        $processor->process($d->company_id);
        $d->forceFill(['last_sync_at' => now(), 'last_status' => 'ok'])->saveQuietly();

        return $this->text('OK: '.count($punches));
    }

    public function getRequest(Request $request)
    {
        return $this->device($request) ? $this->text('OK') : $this->text('Unknown device', 404);
    }

    public function deviceCmd(Request $request)
    {
        $this->device($request);
        return $this->text('OK');
    }
}
