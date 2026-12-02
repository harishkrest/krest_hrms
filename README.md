# Krest HRMS – Web Admin Panel + Mobile API

Laravel 12 · Bootstrap 5 Blade layouts · Sanctum token API for the Android and iOS apps.

## Setup

```bash
composer install
cp .env.example .env          # set DB_* (MySQL 8 / MariaDB 10.6+)
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve --host=0.0.0.0 --port=8000
```

Scheduler: add `* * * * * php /path/artisan schedule:run` to cron (device sync every minute,
auto check-out, subscription expiry).

> v2 feature guide: see `../V2-UPDATE.md`.

### Demo logins (password `password`)

Company **KR100001 – Krest Technologies** (Business plan, 500 employees):

| Login | Role | Use |
|---|---|---|
| admin@krest.local | Super Admin | Web + app (all menus) |
| hr@krest.local | HR Manager (Priya Mehta) | Web + app manager tab |
| manager@krest.local | Reporting Manager (Neha Kapoor) | Web approvals + app manager tab |
| rahul@krest.local / `EMP001` / `9876500002` | Employee | App |
| security@krest.local | Security Guard | Web gate screens + app security tab |

Company **KR100002 – Sunrise Retail** (Starter trial, 25 employees): `admin@sunrise.local`.
Platform owner (Company ID blank): `owner@krest.cloud`.

## What's included (PRD phases 1–5)

| Area | Where |
|---|---|
| Company, branches with GPS geofence, departments, holidays | Configuration menus, `MasterController` subclasses |
| Grade engine – salary band, default structure, policies | `GradeController`, `grades` table |
| Designations linked to grade & department | `DesignationController` |
| Employee master – personal, employment, statutory (PAN/Aadhaar/bank encrypted), documents with versions, movement history | `EmployeeController`, `employees/*` views |
| Effective-dated salary (never overwritten), grade-band validation | `employee_salaries`, `EmployeeController@storeSalary` |
| Salary components + formula structures (`BASIC * 40 / 100`, `MIN()`, balancing figure) | `SalaryStructureController`, `Services/FormulaEvaluator` (no `eval`) |
| Statutory PF / ESI / PT as effective-dated JSON rules | `StatutoryRuleController`, `PayrollService::statutory()` |
| Payroll wizard: Select Month → Review (LOP, adjustments, hold, exceptions) → Process & lock, payslip, salary register, bank CSV | `PayrollController`, `PayrollService` |
| Attendance: mobile GPS + geofence + selfie + mock-location block, late/early/OT, night shift, auto check-out, manual entry with audit, regularisation | `AttendanceService`, `GeoFenceService`, `AttendanceController` |
| Leave: types & policies, accrual, carry forward, sandwich, half-day, balance validation, team calendar, adjustments | `LeaveService`, `LeaveApplicationController` |
| Central approval engine – levels per module, role / reporting manager / host, min-value conditions, bulk approve | `ApprovalService`, `approval_workflows` |
| Gate: walk-in & pre-registered visitors with QR, host accept/reject, employee gate pass, material pass (returnable), evacuation list | `GateService`, `VisitController`, `GatePassController`, `MaterialPassController` |
| Reports with CSV export, audit log, users/roles, device sign-out | `ReportController`, `UserController` |

Roles → modules map lives in `config/hrms.php`.

> **Statutory values are illustrative.** Review PF/ESI/PT rules (Configuration → Statutory Rules) with a payroll/compliance professional before production payroll.

## Mobile API (v1)

Base `{APP_URL}/api/v1`, header `Authorization: Bearer <token>`, `Accept: application/json`.
Every success response: `{ "success": true, "message": "...", "data": ... }`. Validation errors: HTTP 422 `{ "message", "errors": {field: [..]} }`.

| Method | Path | Purpose |
|---|---|---|
| POST | /auth/login | `login` (email / mobile / employee code), `password`, `device_id`, `platform`, `device_name`, `app_version`, `push_token` → `{token, user}` |
| GET | /auth/me · POST /auth/logout · POST /auth/push-token · POST /auth/change-password | session |
| GET | /home | dashboard: employee, today's punch, leave balances, holidays, announcements, counts |
| GET | /attendance/geofence?latitude=&longitude= | permitted fences + current distance |
| POST | /attendance/check-in · /attendance/check-out | multipart: `latitude`, `longitude`, `accuracy`, `is_mock`, `selfie` (image), `device_info` |
| GET | /attendance?month=YYYY-MM | history + counts |
| POST | /attendance/regularize | `date`, `type` (missing_in/missing_out/both), `check_in_time`, `check_out_time` (HH:mm), `reason` |
| GET | /leave/types · /leave/applications | balances / history |
| POST | /leave/applications · /leave/applications/{id}/cancel | apply / cancel |
| GET | /payslips · /payslips/{id} | locked payroll only |
| GET/POST | /gate-passes · /gate-passes/types · /gate-passes/{id}/cancel | employee gate pass |
| GET/POST | /visitors · /visitors/invite | host's visitors / pre-register (QR) |
| GET | /employees/lookup?q= | host search |
| GET | /manager/team | team overview (counts + members) |
| GET | /approvals/pending · POST /approvals/{id}/approve · /approvals/{id}/reject | approvals (`remarks`) |
| GET | /security/dashboard · /security/visits?tab=inside\|expected\|pending\|history | security |
| POST | /security/visits · /security/visits/{id}/check-in · /check-out | walk-in registration |
| POST | /security/scan | `code` – `VS-…` visitor pass or `GP-…` gate pass (toggles in/out) |
| GET/POST | /security/gate-passes?status= · /security/gate-passes/{id}/out · /return | gate pass verification |

### v2 additions to the API
- `POST /auth/login` now requires `company_id`; the user payload has `company {id,name,logo_url}` and
  `features {attendance_mode, leave, payroll, gate}`.
- `GET /attendance/geofence` returns `mode, qr_required, geofence_on_checkout, selfie_mode, gps_max_accuracy_m`.
- `POST /attendance/check-in|check-out` accepts `qr_code` (required in QR mode).
- `POST /leave/applications` accepts `half_day_session` = `first|second`; `/leave/types` returns `half_sessions`, limits.
- All authenticated routes: `tenant`, `subscribed` (402 when expired), `module:*` (403 when not in plan).
- Device endpoints (no auth, machine serial + company check): `/iclock/cdata`, `/iclock/getrequest`, `/iclock/devicecmd`.
- Kiosk: `GET /kiosk/{token}` (page) and `/kiosk/{token}/code` (current QR, JSON).

## Next phases (from the PRD, not in this drop)
Recruitment & onboarding, loans/advances, reimbursements & travel, performance/appraisal, LMS, assets, helpdesk, push delivery (FCM/APNs – hook in `NotificationService::send`), AI assistant.
