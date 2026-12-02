<?php

namespace App\Contracts;

use App\Models\Employee;

/**
 * Anything that goes through the central approval engine (PRD §20).
 */
interface Approvable
{
    /** Module key matching approval_workflows.module */
    public function approvalModule(): string;

    /** Value compared against approval_workflows.min_value (days, amount ...). */
    public function approvalValue(): float;

    /** Employee who raised the request (used for reporting-manager routing). */
    public function approvalRequester(): ?Employee;

    /** Short title for approval lists, e.g. "Leave Request". */
    public function approvalTitle(): string;

    /** One-line detail, e.g. "28 Apr - 30 Apr (3 days)". */
    public function approvalSubtitle(): string;

    /** Called once when the last level approves, or any level rejects. */
    public function onApprovalCompleted(string $status, ?string $remarks = null): void;
}
