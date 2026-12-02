<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Models\Branch;
use App\Models\DevicePunch;
use App\Models\Employee;
use App\Services\Devices\DeviceSyncService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Configuration → Attendance Machines: add a machine with brand + connection details, no coding. */
class AttendanceDeviceController extends Controller
{
    public function index()
    {
        return view('devices.index', [
            'devices' => AttendanceDevice::with('branch')->withCount(['punches as today_count' => fn ($q) => $q->whereDate('punched_at', today())])->orderBy('name')->get(),
            'unmapped' => DevicePunch::where('processed', true)->whereNull('employee_id')->where('created_at', '>=', now()->subDays(7))->distinct('user_code')->count('user_code'),
            'admsServer' => DeviceSyncService::admsServer(),
        ]);
    }

    public function create()
    {
        return view('devices.form', ['device' => new AttendanceDevice(['brand' => 'zkteco', 'connection_type' => 'adms_push', 'timezone' => config('app.timezone'), 'sync_interval_min' => 5, 'is_active' => true]),
            'branches' => Branch::orderBy('name')->get(), 'admsServer' => DeviceSyncService::admsServer()]);
    }

    public function edit(AttendanceDevice $device)
    {
        return view('devices.form', ['device' => $device, 'branches' => Branch::orderBy('name')->get(), 'admsServer' => DeviceSyncService::admsServer()]);
    }

    public function store(Request $request)
    {
        $device = AttendanceDevice::create($this->validated($request));
        return redirect()->route('devices.edit', $device)->with('success', 'Machine added. Use "Test connection" to verify.');
    }

    public function update(Request $request, AttendanceDevice $device)
    {
        $data = $this->validated($request, $device);
        if (blank($data['password'] ?? null)) unset($data['password']); // keep stored password
        $device->update($data);
        return back()->with('success', 'Machine updated.');
    }

    public function destroy(AttendanceDevice $device)
    {
        $device->delete();
        return redirect()->route('devices.index')->with('success', 'Machine removed. Its punches already converted to attendance are kept.');
    }

    public function test(AttendanceDevice $device, DeviceSyncService $sync)
    {
        $r = $sync->test($device);
        return back()->with($r['ok'] ? 'success' : 'error', $r['message']);
    }

    public function sync(AttendanceDevice $device, DeviceSyncService $sync)
    {
        try {
            $n = $sync->sync($device);
            return back()->with('success', "Synced: {$n} new punch(es) downloaded and processed.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Sync failed: '.$e->getMessage());
        }
    }

    public function import(Request $request, AttendanceDevice $device, DeviceSyncService $sync)
    {
        $request->validate(['file' => 'required|file|max:10240|mimes:csv,txt']);
        try {
            $n = $sync->importCsv($device, $request->file('file')->getRealPath());
            return back()->with('success', "Imported {$n} new punch(es).");
        } catch (\Throwable $e) {
            return back()->with('error', 'Import failed: '.$e->getMessage());
        }
    }

    public function punches(Request $request)
    {
        return view('devices.punches', [
            'punches' => DevicePunch::with(['device', 'employee'])
                ->when($request->device_id, fn ($q, $v) => $q->where('device_id', $v))
                ->when($request->unmapped, fn ($q) => $q->whereNull('employee_id')->where('processed', true))
                ->when($request->date, fn ($q, $d) => $q->whereDate('punched_at', $d))
                ->latest('punched_at')->paginate(50)->withQueryString(),
            'devices' => AttendanceDevice::orderBy('name')->get(),
        ]);
    }

    /** Bulk map machine user codes to employees. */
    public function mapping(Request $request)
    {
        if ($request->isMethod('post')) {
            $codes = $request->validate(['codes' => 'array', 'codes.*' => 'nullable|string|max:30'])['codes'] ?? [];
            foreach ($codes as $employeeId => $code) {
                Employee::whereKey($employeeId)->update(['biometric_code' => $code ?: null]);
            }
            // re-process punches that were unknown
            DevicePunch::whereNull('employee_id')->where('created_at', '>=', now()->subDays(45))->update(['processed' => false]);
            app(\App\Services\Devices\PunchProcessor::class)->process(\App\Models\Company::current()->id);
            return back()->with('success', 'Biometric codes saved and pending punches re-processed.');
        }
        $unknown = DevicePunch::whereNull('employee_id')->where('processed', true)->where('created_at', '>=', now()->subDays(45))
            ->select('user_code')->distinct()->pluck('user_code');
        return view('devices.mapping', [
            'employees' => Employee::active()->with('department')->orderBy('employee_code')->get(),
            'unknown' => $unknown,
        ]);
    }

    private function validated(Request $request, ?AttendanceDevice $device = null): array
    {
        $brands = config('devices.brands');
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'branch_id' => 'nullable|tenant_exists:branches',
            'brand' => ['required', Rule::in(array_keys($brands))],
            'connection_type' => ['required', Rule::in(array_keys(config('devices.connections')))],
            'serial_number' => ['nullable', 'required_if:connection_type,adms_push', 'string', 'max:60', Rule::unique('attendance_devices')->ignore($device?->id)],
            'ip_address' => 'nullable|required_if:connection_type,zk_tcp,hik_isapi|string|max:100',
            'port' => 'nullable|integer|min:1|max:65535',
            'username' => 'nullable|string|max:60',
            'password' => 'nullable|string|max:120',
            'comm_key' => 'nullable|digits_between:1,8',
            'timezone' => 'required|timezone',
            'sync_interval_min' => 'required|integer|min:1|max:1440',
            'settings' => 'nullable|array',
        ]);
        if (! in_array($data['connection_type'], $brands[$data['brand']]['connections'], true)) {
            abort(back()->withInput()->with('error', "{$brands[$data['brand']]['label']} does not support ".config('devices.connections.'.$data['connection_type'].'.label').'.'));
        }
        $data['port'] ??= config('devices.connections.'.$data['connection_type'].'.default_port');
        $data['is_active'] = $request->boolean('is_active');
        return $data;
    }
}
