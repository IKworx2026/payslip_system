# Payment arrangements

Instalment plans that clear outstanding / overdue salary with a locked approval workflow and payment history.

## Files

| File | Role |
|------|------|
| `payment_arrangements.php` | List + stats + status filters |
| `payment_arrangement.php` | Create / edit draft, approve, cancel, record payment |
| `includes/payment_arrangements.php` | Domain logic (`pa_*` functions) |
| `migrations/005_payment_arrangements.sql` | Table DDL |
| `includes/schema.php` | Auto-creates tables locally |

## Tables

### `payment_arrangements`

- `employee_id`, `original_amount`, `instalment_type` (`fixed` \| `percentage`)
- `payment_percentage`, `instalment_amount`, `start_date`, `end_date`
- `outstanding_balance`
- `status`: `draft` → `approved` → `active` → `completed` (or `cancelled`)
- Audit fields: `created_by`, `approved_by`, `cancelled_by`, timestamps, `notes`, `cancel_reason`

### `payment_arrangement_payments`

- `arrangement_id`, optional `payslip_id`
- `payment_date`, `amount`, `balance_before`, `balance_after`, `notes`, `created_by`

## Lifecycle

```text
draft ──approve──► approved ──(start date / activate)──► active ──► completed
  │                   │                                    │
  └── edit allowed    └── cancel with reason ◄─────────────┘
```

- **Locked** statuses (`approved`, `active`, `completed`, `cancelled`): terms cannot be silently changed.
- Only **draft** can be updated via `pa_update_draft`.
- **Cancel** requires a reason (`pa_cancel`).
- `pa_activate_due($conn)` promotes approved plans whose start date has arrived (called from dashboard, people list, API, etc.).

## Plan calculation (`pa_calculate_plan`)

Inputs: original amount, type, percentage or fixed instalment, start date.

- Percentage → instalment = amount × pct / 100  
- Fixed → instalment must be &gt; 0 and ≤ original  
- Instalment count = ceil(original / instalment)  
- End date ≈ start + (count − 1) months  

## Recording a payment (`pa_apply_payment`)

1. Arrangement must be payable (`approved`/`active`, balance &gt; 0).
2. Amount capped at outstanding / next instalment rules as implemented.
3. Creates ledger row; updates `outstanding_balance`.
4. Calls `payslip_pay_overdue` to write a settlement payslip and clear open dues.
5. Marks arrangement `completed` when balance reaches ~0.

## Other helpers

| Function | Purpose |
|----------|---------|
| `pa_create` / `pa_get` / `pa_list` | CRUD / listing |
| `pa_get_active_for_employee` | Current plan for payslip UI |
| `pa_list_payments` / `pa_total_paid` | History |
| `pa_next_instalment_amount` | Suggested next payment |
| `pa_summary_stats` | Dashboard-style counts |
| `pa_outstanding_by_employee` | Aggregate outstanding |
| `pa_status_label` / `pa_status_badge_class` | UI badges |

## UI notes

- List filters: `open` (draft/approved/active), or specific status / `all`.
- Flash query flags: `created`, `approved`, `cancelled`, `paid`.
- Detail page handles approve, cancel, and instalment posting.

## Related

- [Overdue](overdue.md)
- [Payslips](payslips.md)
- [Schema & migrations](schema-and-migrations.md)
