# Overdue

Tracks salary still owed **to** the employee (`salary_due` &gt; 0) and settlement via catch-up slips / payment arrangements.

## Files

| File | Role |
|------|------|
| `pay_overdue.php` | UI listing open overdue balances |
| `includes/payslip_helpers.php` | Carried due, list, settle, pay overdue |
| `includes/payslip_pdf.php` | Overdue settlement PDF layout |
| `payment_arrangements.php` | Primary way to settle via instalments |

## Concepts

| Term | Meaning |
|------|---------|
| **Open overdue** | Sum of `salary_due` on slips where `salary_due > 0` for that person |
| **`overdue_bf`** | Brought-forward open amount recorded on a new slip |
| **`salary_due`** | Closing outstanding after this slip |
| **Overdue payment slip** | Row with `gross = 0` and `overdue_bf > 0` (`payslip_is_overdue_payment`) |

Examples from helpers:

- Half-pay: `bf=0`, `due=1900`, `gross=3800` → paid 1900, status overdue  
- Catch-up: `bf=1900`, `due=0`, `gross=0` → paid 1900 via arrangement instalment  

**Month left** ignores overdue catch-ups; overdue is tracked separately.

## Helpers

| Function | Purpose |
|----------|---------|
| `payslip_get_carried_due($conn, $employeeId)` | Sum open `salary_due` |
| `payslip_list_open_overdue($conn)` | Active people with open balances (sorted by amount) |
| `payslip_settle_open_overdue(...)` | Zero prior open dues (mark paid); used by settlement flow |
| `payslip_pay_overdue($conn, $employeeId, $amount, $payDate)` | Create settlement slip + clear prior shortfalls |

### `payslip_pay_overdue` behaviour

1. Reject if no open overdue or amount invalid / too large.
2. Insert slip: gross/OT/travel = 0, `overdue_bf` = open before, `salary_due` = remainder, `net_salary` = amount paid.
3. Settle older open rows (`payslip_id` before the new one).
4. Return paid / remaining / month balances.

Intended to be driven by **payment arrangements** (`pa_apply_payment` → `payslip_pay_overdue`), not ad-hoc UI payments.

## UI (`pay_overdue.php`)

- Lists open overdue from `payslip_list_open_overdue`.
- Links into arrangements / person context for settlement.
- Does not replace the arrangement workflow for structured instalments.

## Related

- [Payslips](payslips.md) — how shortfalls are stored
- [Payment arrangements](payment-arrangements.md) — instalment settlement
- [Export & PDF](export-and-pdf.md) — overdue settlement documents
