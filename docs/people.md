# People (Employees & Interns)

Manage active workforce records used by payroll. People are split by `employment_type`: `employee` or `intern`.

## Files

| File | Role |
|------|------|
| `employees.php` | Employee list (`$peopleType = 'employee'`) |
| `interns.php` | Intern list (`$peopleType = 'intern'`) |
| `includes/people_list.php` | Shared list UI + deactivate / bulk delete |
| `add_employee.php` | Create / edit person (`?type=employee` or `intern`) |
| `includes/validation.php` | Field rules (SA ID, phone, salary) |
| `includes/payslip_helpers.php` | `employee_type_normalize()`, `employee_type_labels()` |

## Data model (`employees`)

| Column | Notes |
|--------|--------|
| `user_id` | Primary key (auto-increment) |
| `employee_id` | Unique 13-digit SA ID number |
| `first_name`, `last_name` | Required |
| `position`, `address`, `contact_no`, `email` | Optional contact fields |
| `monthly_salary` | Source of truth for entitlement (default R3 800) |
| `annual_salary` | Legacy; kept in sync (`monthly × 12`) |
| `employment_type` | `employee` \| `intern` |
| `is_active` | Soft delete / deactivate flag |

## List behaviour

- Shared by `employees.php` / `interns.php` via `people_list.php`.
- Shows month remaining / paid balances relative to latest payslip period.
- Actions: edit, deactivate, reactivate (where supported), bulk delete with confirmation.
- Calls `pa_activate_due()` so due arrangements activate when viewing people.

## Add / edit

`add_employee.php`:

- Creates or updates an `employees` row for the selected type.
- Validation via `validation_employee_fields()`:
  - Employee ID: exactly **13 digits**
  - Names required
  - Email format if provided
  - SA phone (`0XXXXXXXXX` or `+27…`) if provided
  - Monthly salary between **R500** and **R1 000 000**
- Phone normalized with `validation_normalize_sa_phone()` (e.g. `27…` → `0…`).
- Changes audited (`create` / `update` / `deactivate` on entity `employee`).

## Labels helper

```php
employee_type_labels('intern');
// singular, plural, list_page, add_label
```

Used so the same forms say “Intern” vs “Employee” correctly.

## Related

- [Payslips](payslips.md) — salary entitlement from `monthly_salary`
- [Dashboard](dashboard.md) — employee vs intern counts
- [Audit & history](audit.md)
