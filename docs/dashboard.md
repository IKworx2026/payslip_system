# Dashboard

Landing page after login. Summarises payroll for the latest period in the data.

## Files

| File | Role |
|------|------|
| `dashboard.php` | Stats UI |
| `includes/payslip_helpers.php` | Overdue list, monthly paid expressions |
| `includes/payment_arrangements.php` | `pa_activate_due()` on load |

## Behaviour

1. Require admin (`auth_require_admin`).
2. Run `pa_activate_due($conn)` so approved arrangements become active when due.
3. Resolve **latest pay period** from `MAX(payslips.pay_period)` (fallback: today).
4. Compute stats for that month’s date range.

## Metrics

| Stat | Source |
|------|--------|
| Payslips this month | Count of slips in month range |
| Net this month | Sum of `net_salary` |
| Overdue count / unpaid due | `payslip_list_open_overdue` |
| Employee / intern counts | Active rows by `employment_type` |
| Month pool | Sum of active people’s monthly salaries |
| Month remaining | Pool − sum of monthly salary paid expression for the month |

## Panels

- **Salary balances** — up to 8 active people with month paid %, sorted by remaining.
- **Overdue list** — top open overdue rows with links into payroll tools.
- Navigation into create payslip, arrangements, export, etc. via sidebar.

## Cache

Sends no-cache headers so figures refresh on every visit.

## Related

- [Payslips](payslips.md)
- [Overdue](overdue.md)
- [Payment arrangements](payment-arrangements.md)
