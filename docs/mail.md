# Mail

Outbound email via PHPMailer SMTP: payslip PDFs, bulk send, and admin login alerts.

## Files

| File | Role |
|------|------|
| `includes/mailer.php` | Config, create client, send helpers |
| `test_mail.php` | In-app SMTP diagnostics (admin) |
| `test_smtp_cli.php` | CLI SMTP check |
| `includes/auth.php` | `auth_send_login_alert` |

## Configuration

`mailer_config()` in `includes/mailer.php` defines:

- SMTP host, username, password
- From address / from name
- Copy-to address (delivery copy; SMTP does not write Sent)
- Profiles: port **465** SMTPS first, then **587** STARTTLS fallback

Timezone set to `Africa/Johannesburg` when available.

> Keep real SMTP credentials out of public repositories. Rotate if this project is shared widely.

## Helpers

| Function | Purpose |
|----------|---------|
| `mailer_create($profile?)` | Configured `PHPMailer` instance |
| `mailer_send_with_fallback($configure)` | Try SSL then STARTTLS |
| `mailer_send_payslip($data, $pdfBinary, $filename)` | One payslip email with PDF attach |
| `payslip_send_email($conn, $payslipId)` | Load slip + employee, build PDF, send |
| `payslip_send_emails_bulk($conn, $payslipIds)` | Batch send with per-id results |

PDF bytes come from `build_payslip_pdf_binary` ([Export & PDF](export-and-pdf.md)).

## Login alerts

On successful admin login (after MFA), `auth_send_login_alert` emails all admin addresses that have a non-empty `email`. Failures are swallowed so login still succeeds.

## Diagnostics

- **`test_mail.php`** — UI under settings-style access for admins.
- **`test_smtp_cli.php`** — run from CLI against the same config.

Restrict or remove these on production if not needed.

## Related

- [Export & PDF](export-and-pdf.md)
- [Authentication & MFA](authentication.md)
- [Seed & testing](seed-and-testing.md)
