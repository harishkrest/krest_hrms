<?php

namespace App\Services\Devices;

use App\Models\AttendanceDevice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Hikvision face / fingerprint terminals via ISAPI (HTTP digest). */
class HikvisionConnector implements DeviceConnector
{
    private function base(AttendanceDevice $d): string
    {
        $url = str_starts_with((string) $d->ip_address, 'http') ? rtrim($d->ip_address, '/') : 'http://'.$d->ip_address;
        if ($d->port && ! parse_url($url, PHP_URL_PORT) && (int) $d->port !== 80) {
            $url .= ':'.$d->port;
        }
        return $url;
    }

    private function http(AttendanceDevice $d)
    {
        return Http::withDigestAuth((string) $d->username, (string) $d->password)->timeout(15)->acceptJson();
    }

    public function test(AttendanceDevice $device): array
    {
        try {
            $res = $this->http($device)->get($this->base($device).'/ISAPI/System/deviceInfo');
            if (! $res->successful()) {
                return ['ok' => false, 'message' => "Device answered HTTP {$res->status()} - check user/password."];
            }
            preg_match('/<serialNumber>([^<]+)</', $res->body(), $m);
            preg_match('/<model>([^<]+)</', $res->body(), $mm);
            return ['ok' => true, 'message' => 'Connected to '.($mm[1] ?? 'Hikvision device'), 'info' => ['serial' => $m[1] ?? null]];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function fetch(AttendanceDevice $device, ?Carbon $since): iterable
    {
        $tz = $device->timezone;
        $from = ($since ?? now($tz)->subDays(3))->copy()->setTimezone($tz);
        $to = now($tz);
        $position = 0;
        $searchId = (string) Str::uuid();

        do {
            $res = $this->http($device)->post($this->base($device).'/ISAPI/AccessControl/AcsEvent?format=json', [
                'AcsEventCond' => [
                    'searchID' => $searchId, 'searchResultPosition' => $position, 'maxResults' => 30,
                    'major' => 5, 'minor' => 0,
                    'startTime' => $from->format('Y-m-d\TH:i:sP'), 'endTime' => $to->format('Y-m-d\TH:i:sP'),
                ],
            ]);
            if (! $res->successful()) {
                throw new RuntimeException("ISAPI AcsEvent failed: HTTP {$res->status()}");
            }
            $ev = $res->json('AcsEvent') ?? [];
            $list = $ev['InfoList'] ?? [];
            foreach ($list as $row) {
                $code = $row['employeeNoString'] ?? ($row['employeeNo'] ?? null);
                if (! $code || empty($row['time'])) continue;
                $time = Carbon::parse($row['time'])->setTimezone(config('app.timezone'));
                if ($since && $time->lte($since)) continue;
                $dir = strtolower((string) ($row['attendanceStatus'] ?? ''));
                yield ['code' => (string) $code, 'time' => $time,
                    'direction' => str_contains($dir, 'checkin') ? 'in' : (str_contains($dir, 'checkout') ? 'out' : null),
                    'verify' => $row['currentVerifyMode'] ?? null];
            }
            $position += count($list);
            $more = ($ev['responseStatusStrg'] ?? '') === 'MORE' && count($list) > 0;
        } while ($more);
    }
}
