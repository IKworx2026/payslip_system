# Authentication & MFA

Admin-only access with password login, rate limiting, and TOTP multi-factor authentication.

## Files

| File | Role |
|------|------|
| `index.php` | Login form; starts MFA pending session |
| `mfa_setup.php` | First-time TOTP enrollment |
| `mfa_verify.php` | TOTP challenge for enabled accounts |
| `logout.php` | Clears session |
| `register.php` | Add another admin (requires logged-in admin) |
| `includes/auth.php` | Session helpers |
| `includes/LocalNoOpQrProvider.php` | Local QR provider for TwoFactorAuth |
| `includes/auth_layout_start.php` / `auth_layout_end.php` | Login/MFA page chrome |

## Login flow

1. User posts username + password on `index.php`.
2. Query: `users` where `username = ?` and `role = 'admin'`.
3. Password checked with `password_verify()` against bcrypt hash.
4. On success, pending MFA session keys are set (`pending_mfa_user_id`, etc.). Full admin session is **not** granted yet.
5. Redirect:
   - `mfa_enabled = 1` → `mfa_verify.php`
   - else → `mfa_setup.php`
6. After MFA success, `auth_complete_login()` sets `user_id`, `username`, `role`.

## Lockout

- Tracked in session: `login_attempts`, `block_time`.
- After **5** failed attempts, login is blocked for **15 minutes**.
- MFA failures use `mfa_attempts` similarly on the verify page.

## MFA

- Library: RobThree TwoFactorAuth, issuer label `IKWorx Payslip`.
- Secret stored in `users.mfa_secret`; flag `users.mfa_enabled`.
- Setup: generate secret → show code/QR → user confirms with a valid OTP → secret saved and MFA enabled.
- **Localhost only:** `mfa_setup.php` allows skipping MFA for development (`skip_mfa_local`).

## Helpers (`includes/auth.php`)

| Function | Purpose |
|----------|---------|
| `auth_is_admin()` | Session has admin role |
| `auth_require_admin()` | Redirect to `index.php` if not admin |
| `auth_has_pending_mfa()` / `auth_require_pending_mfa()` | Gate MFA pages |
| `auth_clear_pending_mfa()` | Unset pending MFA keys |
| `auth_complete_login($user)` | Promote to full session |
| `auth_send_login_alert($conn, $adminName)` | Email other admins on login |

## Register admin

`register.php` (admin-only):

- Creates `users` row with `role = 'admin'`, hashed password.
- New admin must complete MFA on first login.
- Audited as `create` / `user`.

## Related

- [Mail](mail.md) — login alert emails
- [Audit & history](audit.md) — login / MFA events
