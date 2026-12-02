<?php

namespace App\Services\Devices;

use App\Models\AttendanceDevice;
use Illuminate\Support\Carbon;

interface DeviceConnector
{
    /** @return array{ok: bool, message: string, info?: array} */
    public function test(AttendanceDevice $device): array;

    /**
     * Punches newer than $since.
     *
     * @return iterable<array{code: string, time: Carbon, direction: ?string, verify: ?string}>
     */
    public function fetch(AttendanceDevice $device, ?Carbon $since): iterable;
}
