<?php

namespace App\Services\Devices;

use App\Models\AttendanceDevice;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Imports the attendance export of any machine software (eTimeTrack, BioTime,
 * iVMS, COSEC ...). Columns are matched by header name; defaults suit most exports:
 *   code: "Emp Code" / "User ID" / "PIN" / "Employee No"
 *   time: "Punch Time" / "DateTime" / "Date" + "Time"
 *   direction (optional): "Direction" / "Status" / "In/Out"
 */
class CsvImporter
{
    private const CODE = ['emp code', 'employee code', 'empcode', 'user id', 'userid', 'pin', 'employee no', 'employeeno', 'enroll no', 'card no', 'code'];
    private const DATETIME = ['punch time', 'punchtime', 'datetime', 'date time', 'log time', 'logtime', 'time stamp', 'timestamp', 'attendance time'];
    private const DATE = ['date', 'punch date', 'log date'];
    private const TIME = ['time', 'in time', 'log time only'];
    private const DIR = ['direction', 'status', 'in/out', 'inout', 'io', 'punch type', 'attendance status'];

    /** @return iterable<array{code: string, time: Carbon, direction: ?string, verify: ?string}> */
    public function read(AttendanceDevice $device, string $path): iterable
    {
        $fh = fopen($path, 'r');
        if (! $fh) throw new RuntimeException('Cannot open the uploaded file.');
        $first = fgets($fh);
        $delim = substr_count($first, "\t") > substr_count($first, ',') ? "\t" : (substr_count($first, ';') > substr_count($first, ',') ? ';' : ',');
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h))), str_getcsv($first, $delim));

        $map = $device->settings['csv'] ?? [];
        $find = fn (array $names, ?string $custom) => $custom !== null && $custom !== '' ? array_search(strtolower($custom), $header, true) : collect($names)->map(fn ($n) => array_search($n, $header, true))->first(fn ($i) => $i !== false);
        $iCode = $find(self::CODE, $map['code'] ?? null);
        $iDt = $find(self::DATETIME, $map['datetime'] ?? null);
        $iDate = $find(self::DATE, $map['date'] ?? null);
        $iTime = $find(self::TIME, $map['time'] ?? null);
        $iDir = $find(self::DIR, $map['direction'] ?? null);

        if ($iCode === false || $iCode === null || (($iDt === false || $iDt === null) && ($iDate === false || $iDate === null))) {
            throw new RuntimeException('Could not find employee code / date-time columns. Headers found: '.implode(', ', $header));
        }

        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            if (count($row) < 2 || trim((string) ($row[$iCode] ?? '')) === '') continue;
            $raw = ($iDt !== false && $iDt !== null) ? $row[$iDt] : trim(($row[$iDate] ?? '').' '.(($iTime !== false && $iTime !== null) ? $row[$iTime] : ''));
            try {
                $time = ! empty($map['format']) ? Carbon::createFromFormat($map['format'], trim($raw), $device->timezone) : Carbon::parse(str_replace('/', '-', trim($raw)), $device->timezone);
            } catch (\Throwable) {
                continue;
            }
            $dir = ($iDir !== false && $iDir !== null) ? strtolower(trim((string) ($row[$iDir] ?? ''))) : '';
            yield ['code' => trim((string) $row[$iCode]), 'time' => $time,
                'direction' => in_array($dir, ['in', 'i', '0', 'check in', 'checkin'], true) ? 'in' : (in_array($dir, ['out', 'o', '1', 'check out', 'checkout'], true) ? 'out' : null),
                'verify' => null];
        }
        fclose($fh);
    }
}
