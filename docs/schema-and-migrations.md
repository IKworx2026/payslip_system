# Schema & migrations

Database bootstrap, additive upgrades, and SQL migration files.

## Files

| File | Role |
|------|------|
| `config.php` | Connects to MySQL and calls `schema_ensure()` |
| `includes/schema.php` | Safe per-request upgrades |
| `intern_management.sql` | Base dump / reference schema |
| `migrations/*.sql` | Ordered migrations for hosts without auto-upgrade |
| `migrations/README.md` | Short migration instructions |

## Default connection

Local XAMPP defaults in `config.php`:

- Host `127.0.0.1`, user `root`, empty password
- Database `intern_management`
- Charset `utf8mb4`

## Core tables

- `users` — admins (+ MFA columns)
- `employees` — people + salary + employment type
- `payslips` — payroll rows
- `audit_log` — change history
- `payment_arrangements` / `payment_arrangement_payments` — instalment plans

See root README and module docs for column-level behaviour.

## Auto-upgrade (`schema_ensure`)

Runs once per request (static flag). Adds missing pieces if absent:

- `employees.annual_salary`, `monthly_salary` (+ backfill / sync)
- `payslips.overdue_bf`, `other_deductions`
- Work-time columns on `payslips`
- `employees.employment_type` (+ infer from position containing “intern”)
- Payment arrangement tables via `schema_ensure_payment_arrangements`

Safe to leave enabled locally; production hosts may prefer explicit migrations.

## Migration order

| File | Contents |
|------|----------|
| `001_features.sql` | MFA, `is_active`, `payment_status`, `audit_log` |
| `002_other_deductions.sql` | `other_deductions` |
| `003_work_time_fields.sql` | Working days/hours, OT, leave, etc. |
| `004_employment_type.sql` | `employment_type` |
| `005_payment_arrangements.sql` | Arrangement tables (+ FK on payments) |

If a column already exists, skip that `ALTER` and continue.

## Related

- [Payslips](payslips.md)
- [Payment arrangements](payment-arrangements.md)
- [People](people.md)
