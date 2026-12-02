<?php

namespace App\Services\Devices;

use App\Models\AttendanceDevice;
use Illuminate\Support\Carbon;

/** Pull punches from ZKTeco-family machines on the LAN (UDP 4370). */
class ZkTcpConnector implements DeviceConnector
{
    private function client(AttendanceDevice $d): ZkProtocol
    {
        return new ZkProtocol($d->ip_address, (int) ($d->port ?: 4370), 6, (int) ($d->comm_key ?: 0));
    }

    public function test(AttendanceDevice $device): array
    {
        $zk = $this->client($device);
        try {
            $zk->connect();
            $info = ['serial' => $zk->option('~SerialNumber'), 'name' => $zk->option('~DeviceName'), 'records' => $zk->recordCount()];
            return ['ok' => true, 'message' => "Connected. {$info['records']} punch record(s) on device.", 'info' => $info];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        } finally {
            $zk->disconnect();
        }
    }

    public function fetch(AttendanceDevice $device, ?Carbon $since): iterable
    {
        $zk = $this->client($device);
        $zk->connect();
        try {
            foreach ($zk->attendance() as $r) {
                $time = Carbon::parse($r['time'], $device->timezone);
                if ($since && $time->lte($since)) continue;
                yield [
                    'code' => $r['code'],
                    'time' => $time,
                    'direction' => config('devices.adms_status_map.'.$r['punch']) ?? null,
                    'verify' => (string) $r['status'],
                ];
            }
        } finally {
            $zk->disconnect();
        }
    }
}
