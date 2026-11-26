<?php
/**
 * App shell opener — static sidebar, scrolling main pane.
 * Optional vars before include:
 *   $pageTitle (string)  — browser + page heading
 *   $pageEyebrow (string)— small uppercase label above title
 *   $hidePageTitle (bool)— skip auto heading (page builds its own)
 */
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$pageTitle = $pageTitle ?? 'IKWorx';
$pageEyebrow = $pageEyebrow ?? 'Welcome back';
$hidePageTitle = !empty($hidePageTitle);
$navPeopleType = strtolower(trim((string) ($navPeopleType ?? $_GET['type'] ?? '')));
if ($navPeopleType !== 'employee' && $navPeopleType !== 'intern') {
    $navPeopleType = null;
}
$username = (string) ($_SESSION['username'] ?? 'Admin');
$initials = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $username) ?: 'A', 0, 2));

function app_nav_active(string $file, string $current): string
{
    return $file === $current ? ' active' : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= htmlspecialchars($pageTitle) ?> · IKWorx</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link rel="stylesheet" href="assets/css/app.css?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>" />
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar(false)"></div>
<div class="app-shell">
  <aside class="sidebar" id="appSidebar">
    <a class="brand" href="dashboard.php">
      <div class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M4 8h16M4 12h10M4 16h14" stroke-linecap="round"/>
          <rect x="3" y="5" width="18" height="14" rx="3"/>
        </svg>
      </div>
      <div class="brand-text">PAYSLIP<span>IKWorx HR</span></div>
    </a>


    <ul class="nav-list">
      <li>
        <a class="<?= app_nav_active('dashboard.php', $currentPage) ?>" href="dashboard.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9.5z"/></svg>
          Dashboard
        </a>
      </li>
      <li>
        <a class="<?= ($currentPage === 'employees.php' || ($currentPage === 'add_employee.php' && $navPeopleType !== 'intern')) ? ' active' : '' ?>" href="employees.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          Employees
        </a>
      </li>
      <li>
        <a class="<?= ($currentPage === 'interns.php' || ($currentPage === 'add_employee.php' && $navPeopleType === 'intern')) ? ' active' : '' ?>" href="interns.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          Interns
        </a>
      </li>
      <li>
        <a class="<?= app_nav_active('full_payslip.php', $currentPage) ?>" href="full_payslip.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
          Create Payslip
        </a>
      </li>
      <li>
        <a class="<?= app_nav_active('bulk_payslip.php', $currentPage) ?>" href="bulk_payslip.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M9 14l2 2 4-4"/></svg>
          Bulk Payslips
        </a>
      </li>
      <li>
        <a class="<?= app_nav_active('pay_overdue.php', $currentPage) ?>" href="pay_overdue.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h2"/></svg>
          Pay Overdue
        </a>
      </li>
      <li>
        <a class="<?= in_array($currentPage, ['payment_arrangements.php', 'payment_arrangement.php'], true) ? ' active' : '' ?>" href="payment_arrangements.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 7h12M8 12h12M8 17h8"/><path d="M4 7h.01M4 12h.01M4 17h.01"/></svg>
          Arrangements
        </a>
      </li>
      <li>
        <a class="<?= app_nav_active('view_payslip.php', $currentPage) ?>" href="view_payslip.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
          Export Payslips
        </a>
      </li>
     
    </ul>

    <div class="nav-section-label" style="margin-top:20px">Account</div>
    <ul class="nav-list">
  
      <li>
        <a href="logout.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
          Sign Out
        </a>
      </li>
    </ul>

  
  </aside>

  <div class="app-main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="menu-toggle" onclick="toggleSidebar(true)" aria-label="Open menu">
          <i class="bi bi-list" style="font-size:1.25rem"></i>
        </button>
      </div>
      <div class="topbar-actions">
        <a class="icon-btn" href="history.php" title="History" aria-label="History">
          <i class="bi bi-bell"></i>
        </a>
        <a class="icon-btn" href="register.php" title="Settings" aria-label="Settings">
          <i class="bi bi-gear"></i>
        </a>
        <div class="user-chip">
          <div class="user-avatar"><?= htmlspecialchars($initials) ?></div>
          <span><?= htmlspecialchars($username) ?></span>
        </div>
        <a class="signout-link" href="logout.php">Sign out</a>
      </div>
    </header>

    <main class="page-scroll">
      <?php if (!$hidePageTitle): ?>
        <p class="page-eyebrow"><?= htmlspecialchars($pageEyebrow) ?></p>
        <h1 class="page-title"><?= htmlspecialchars($pageTitle) ?></h1>
      <?php endif; ?>
