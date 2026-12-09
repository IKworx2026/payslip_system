# Export & PDF

Preview payslips in the browser, download PDF (Dompdf), or export Excel (PhpSpreadsheet).

## Files

| File | Role |
|------|------|
| `view_payslip.php` | Browse / filter payslips; launch preview & export |
| `preview_payslip.php` | On-screen document preview |
| `export_payslips.php` | PDF or XLSX download |
| `includes/payslip_pdf.php` | HTML layout + Dompdf stream helpers |

## Views

Export supports `view`:

- `monthly` — normal salary slips (excludes overdue settlement rows)
- `overdue` — settlement-only rows (`payslip_is_overdue_payment`)

## Query parameters (`export_payslips.php`)

| Param | Meaning |
|-------|---------|
| `employee_id` | One person (required unless `all=1`) |
| `all=1` | All matching people |
| `month` | `YYYY-MM` filter on `pay_period` |
| `format` | `xlsx` (default) or `pdf` |
| `view` | `monthly` or `overdue` |

Admin session required. Exports are audited (`action = export`).

## PDF (`includes/payslip_pdf.php`)

- Layout mirrors the IKWorx employee payslip template (company header, logo from `logo.jpg`, earnings, deductions, work time).
- Separate HTML for overdue settlements: `generate_overdue_settlement_html`.
- Regular slips: `generate_payslip_html`.

| Function | Purpose |
|----------|---------|
| `build_payslip_dompdf($data)` | Dompdf instance |
| `build_payslip_pdf_binary($data)` | Raw PDF bytes (for email attach) |
| `stream_payslip_pdf($data, $attachment)` | Single download/inline |
| `stream_multi_payslip_pdf($rows, $filename)` | Combined multi-page PDF |
| `payslip_pdf_filename($data)` | Suggested filename |

Logo is embedded as a base64 data URI when `logo.jpg` is readable.

## Excel

- Headers differ for monthly vs overdue views.
- Columns include name, ID, position, type, period, amounts, outstanding (monthly), generated_at.
- Filename includes stamp `Ymd_His` and view/month when exporting many.

## Preview

`preview_payslip.php` renders the same document model for screen review before download/email.

## Related

- [Payslips](payslips.md)
- [Mail](mail.md) — PDF attachment via `build_payslip_pdf_binary`
- [Overdue](overdue.md)
