<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/payment_arrangements.php';
require_once __DIR__ . '/includes/audit.php';
auth_require_admin();

pa_activate_due($conn);

header('Cache-Control: no-cache, no-store, must-revalidate');

$stats = [
    'payslips_this_month' => 0,
    'net_this_month' => 0.0,
    'overdue_count' => 0,
    'unpaid_due' => 0.0,
    'employee_count' => 0,
    'intern_count' => 0,
];

// Prefer latest payroll month in the data
$latestPeriod = date('Y-m-d');
$rLatest = $conn->query('SELECT MAX(pay_period) AS d FROM payslips');
if ($rLatest && ($lr = $rLatest->fetch_assoc()) && !empty($lr['d'])) {
    $latestPeriod = $lr['d'];
}
$monthStart = date('Y-m-01', strtotime($latestPeriod));
$monthEnd = date('Y-m-t', strtotime($latestPeriod));

$r1 = $conn->query("SELECT COUNT(*) AS c, COALESCE(SUM(net_salary),0) AS n FROM payslips WHERE pay_period BETWEEN '{$monthStart}' AND '{$monthEnd}'");
if ($r1 && $row = $r1->fetch_assoc()) {
    $stats['payslips_this_month'] = (int) $row['c'];
    $stats['net_this_month'] = (float) $row['n'];
}

$openOverdue = payslip_list_open_overdue($conn);
$stats['overdue_count'] = count($openOverdue);
$stats['unpaid_due'] = 0.0;
foreach ($openOverdue as $od) {
    $stats['unpaid_due'] += (float) $od['open_due'];
}

$rEmp = $conn->query(
    "SELECT
       SUM(CASE WHEN employment_type = 'employee' THEN 1 ELSE 0 END) AS employees,
       SUM(CASE WHEN employment_type = 'intern' THEN 1 ELSE 0 END) AS interns
     FROM employees
     WHERE COALESCE(is_active,1)=1"
);
if ($rEmp && $row = $rEmp->fetch_assoc()) {
    $stats['employee_count'] = (int) ($row['employees'] ?? 0);
    $stats['intern_count'] = (int) ($row['interns'] ?? 0);
}

$paidExpr = payslip_sql_monthly_salary_paid_expr('p');
$monthKey = date('Y-m', strtotime($latestPeriod));
$monthLabel = date('M Y', strtotime($latestPeriod));

$stats['month_pool'] = 0.0;
$stats['month_remaining'] = 0.0;
$rPool = $conn->query(
    "SELECT
       COALESCE(SUM(COALESCE(NULLIF(e.monthly_salary, 0), e.annual_salary / 12, 3800)), 0) AS pool,
       COALESCE(SUM(COALESCE(NULLIF(e.monthly_salary, 0), e.annual_salary / 12, 3800)), 0) - COALESCE((
         SELECT SUM{$paidExpr} FROM payslips p
         INNER JOIN employees e2 ON e2.employee_id = p.employee_id
         WHERE DATE_FORMAT(p.pay_period, '%Y-%m') = '{$monthKey}' AND COALESCE(e2.is_active,1)=1
       ), 0) AS month_remaining
     FROM employees e
     WHERE COALESCE(e.is_active,1)=1"
);
if ($rPool && $row = $rPool->fetch_assoc()) {
    $stats['month_pool'] = (float) $row['pool'];
    $stats['month_remaining'] = max(0, (float) $row['month_remaining']);
}

$salaryBalances = [];
$rEmpList = $conn->query(
    "SELECT e.first_name, e.last_name, e.employee_id
     FROM employees e
     WHERE COALESCE(e.is_active,1)=1
     ORDER BY e.first_name, e.last_name
     LIMIT 8"
);
if ($rEmpList) {
    while ($row = $rEmpList->fetch_assoc()) {
        $bal = payslip_period_balances($conn, $row['employee_id'], $latestPeriod);
        $monthly = (float) $bal['monthly'];
        $row['month_paid'] = $bal['month_paid'];
        $row['month_remaining'] = $bal['month_remaining'];
        $row['pct'] = $monthly > 0 ? min(100, round(($bal['month_paid'] / $monthly) * 100)) : 0;
        $salaryBalances[] = $row;
    }
    usort($salaryBalances, static function ($a, $b) {
        return ($b['month_remaining'] <=> $a['month_remaining']) ?: strcmp($a['first_name'], $b['first_name']);
    });
}

$overdueList = array_slice($openOverdue, 0, 10);
$arrangementStats = pa_summary_stats($conn);
$activeArrangements = array_slice(
    array_values(array_filter(
        pa_list($conn, null),
        static fn(array $r): bool => in_array($r['status'], ['approved', 'active'], true)
    )),
    0,
    8
);

$recentHistory = [];
$r4 = $conn->query("SELECT username, action, entity_type, entity_id, old_values, new_values, created_at FROM audit_log ORDER BY created_at DESC LIMIT 6");
if ($r4) {
    while ($row = $r4->fetch_assoc()) {
        $recentHistory[] = $row;
    }
}
if (!empty($recentHistory)) {
    audit_preload_names($conn, $recentHistory);
}

