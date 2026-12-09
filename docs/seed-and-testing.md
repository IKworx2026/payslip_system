# Seed & testing

Local helpers for demo data and mail connectivity checks.

## Seed dummy data

**File:** `seed_dummy_data.php`

### Access

- Preferred: **CLI**
- Browser: **localhost only** (`127.0.0.1` / `::1`); otherwise HTTP 403

### Modes

```bash
php seed_dummy_data.php            # current month (default)
php seed_dummy_data.php month      # same as default
php seed_dummy_data.php year       # full current calendar year
php seed_dummy_data.php 2025       # full calendar year 2025
```

### What it does

- Ensures a demo admin: username `admin`, password `admin123`, email `admin@demo.local`
- Uses default monthly salary R3 800
- **Month mode:** clears payslips; most people unpaid this month; some carry open overdue (half-pay shortfall) from last month
- **Year mode:** simulates Jan–Dec with half-pays and overdue catch-ups via arrangements

Do **not** run against production data. Change the demo password after first login.

## Mail diagnostics

| Script | Use |
|--------|-----|
| `test_mail.php` | Admin UI to verify SMTP / send a test |
| `test_smtp_cli.php` | CLI SMTP probe using `mailer_config()` |

See [Mail](mail.md).

## Other debug scripts

| File | Note |
|------|------|
| `_auth_debug.php` | Auth debugging — remove or block on live |
| `full_payslip_backup.php` | Legacy/backup page — not primary UI |
| `view_payslip original.php` | Legacy copy — prefer `view_payslip.php` |

## Related

- [Authentication & MFA](authentication.md)
- [Mail](mail.md)
- [Schema & migrations](schema-and-migrations.md)
