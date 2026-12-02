<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\GatePass;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gate entry & visitor management shared by the security web panel and the
 * security / employee mobile apps (PRD §7). Gate movement is recorded
 * separately from attendance (PRD §7.8 note).
 */
class GateService
{
    public function __construct(private ApprovalService $approvals, private NotificationService $notify) {}

    public static function visitRules(): array
    {
        return [
            'name' => 'required|string|max:120',
            'mobile' => 'required|string|min:10|max:15',
            'email' => 'nullable|email',
            'company_name' => 'nullable|string|max:120',
            'visitor_type' => 'nullable|in:'.implode(',', array_keys(config('hrms.visitor_types'))),
            'purpose' => 'required|string|max:150',
            'host_employee_id' => 'required|tenant_exists:employees',
            'visitor_count' => 'nullable|integer|min:1|max:50',
            'vehicle_number' => 'nullable|string|max:20',
            'material_carried' => 'nullable|string|max:200',
            'id_proof_type' => 'nullable|string|max:30',
            'id_proof_last4' => 'nullable|digits:4',
            'expected_at' => 'nullable|date',
            'gate' => 'nullable|string|max:30',
            'photo' => 'nullable|image|max:4096',
        ];
    }

    /**
     * Walk-in (security, $preRegistered=false): host must accept -> status pending.
     * Pre-registered (host invites, $preRegistered=true): approved, QR sent to visitor.
     */
    public function registerVisit(array $data, ?UploadedFile $photo, User $by, bool $preRegistered): Visit
    {
        return DB::transaction(function () use ($data, $photo, $by, $preRegistered) {
            $visitor = Visitor::firstOrNew(['mobile' => $data['mobile']]);
            if ($visitor->is_blacklisted) {
                throw ValidationException::withMessages(['mobile' => 'This visitor is blacklisted: '.($visitor->blacklist_reason ?: 'contact security admin').'.']);
            }
            $visitor->fill(array_filter([
                'name' => $data['name'], 'email' => $data['email'] ?? null, 'company_name' => $data['company_name'] ?? null,
                'id_proof_type' => $data['id_proof_type'] ?? null, 'id_proof_last4' => $data['id_proof_last4'] ?? null,
            ], fn ($v) => $v !== null));
            if ($photo) {
                $visitor->photo_path = $photo->store('visitors', 'public');
            }
            $visitor->save();

            $host = Employee::findOrFail($data['host_employee_id']);
            $visit = Visit::create([
                'visitor_id' => $visitor->id,
                'branch_id' => $host->branch_id,
                'host_employee_id' => $host->id,
                'visitor_type' => $data['visitor_type'] ?? 'guest',
                'purpose' => $data['purpose'],
                'visitor_count' => $data['visitor_count'] ?? 1,
                'vehicle_number' => $data['vehicle_number'] ?? null,
                'material_carried' => $data['material_carried'] ?? null,
                'expected_at' => $data['expected_at'] ?? now(),
                'gate' => $data['gate'] ?? null,
                'is_pre_registered' => $preRegistered,
                'status' => $preRegistered ? 'approved' : 'pending',
                'created_by' => $by->id,
            ]);

            if ($preRegistered) {
                // TODO: send invitation SMS/WhatsApp with the QR (qr_token) to $visitor->mobile.
            } else {
                $this->approvals->start($visit, $host->company_id);
                $visit->refresh();
                $this->notify->send($host->user, 'Visitor at the gate', "{$visitor->name} ({$visit->purpose}) is waiting to meet you.", 'visitor', ['visit_id' => $visit->id]);
            }
            return $visit->load(['visitor', 'host']);
        });
    }

