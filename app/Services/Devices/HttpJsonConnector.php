<?php

namespace App\Services\Devices;

use App\Models\AttendanceDevice;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Generic HTTP JSON pull (Matrix COSEC, BioStar, middleware, custom APIs).
 * settings: url (may contain {since} / {since_date}), auth (none|basic|bearer),
 *           list_path ("data.punches"), code_field, time_field, direction_field, time_format.
 */
class HttpJsonConnector implements DeviceConnector
{
    private function request(AttendanceDevice $d, ?Carbon $since)
    {
        $s = $d->settings ?? [];
        $url = $s['url'] ?? $d->ip_address;
        if (! $url) throw new RuntimeException('API URL is not configured.');
        $since ??= now()->subDays(3);
        $url = str_replace(['{since}', '{since_date}'], [urlencode($since->format('Y-m-d H:i:s')), $since->format('Y-m-d')], $url);

        $http = Http::timeout(20)->acceptJson();
        $http = match ($s['auth'] ?? 'none') {
            'basic' => $http->withBasicAuth((string) $d->username, (string) $d->password),
            'bearer' => $http->withToken((string) $d->password),
            default => $http,
        };
        $res = $http->get($url);
        if (! $res->successful()) throw new RuntimeException("API returned HTTP {$res->status()}");
        return $res->json();
    }

    public function test(AttendanceDevice $device): array
    {
        try {
            $json = $this->request($device, now()->subDay());
            $rows = Arr::get($json, $device->settings['list_path'] ?? '', $json);
            return ['ok' => true, 'message' => 'API reachable. '.(is_array($rows) ? count($rows) : 0).' row(s) in last 24 h.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function fetch(AttendanceDevice $device, ?Carbon $since): iterable
    {
        $s = $device->settings ?? [];
        $json = $this->request($device, $since);
        $rows = ($s['list_path'] ?? '') !== '' ? Arr::get($json, $s['list_path'], []) : $json;
        foreach ((array) $rows as $row) {
            $code = Arr::get($row, $s['code_field'] ?? 'user_id');
            $raw = Arr::get($row, $s['time_field'] ?? 'time');
            if ($code === null || ! $raw) continue;
            $time = ! empty($s['time_format']) ? Carbon::createFromFormat($s['time_format'], $raw, $device->timezone) : Carbon::parse($raw, $device->timezone);
            if ($since && $time->lte($since)) continue;
            $dir = strtolower((string) Arr::get($row, $s['direction_field'] ?? 'direction', ''));
            yield ['code' => (string) $code, 'time' => $time,
                'direction' => in_array($dir, ['in', 'checkin', 'check-in', '0', 'i'], true) ? 'in' : (in_array($dir, ['out', 'checkout', 'check-out', '1', 'o'], true) ? 'out' : null),
                'verify' => null];
        }
    }
}
