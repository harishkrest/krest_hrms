<?php

namespace App\Services\Devices;

use RuntimeException;

/**
 * Minimal ZK (ZKTeco / eSSL / Biomax / Realtime family) UDP protocol client,
 * port 4370 – enough to connect, read device info and download attendance
 * logs. Packet layout, checksum, comm-key and buffered reads follow the
 * open-source pyzk implementation. Firmware varies: if a model does not
 * answer over UDP, use the ADMS push connector instead.
 */
class ZkProtocol
{
    public const CMD_CONNECT = 1000;
    public const CMD_EXIT = 1001;
    public const CMD_ENABLEDEVICE = 1002;
    public const CMD_DISABLEDEVICE = 1003;
    public const CMD_ACK_OK = 2000;
    public const CMD_ACK_ERROR = 2001;
    public const CMD_ACK_DATA = 2002;
    public const CMD_ACK_UNAUTH = 2005;
    public const CMD_AUTH = 1102;
    public const CMD_PREPARE_DATA = 1500;
    public const CMD_DATA = 1501;
    public const CMD_FREE_DATA = 1502;
    public const CMD_PREPARE_BUFFER = 1503;
    public const CMD_READ_BUFFER = 1504;
    public const CMD_ATTLOG_RRQ = 13;
    public const CMD_GET_FREE_SIZES = 50;
    public const CMD_OPTIONS_RRQ = 11;

    private const USHRT_MAX = 65535;
    private const MAX_CHUNK = 16 * 1024;

    /** @var resource|null */
    private $sock = null;
    private int $session = 0;
    private int $reply = self::USHRT_MAX - 1;
    private int $response = 0;
    private string $data = '';

    public function __construct(
        private string $ip,
        private int $port = 4370,
        private int $timeout = 6,
        private int $commKey = 0,
    ) {}

    public function connect(): void
    {
        $this->sock = @stream_socket_client("udp://{$this->ip}:{$this->port}", $errno, $err, $this->timeout);
        if (! $this->sock) {
            throw new RuntimeException("Cannot open UDP socket to {$this->ip}:{$this->port} ({$err})");
        }
        stream_set_timeout($this->sock, $this->timeout);

        $this->command(self::CMD_CONNECT);
        if ($this->response === self::CMD_ACK_UNAUTH) {
            $this->command(self::CMD_AUTH, $this->makeCommKey($this->commKey, $this->session));
        }
        if ($this->response !== self::CMD_ACK_OK) {
            throw new RuntimeException('Device refused the connection (check comm key / password). Response '.$this->response);
        }
    }

    public function disconnect(): void
    {
        if ($this->sock) {
            try { $this->command(self::CMD_EXIT); } catch (\Throwable) {}
            fclose($this->sock);
            $this->sock = null;
        }
    }

    /** Read a device option, e.g. "~SerialNumber", "~DeviceName", "~ZKFPVersion". */
    public function option(string $key): ?string
    {
        $this->command(self::CMD_OPTIONS_RRQ, $key."\0");
        if ($this->response !== self::CMD_ACK_OK) return null;
        $value = explode('=', rtrim($this->data, "\0"), 2)[1] ?? null;
        return $value !== null ? trim($value) : null;
    }

    /** Number of attendance records stored on the device. */
    public function recordCount(): int
    {
        $this->command(self::CMD_GET_FREE_SIZES);
        if ($this->response !== self::CMD_ACK_OK || strlen($this->data) < 80) return 0;
        $fields = array_values(unpack('l20', substr($this->data, 0, 80)));
        return (int) ($fields[8] ?? 0);
    }

