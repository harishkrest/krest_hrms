<?php

namespace App\Services;

use App\Contracts\Approvable;
use App\Models\Approval;
use App\Models\ApprovalWorkflow;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Central approval engine (PRD §20). Modules never implement approvals
 * themselves - they implement App\Contracts\Approvable and call start().
 *
 * Levels come from approval_workflows. A level whose min_value is higher
 * than the request's value (days, amount) is skipped. With no levels
 * configured, the request is auto-approved.
 */
class ApprovalService
{
    public function __construct(private NotificationService $notify) {}

    public function start(Approvable&Model $item, int $companyId): void
    {
        $this->openNextLevel($item, $companyId, 0);
    }

    public function act(Approval $approval, User $user, string $decision, ?string $remarks = null): void
    {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new \InvalidArgumentException('Decision must be approved or rejected.');
        }
        if (! $this->canAct($approval, $user)) {
            throw new AuthorizationException('You cannot act on this approval.');
        }

        DB::transaction(function () use ($approval, $user, $decision, $remarks) {
            $approval->update([
                'status' => $decision, 'remarks' => $remarks, 'acted_by' => $user->id, 'acted_at' => now(),
            ]);

            /** @var Approvable&Model $item */
            $item = $approval->approvable;
            $companyId = $this->companyIdOf($item);

            if ($decision === 'rejected') {
                $item->onApprovalCompleted('rejected', $remarks);
                $this->notifyRequester($item, 'rejected', $remarks);
                return;
            }
            $this->openNextLevel($item, $companyId, $approval->level);
        });
    }

    public function canAct(Approval $approval, User $user): bool
    {
        if ($approval->status !== 'pending') return false;
        if ($user->isSuperAdmin()) return true;
        if ((int) $approval->approver_user_id == (int) $user->id) return true;
        return $approval->approver_role !== null && $approval->approver_role === $user->role;
    }

    /** Cancels outstanding approvals, e.g. when an employee withdraws a request. */
    public function cancel(Approvable&Model $item): void
    {
        $item->approvals()->where('status', 'pending')->update(['status' => 'skipped', 'acted_at' => now()]);
    }

    private function openNextLevel(Approvable&Model $item, int $companyId, int $afterLevel): void
    {
        $base = ApprovalWorkflow::where('company_id', $companyId)
            ->where('module', $item->approvalModule())
            ->where('is_active', true);

        // Leave: a leave type may have its own approval chain; otherwise the generic leave chain applies.
        $leaveTypeId = $item instanceof \App\Models\LeaveApplication ? $item->leave_type_id : null;
        $scoped = $leaveTypeId && (clone $base)->where('leave_type_id', $leaveTypeId)->exists();
        $base->when($scoped, fn ($q) => $q->where('leave_type_id', $leaveTypeId), fn ($q) => $q->whereNull('leave_type_id'));

        $levels = $base->where('level', '>', $afterLevel)
            ->orderBy('level')
            ->get()
            ->filter(fn ($w) => $w->min_value === null || $item->approvalValue() >= $w->min_value);

        $next = $levels->first();
        if (! $next) {
            $item->onApprovalCompleted('approved');
            $this->notifyRequester($item, 'approved');
            return;
        }

        [$userId, $role] = $this->resolveApprover($item, $next);

        // Requester can't approve their own request: skip to the following level.
        $requesterUserId = $item->approvalRequester()?->user_id;
        if ($userId && (int) $userId === (int) $requesterUserId && ! ($item instanceof Visit)) {
            $this->openNextLevel($item, $companyId, $next->level);
            return;
        }

        $approval = $item->approvals()->create([
            'module' => $item->approvalModule(),
            'level' => $next->level,
            'approver_user_id' => $userId,
            'approver_role' => $role,
            'status' => 'pending',
        ]);

        $title = 'Approval needed: '.$item->approvalTitle();
        if ($userId) {
            $this->notify->send(User::find($userId), $title, $item->approvalSubtitle(), 'approval', ['approval_id' => $approval->id]);
        } elseif ($role) {
            $this->notify->sendToRole($role, $title, $item->approvalSubtitle(), 'approval', ['approval_id' => $approval->id]);
        }
    }

    /** @return array{0: ?int, 1: ?string} [approver_user_id, approver_role] */
    private function resolveApprover(Approvable $item, ApprovalWorkflow $w): array
    {
        $requester = $item->approvalRequester();

        return match ($w->approver_type) {
            'reporting_manager' => ($uid = $requester?->manager?->user_id) ? [$uid, null] : [null, 'hr_manager'],
            'host_employee'     => ($uid = $requester?->user_id) ? [$uid, null] : [null, 'hr_manager'],
            'role'              => [null, $w->approver_role ?: 'hr_manager'],
            default             => [null, 'hr_manager'],
        };
    }

    private function companyIdOf(Model $item): int
    {
        if (! empty($item->company_id)) {
            return (int) $item->company_id;
        }
        if ($item instanceof Approvable && $item->approvalRequester()) {
            return $item->approvalRequester()->company_id;
        }
        return \App\Models\Company::current()->id;
    }

    private function notifyRequester(Approvable $item, string $status, ?string $remarks = null): void
    {
        if ($item instanceof Visit) {
            // Security desk sees the host's decision on its screen; nothing to push to the host.
            return;
        }
        $user = $item->approvalRequester()?->user;
        $this->notify->send($user, $item->approvalTitle().' '.$status, $remarks ?: $item->approvalSubtitle(), 'approval_result');
    }
}
