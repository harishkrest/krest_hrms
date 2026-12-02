<?php

namespace App\Services\Devices;

use App\Models\AttendanceDevice;
use App\Models\DevicePunch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Pull / import / receive punches, store them once, then turn them into attendance. */
class DeviceSyncService
{
    public function __construct(private PunchProcessor $processor) {}

    public function connector(AttendanceDevice $d): DeviceConnector
    {
        return match ($d->connection_type) {
            'zk_tcp' => new ZkTcpConnector(),
            'hik_isapi' => new HikvisionConnector(),
            'http_json' => new HttpJsonConnector(),
            default => throw new RuntimeException('This connection type does not support pulling ('.$d->connectionLabel().').'),
        };
    }

    public function test(AttendanceDevice $d): array
    {
        if ($d->connection_type === 'adms_push') {
            return $d->last_seen_at
                ? ['ok' => true, 'message' => 'Machine last contacted HRMS '.$d->last_seen_at->diffForHumans().'.']
                : ['ok' => false, 'message' => 'No contact yet. Set the machine\'s Cloud/ADMS server to '.self::admsServer().' and serial '.$d->serial_number.'.'];
        }
        if ($d->connection_type === 'csv_import') {
            return ['ok' => true, 'message' => 'Upload an export file with "Import punches".'];
        }
        $r = $this->connector($d)->test($d);
        $d->update(['last_status' => $r['ok'] ? 'ok' : 'error', 'last_error' => $r['ok'] ? null : $r['message']]);
        return $r;
    }

    /** @return int new punches stored */
    public function sync(AttendanceDevice $d): int
    {
        try {
            $count = $this->store($d, $this->connector($d)->fetch($d, $d->last_punch_at));
            $d->update(['last_sync_at' => now(), 'last_status' => 'ok', 'last_error' => null]);
            $this->processor->process($d->company_id);
            return $count;
        } catch (\Throwable $e) {
            $d->update(['last_sync_at' => now(), 'last_status' => 'error', 'last_error' => substr($e->getMessage(), 0, 500)]);
            throw $e;
        }
    }

    public function importCsv(AttendanceDevice $d, string $path): int
    {
        $count = $this->store($d, (new CsvImporter())->read($d, $path));
        $d->update(['last_sync_at' => now(), 'last_status' => 'ok']);
        $this->processor->process($d->company_id);
        return $count;
    }

    /**
     * @param iterable<array{code: string, time: Carbon, direction: ?string, verify: ?string}> $punches
     */
    public function store(AttendanceDevice $d, iterable $punches): int
    {
        $rows = [];
        $latest = $d->last_punch_at;
        foreach ($punches as $p) {
            $time = $p['time']->copy()->setTimezone(config('app.timezone'));
            $rows[] = [
                'company_id' => $d->company_id, 'device_id' => $d->id, 'user_code' => substr($p['code'], 0, 30),
                'punched_at' => $time->format('Y-m-d H:i:s'), 'direction' => $p['direction'], 'verify_type' => $p['verify'],
                'processed' => false, 'created_at' => now(), 'updated_at' => now(),
            ];
            if (! $latest || $time->gt($latest)) $latest = $time;
        }
        $inserted = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $inserted += DB::table('device_punches')->insertOrIgnore($chunk); // unique(device, code, time) de-duplicates
        }
        if ($latest) $d->update(['last_punch_at' => $latest]);
        return $inserted;
    }

    public static function admsServer(): string
    {
        $u = parse_url(config('app.url'));
        return ($u['host'] ?? 'your-hrms-host').':'.($u['port'] ?? (($u['scheme'] ?? 'http') === 'https' ? 443 : 80));
    }
}
