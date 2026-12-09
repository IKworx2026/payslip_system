# Audit & history

Records admin actions for accountability and displays a human-readable change history.

## Files

| File | Role |
|------|------|
| `includes/audit.php` | Write + format helpers |
| `history.php` | History / change feed UI |
| `migrations/001_features.sql` | Creates `audit_log` |

## Table `audit_log`

| Column | Purpose |
|--------|---------|
| `user_id`, `username` | Actor (falls back to pending MFA session on login events) |
| `action` | e.g. `create`, `update`, `deactivate`, `login`, `export`, arrangement actions |
| `entity_type`, `entity_id` | Target (`employee`, `payslip`, `user`, `auth`, arrangement, …) |
| `old_values`, `new_values` | JSON snapshots |
| `created_at` | Timestamp |

## Writing events

```php
log_audit($conn, 'update', 'employee', $employeeId, $oldRow, $newPartial);
```

- Encodes old/new as JSON (`JSON_UNESCAPED_UNICODE`).
- Silently no-ops if prepare fails (keeps business flow resilient).

Call sites include login/MFA, people CRUD, payslips, exports, arrangements, admin register.

## Formatting for UI

| Function | Purpose |
|----------|---------|
| `audit_decode_values` | JSON → array |
| `audit_summary($row)` | One-line human summary |
| `audit_detail_lines($row)` | Field-level change lines |
| `audit_field_label` / `audit_format_value` | Friendly labels / money formatting |
| `audit_person_name` / `audit_employee_label` | Resolve names |
| `audit_preload_names` | Batch-load names for a page of rows |
| `audit_action_badge_class` | Bootstrap badge class by action |

## History page

`history.php` lists recent audit rows with summaries and expandable detail. Linked from the topbar bell icon.

## Related

- [Authentication & MFA](authentication.md)
- [People](people.md)
- [Payslips](payslips.md)