    public function checkInVisit(Visit $visit, User $by): Visit
    {
        if ($visit->visitor->is_blacklisted) {
            throw ValidationException::withMessages(['visit' => 'Visitor is blacklisted. Entry denied.']);
        }
        if ($visit->status === 'inside') {
            throw ValidationException::withMessages(['visit' => 'Visitor is already inside since '.$visit->checked_in_at->format('h:i A').'.']);
        }
        if (in_array($visit->status, ['rejected', 'completed', 'expired'], true)) {
            throw ValidationException::withMessages(['visit' => "This pass is {$visit->status}."]);
        }
        if ($visit->status === 'pending') {
            throw ValidationException::withMessages(['visit' => 'Waiting for the host to accept this visitor.']);
        }
        if ($visit->is_pre_registered && $visit->expected_at && ! $visit->expected_at->isSameDay(today())) {
            throw ValidationException::withMessages(['visit' => 'This invitation is valid for '.$visit->expected_at->format('d M Y').'.']);
        }

        $visit->update(['status' => 'inside', 'checked_in_at' => now()]);
        $this->notify->send($visit->host?->user, 'Your visitor has arrived', "{$visit->visitor->name} checked in at ".now()->format('h:i A').'.', 'visitor');
        return $visit;
    }

    public function checkOutVisit(Visit $visit): Visit
    {
        if ($visit->status !== 'inside') {
            throw ValidationException::withMessages(['visit' => 'Visitor is not inside.']);
        }
        $visit->update(['status' => 'completed', 'checked_out_at' => now()]);
        return $visit;
    }

    public function gatePassOut(GatePass $pass, User $by): GatePass
    {
        if ($pass->status !== 'approved') {
            throw ValidationException::withMessages(['pass' => "Gate pass is {$pass->status}; exit not allowed."]);
        }
        if (! $pass->date->isSameDay(today())) {
            throw ValidationException::withMessages(['pass' => 'Gate pass is valid for '.$pass->date->format('d M Y').'.']);
        }
        $pass->update(['status' => 'out', 'actual_out_at' => now(), 'verified_out_by' => $by->id]);
        return $pass;
    }

    public function gatePassReturn(GatePass $pass, User $by): GatePass
    {
        if ($pass->status !== 'out') {
            throw ValidationException::withMessages(['pass' => 'Employee is not marked out.']);
        }
        $pass->update(['status' => 'returned', 'actual_return_at' => now(), 'verified_in_by' => $by->id]);
        return $pass;
    }

    /**
     * Single QR entry point for the security scanner:
     *   VS-xxxx  visitor pass    -> check-in, or check-out if inside
     *   GP-xxxx  employee pass   -> out, or return if out
     *
     * @return array{kind:string, action:string, message:string, data:array}
     */
    public function scan(string $code, User $by): array
    {
        $code = trim($code);

        if (str_starts_with($code, 'VS-')) {
            $visit = Visit::with(['visitor', 'host.department'])->where('qr_token', $code)->first();
            if (! $visit) throw ValidationException::withMessages(['code' => 'Invalid visitor pass.']);
            if ($visit->status === 'inside') {
                $this->checkOutVisit($visit);
                return ['kind' => 'visit', 'action' => 'checked_out', 'message' => "{$visit->visitor->name} checked out", 'data' => $visit->fresh(['visitor', 'host'])->toApiArray()];
            }
            $this->checkInVisit($visit, $by);
            return ['kind' => 'visit', 'action' => 'checked_in', 'message' => "Visitor Checked In\n".now()->format('h:i A'), 'data' => $visit->fresh(['visitor', 'host'])->toApiArray()];
        }

        if (str_starts_with($code, 'GP-')) {
            $pass = GatePass::with('employee')->where('qr_token', $code)->first();
            if (! $pass) throw ValidationException::withMessages(['code' => 'Invalid gate pass.']);
            if ($pass->status === 'out') {
                $this->gatePassReturn($pass, $by);
                return ['kind' => 'gate_pass', 'action' => 'returned', 'message' => "{$pass->employee->full_name} returned", 'data' => $pass->fresh('employee')->toApiArray()];
            }
            $this->gatePassOut($pass, $by);
            return ['kind' => 'gate_pass', 'action' => 'out', 'message' => "{$pass->employee->full_name} exit recorded", 'data' => $pass->fresh('employee')->toApiArray()];
        }

        throw ValidationException::withMessages(['code' => 'Unrecognised QR code.']);
    }
}
