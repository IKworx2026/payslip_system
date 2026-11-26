# Database migration

1. Start MySQL in XAMPP.
2. Open phpMyAdmin (or mysql CLI) and select your payslip database
   (e.g. `ikwortgw_intern_management_db` or `intern_management`).
3. Run the contents of `001_features.sql`, then `002_other_deductions.sql` if needed.

`001_features.sql` adds:
- `users.mfa_secret`, `users.mfa_enabled`
- `employees.is_active`
- `payslips.payment_status`
- `audit_log` table

`002_other_deductions.sql` adds:
- `payslips.other_deductions` (default 0.00)

Local XAMPP also auto-adds `other_deductions` via `includes/schema.php` on the next page load.

`005_payment_arrangements.sql` adds:
- `payment_arrangements` (instalment plans for outstanding salary)
- `payment_arrangement_payments` (payment history / balance carry-forward)

Local XAMPP also auto-creates these tables via `includes/schema.php` on the next page load.

If a column already exists, skip that `ALTER` line and continue.
