# Layout & UI

Shared chrome for authenticated pages and auth screens.

## Files

| File | Role |
|------|------|
| `includes/layout_start.php` | App shell opener (sidebar + topbar) |
| `includes/layout_end.php` | Closes shell; sidebar JS |
| `includes/nav.php` | Back-compat wrapper → `layout_start.php` |
| `includes/auth_layout_start.php` | Login / MFA split layout |
| `includes/auth_layout_end.php` | Closes auth layout |
| `assets/css/app.css` | Soft UI styles for shell, stats, forms |
| `assets/img/logo.jpg` | Optional brand asset |
| `logo.jpg` / `logo1.png` | PDF / brand images at project root |

## App shell

Before including `layout_start.php`, pages may set:

| Variable | Effect |
|----------|--------|
| `$pageTitle` | Browser title + default H1 |
| `$pageEyebrow` | Small label above title |
| `$hidePageTitle` | Skip auto heading (custom hero) |
| `$navPeopleType` | Highlight Employees vs Interns when on add form |

Shell includes:

- Brand link to dashboard (“PAYSLIP · IKWorx HR”)
- Nav: Dashboard, Employees, Interns, Create Payslip, Bulk Payslips, Overdue, Arrangements, Export Payslips
- Account: Sign out
- Topbar: menu toggle, history (`history.php`), settings/register (`register.php`), user chip

CDN: Bootstrap 5.3 + Bootstrap Icons. Local CSS cache-busted with `filemtime`.

## Auth layout

Used by `index.php`, MFA pages:

- Optional `$authTitle`, `$authSub`, `$authArtTitle`, `$authArtSub` for marketing copy beside the form.

## Conventions

- Prefer Bootstrap utility classes + `app.css` components (`stat-grid`, `stat-card`, tables).
- Keep new feature pages behind `auth_require_admin()` and the same shell for consistency.
- Mobile: sidebar overlay + `toggleSidebar` in `layout_end.php`.

## Related

- [Dashboard](dashboard.md)
- [Authentication & MFA](authentication.md)