$pageTitle = 'Dashboard';
$pageEyebrow = 'Welcome back';
$hidePageTitle = true;
require __DIR__ . '/includes/layout_start.php';
?>
  <p class="page-eyebrow">Welcome back · <?= htmlspecialchars($monthLabel) ?> payroll</p>
  <div class="page-header-row">
    <h1 class="page-title">Today's payroll</h1>
    <div class="d-flex flex-wrap gap-2">
      <a href="bulk_payslip.php" class="btn btn-outline-primary">Bulk Payment</a>
      <a href="export_payslips.php?all=1&amp;month=<?= urlencode(date('Y-m', strtotime($latestPeriod))) ?>" class="btn btn-outline-secondary">Export to Excel</a>
    </div>
  </div>

  
  <div class="action-bar">
    <a href="full_payslip.php" class="btn btn-primary">Create Payslip</a>
    <a href="add_employee.php?type=employee" class="btn btn-outline-secondary">Add Employee</a>
    <a href="add_employee.php?type=intern" class="btn btn-outline-secondary">Add Intern</a>
    <span class="small text-muted align-self-center">
      <?= (int) $stats['employee_count'] ?> employees · <?= (int) $stats['intern_count'] ?> interns
    </span>
  </div>

  <div class="dashboard-grid">
    <div class="soft-card">
      <div class="soft-card-header">
        <span>Month left (salary) · <?= htmlspecialchars($monthLabel) ?></span>
        <span class="small">
          <a href="employees.php">Employees</a>
          ·
          <a href="interns.php">Interns</a>
        </span>
      </div>
      <?php if (empty($salaryBalances)): ?>
        <div class="empty-state">
          <strong>No people yet</strong>
          Add employees or interns to track salary balances.
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Employee</th>
                <th>Month left</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($salaryBalances as $row): ?>
                <tr>
                  <td><strong><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></strong></td>
                  <td style="min-width:140px">
                    <div class="fw-semibold">R <?= number_format((float) $row['month_remaining'], 0) ?></div>
                    <div class="salary-progress"><span style="width:<?= (int) $row['pct'] ?>%"></span></div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="soft-card">
      <div class="soft-card-header">
        <span>History overview</span>
        <span class="small text-muted">this week</span>
      </div>
      <div class="soft-card-body">
        <?php if (empty($recentHistory)): ?>
          <p class="text-muted mb-0">No recent activity.</p>
        <?php else: ?>
          <ul class="timeline">
            <?php foreach ($recentHistory as $h): ?>
              <li>
                <p class="timeline-title">
                  <?= htmlspecialchars(audit_summary($h)) ?>
                </p>
                <p class="timeline-meta">
                  <?= htmlspecialchars($h['username'] ?? 'system') ?>
                  · <?= htmlspecialchars($h['created_at']) ?>
                </p>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="dashboard-grid mt-3">
    <div class="soft-card">
      <div class="soft-card-header">
        <span>Open overdue (current)</span>
        <a href="pay_overdue.php" class="small">Pay overdue</a>
      </div>
      <?php if (empty($overdueList)): ?>
        <div class="empty-state">
          <strong>All clear</strong>
          No open overdue balances.
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Employee</th>
                <th>Open due</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($overdueList as $row): ?>
                <tr>
                  <td>
                    <strong><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></strong>
                    <div class="small text-muted"><code><?= htmlspecialchars($row['employee_id']) ?></code></div>
                  </td>
                  <td class="text-danger fw-semibold">R <?= number_format((float) $row['open_due'], 2) ?></td>
                  <td><a class="btn btn-sm btn-primary" href="pay_overdue.php">Pay</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="soft-card">
      <div class="soft-card-header">
        <span>Payment arrangements</span>
        <a href="payment_arrangements.php" class="small">Manage</a>
      </div>
      <div class="soft-card-body pb-2">
        <div class="d-flex flex-wrap gap-3 mb-3 small">
          <span><strong><?= (int) $arrangementStats['active_count'] ?></strong> active</span>
          <span class="text-danger"><strong>R <?= number_format((float) $arrangementStats['total_outstanding'], 2) ?></strong> outstanding</span>
          <?php if ((int) $arrangementStats['draft_count'] > 0): ?>
            <span><?= (int) $arrangementStats['draft_count'] ?> draft</span>
          <?php endif; ?>
        </div>
      </div>
      <?php if (empty($activeArrangements)): ?>
        <div class="empty-state" style="padding-top:0">
          <strong>No active arrangements</strong>
          Spread overdue across months with a payment arrangement.
          <div class="mt-2"><a href="payment_arrangement.php?new=1">Create arrangement</a></div>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Employee</th>
                <th>Instalment</th>
                <th>Balance</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($activeArrangements as $row): ?>
                <tr>
                  <td>
                    <a href="payment_arrangement.php?id=<?= (int) $row['id'] ?>">
                      <strong><?= htmlspecialchars(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) ?></strong>
                    </a>
                  </td>
                  <td>R <?= number_format((float) $row['instalment_amount'], 2) ?></td>
                  <td class="text-danger fw-semibold">R <?= number_format((float) $row['outstanding_balance'], 2) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