    /** @return array<int, array{code: string, time: string, status: int, punch: int}> */
    public function attendance(): array
    {
        $records = $this->recordCount();
        if ($records === 0) return [];

        $buf = $this->readWithBuffer(self::CMD_ATTLOG_RRQ);
        if (strlen($buf) < 4) return [];
        $total = unpack('V', substr($buf, 0, 4))[1];
        $recordSize = intdiv($total, $records);
        $buf = substr($buf, 4);

        $out = [];
        for ($off = 0; $off + $recordSize <= strlen($buf); $off += $recordSize) {
            $r = substr($buf, $off, $recordSize);
            if ($recordSize === 8) {
                $u = unpack('vuid/Cstatus/a4ts/Cpunch', $r);
                $out[] = ['code' => (string) $u['uid'], 'time' => $this->decodeTime($u['ts']), 'status' => $u['status'], 'punch' => $u['punch']];
            } elseif ($recordSize === 16) {
                $u = unpack('Vuser/a4ts/Cstatus/Cpunch', $r);
                $out[] = ['code' => (string) $u['user'], 'time' => $this->decodeTime($u['ts']), 'status' => $u['status'], 'punch' => $u['punch']];
            } elseif ($recordSize >= 40) {
                $u = unpack('vuid/a24user/Cstatus/a4ts/Cpunch', $r);
                $code = trim(explode("\0", $u['user'])[0]) ?: (string) $u['uid'];
                $out[] = ['code' => $code, 'time' => $this->decodeTime($u['ts']), 'status' => $u['status'], 'punch' => $u['punch']];
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ internals

    private function readWithBuffer(int $command): string
    {
        $this->command(self::CMD_PREPARE_BUFFER, pack('c', 1).pack('v', $command).pack('V', 0).pack('V', 0));
        if ($this->response === self::CMD_DATA) {
            return $this->data;
        }
        if ($this->response !== self::CMD_ACK_OK) {
            throw new RuntimeException('Device did not prepare the attendance buffer.');
        }
        $size = unpack('V', substr($this->data, 1, 4))[1];
        $data = '';
        $start = 0;
        while ($start < $size) {
            $chunk = min(self::MAX_CHUNK, $size - $start);
            $data .= $this->readChunk($start, $chunk);
            $start += $chunk;
        }
        $this->command(self::CMD_FREE_DATA);
        return $data;
    }

    private function readChunk(int $start, int $size): string
    {
        for ($try = 0; $try < 3; $try++) {
            $this->command(self::CMD_READ_BUFFER, pack('V', $start).pack('V', $size));
            if ($this->response === self::CMD_DATA) {
                return $this->data;
            }
            if ($this->response === self::CMD_PREPARE_DATA) {
                $out = '';
                while (true) {
                    $pkt = fread($this->sock, 1024 + 8);
                    if ($pkt === false || strlen($pkt) < 8) break;
                    $cmd = unpack('v', substr($pkt, 0, 2))[1];
                    if ($cmd === self::CMD_DATA) {
                        $out .= substr($pkt, 8);
                    } else {
                        break; // CMD_ACK_OK ends the chunk
                    }
                }
                return $out;
            }
        }
        throw new RuntimeException("Failed reading data chunk at {$start}.");
    }

    private function command(int $cmd, string $payload = ''): void
    {
        $header = pack('vvvv', $cmd, 0, $this->session, $this->reply);
        $checksum = $this->checksum($header.$payload);
        $this->reply = ($this->reply + 1) >= self::USHRT_MAX ? $this->reply + 1 - self::USHRT_MAX : $this->reply + 1;
        $packet = pack('vvvv', $cmd, $checksum, $this->session, $this->reply).$payload;

        if (@fwrite($this->sock, $packet) === false) {
            throw new RuntimeException('Write to device failed.');
        }
        $resp = fread($this->sock, 65535);
        $meta = stream_get_meta_data($this->sock);
        if ($resp === false || $resp === '' || $meta['timed_out']) {
            throw new RuntimeException("No response from {$this->ip}:{$this->port} (timeout). Check IP, port 4370 and that the server can reach the device.");
        }
        $h = unpack('vcmd/vchk/vsession/vreply', substr($resp, 0, 8));
        $this->response = $h['cmd'];
        $this->reply = $h['reply'];
        if ($cmd === self::CMD_CONNECT) {
            $this->session = $h['session'];
        }
        $this->data = substr($resp, 8);
    }

    private function checksum(string $p): int
    {
        $bytes = array_values(unpack('C*', $p));
        $n = count($bytes);
        $sum = 0;
        for ($i = 0; $i + 1 < $n; $i += 2) {
            $sum += $bytes[$i] | ($bytes[$i + 1] << 8);
            if ($sum > self::USHRT_MAX) $sum -= self::USHRT_MAX;
        }
        if ($n % 2) $sum += $bytes[$n - 1];
        while ($sum > self::USHRT_MAX) $sum -= self::USHRT_MAX;
        $sum = ~$sum;
        while ($sum < 0) $sum += self::USHRT_MAX;
        return $sum & 0xFFFF;
    }

    private function makeCommKey(int $key, int $session, int $ticks = 50): string
    {
        $k = 0;
        for ($i = 0; $i < 32; $i++) {
            $k = ($key & (1 << $i)) ? (($k << 1) | 1) : ($k << 1);
        }
        $k = ($k + $session) & 0xFFFFFFFF;
        $b = array_values(unpack('C4', pack('V', $k)));
        $b = [$b[0] ^ ord('Z'), $b[1] ^ ord('K'), $b[2] ^ ord('S'), $b[3] ^ ord('O')];
        $h = array_values(unpack('v2', pack('C4', ...$b)));
        $b = array_values(unpack('C4', pack('v2', $h[1], $h[0])));
        $t = 0xFF & $ticks;
        return pack('C4', $b[0] ^ $t, $b[1] ^ $t, $t, $b[3] ^ $t);
    }

    private function decodeTime(string $raw): string
    {
        $t = unpack('V', $raw)[1];
        $second = $t % 60; $t = intdiv($t, 60);
        $minute = $t % 60; $t = intdiv($t, 60);
        $hour = $t % 24; $t = intdiv($t, 24);
        $day = $t % 31 + 1; $t = intdiv($t, 31);
        $month = $t % 12 + 1; $t = intdiv($t, 12);
        $year = $t + 2000;
        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
    }
}
