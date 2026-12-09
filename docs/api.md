# API

Small JSON API used by authenticated admin UI (not a public REST surface).

## Endpoint: carried due / balances

**File:** `api/carried_due.php`  
**Method:** `GET`  
**Auth:** Admin session (`auth_require_admin`); redirects/blocks non-admins like other pages.

### Side effects

Calls `pa_activate_due($conn)` before reading so arrangement status is current.

### Query parameters

| Param | Required | Description |
|-------|----------|-------------|
| `employee_id` | Yes (for useful data) | SA ID / employee key |
| `as_of` | No | `YYYY-MM-DD` (default today); invalid dates fall back to today |

### Response (`Content-Type: application/json`)

When `employee_id` is empty:

```json
{
  "ok": false,
  "salary_due": 0,
  "overdue_bf": 0,
  "month_remaining": 0
}
```

When found:

```json
{
  "ok": true,
  "salary_due": 1900.0,
  "overdue_bf": 1900.0,
  "monthly": 3800.0,
  "month_paid": 1900.0,
  "month_remaining": 1900.0,
  "year_month": "2026-11",
  "month_label": "Nov 2026",
  "paid": 1900.0,
  "remaining": 1900.0,
  "arrangement": {
    "id": 1,
    "status": "active",
    "original_amount": 1900.0,
    "instalment_amount": 950.0,
    "payment_percentage": null,
    "outstanding_balance": 950.0
  }
}
```

- `salary_due` / `overdue_bf` — open carried overdue (`payslip_get_carried_due`).
- `monthly` / `month_paid` / `month_remaining` — from `payslip_period_balances`.
- `paid` / `remaining` — back-compat aliases for month paid / remaining.
- `arrangement` — null or summary from `pa_get_active_for_employee`.

### Consumers

Primarily `full_payslip.php` (and related forms) to prefill overdue BF and show month remaining while drafting a slip.

## Related

- [Payslips](payslips.md)
- [Overdue](overdue.md)
- [Payment arrangements](payment-arrangements.md)
