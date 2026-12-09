# Payslips

Create and store monthly payslips (single or bulk). Core math and persistence live in `includes/payslip_helpers.php`.

## Files

| File | Role |
|------|------|
| `full_payslip.php` | Single payslip create / edit UI |
| `bulk_payslip.php` | Same amounts for many people |
| `includes/payslip_helpers.php` | Compute, insert, balances, work-time defaults |
| `api/carried_due.php` | Live balances for the create form (see [API](api.md)) |

Related: [Overdue](overdue.md), [Export & PDF](export-and-pdf.md), [Mail](mail.md).

## Payslip fields (`payslips`)

**Earnings / balances**

- `gross_salary`, `overtime`, `travel_allowance`
- `overdue_bf` — overdue brought forward into this slip
- `salary_due` — closing amount still owed after this slip
- `net_salary`, `total_deductions`
- `payment_status` — `paid` \| `overdue` (from `salary_due`)

**Deductions**

- `medical_aid`, `paye`, `uif`, `advance_salary`, `other_deductions`

**Work time** (defaults applied if omitted)

| Field | Default |
|-------|---------|
| `standard_working_days` | 21 |
| `standard_working_hours` | 9 |
| `hours_worked` | 9 |
| `overtime_hours` | 0 |
| `overtime_holiday_hours` | 0 |
| `night_shifts` | 0 |
| `leave_days` | 1 |

## Calculation (`payslip_compute`)

```text
salary_paid = gross + overtime + travel + overdue_bf − salary_due
total_deductions = medical + paye + uif + advance + other
net_salary = salary_paid − total_deductions
payment_status = salary_due > 0 ? overdue : paid
```

Half-pay example: gross 3800, `salary_due` 1900 → paid 1900, status overdue.

Shortfall helper: `payslip_shortfall_from_payment($gross, $ot, $travel, $amountPaid)` sets `salary_due` for underpayment.

## Month entitlement

- Monthly salary comes from `employees.monthly_salary` (`payslip_employee_monthly_salary`).
- **Month paid** uses `payslip_sql_monthly_salary_paid_expr`:  
  `GREATEST(0, gross + OT + travel − salary_due)`  
  Overdue-only slips (gross/OT/travel = 0) contribute **0** to month remaining.
- `payslip_period_balances($conn, $employeeId, $asOfDate)` returns monthly, month_paid, month_remaining, labels.

## Insert (`payslip_insert`)

- Validates / resolves work-time via `payslip_resolve_work_time`.
- Computes net and status.
- Can settle prior open overdue when creating a normal slip with catch-up logic.
- Returns `{ ok, payslip_id, … }` or `{ ok: false, error }`.
- Duplicate check: `payslip_exists_for_period` for same employee + period (UI may warn).

## Single create UI (`full_payslip.php`)

1. Select person and pay period.
2. Form loads carried due / month remaining from `api/carried_due.php`.
3. Admin enters amounts; save inserts/updates and audits.
4. Optional email / PDF after save (via mailer / PDF helpers).

## Bulk (`bulk_payslip.php`)

1. Choose people type (employee/intern).
2. Select multiple IDs; shared gross/deductions/work-time/period.
3. Loop inserts; collect per-person warnings (e.g. already exists).
4. Optional bulk email via `payslip_send_emails_bulk`.

## Key helpers

| Function | Purpose |
|----------|---------|
| `payslip_work_time_defaults()` / `payslip_resolve_work_time()` | Defaults |
| `payslip_payment_status()` | paid vs overdue |
| `payslip_sql_salary_paid_expr()` | Cash paid on slip (incl. overdue catch-up) |
| `payslip_sql_monthly_salary_paid_expr()` | Counts toward month pool |
| `payslip_is_overdue_payment()` | Detect settlement-only rows |
| `payslip_export_name_slug()` | Filename-safe name for exports |

## Related

- [Overdue](overdue.md)
- [Payment arrangements](payment-arrangements.md)
- [Export & PDF](export-and-pdf.md)
