<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/payment_arrangements.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');

pa_activate_due($conn);

$balanceAsOf = date('Y-m-d');
$openList = payslip_list_open_overdue($conn);
$totalOpen = 0.0;
$withArrangement = 0;
$withoutArrangement = 0;
foreach ($openList as &$row) {
    $totalOpen += (float) $row['open_due'];
    $bal = payslip_period_balances($conn, $row['employee_id'], $balanceAsOf);
    $row['month_remaining'] = $bal['month_remaining'];
    $row['month_label'] = $bal['month_label'];
    $arr = pa_get_active_for_employee($conn, $row['employee_id']);
    $row['arrangement'] = $arr;
    $row['arrangement_next'] = $arr ? (float) $arr['next_instalment'] : 0.0;
    if ($arr) {
        $withArrangement++;
    } else {
        $withoutArrangement++;
    }
}
unset($row);

$pageTitle = 'Overdue';
$pageEyebrow = 'Payroll';
require __DIR__ . '/includes/layout_start.php';
?>
  <div class="alert alert-info mb-3">
    This page tracks open overdue balances only. Settlements are recorded through
    <a href="payment_arrangements.php">payment arrangements</a>.
  </div>

  <div class="stat-grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); margin-bottom: 20px;">
    <div class="stat-card">
      <div>
        <div class="stat-label">Employees with overdue</div>
        <div class="stat-value"><?= count($openList) ?></div>
      </div>
      <div class="stat-icon warn"><i class="bi bi-people"></i></div>
    </div>
    <div class="stat-card">
      <div>
        <div class="stat-label">Total open overdue</div>
        <div class="stat-value is-danger">R <?= number_format($totalOpen, 2) ?></div>
      </div>
      <div class="stat-icon danger"><i class="bi bi-cash-stack"></i></div>
    </div>
    <div class="stat-card">
      <div>
        <div class="stat-label">On an arrangement</div>
        <div class="stat-value"><?= $withArrangement ?></div>
      </div>
      <div class="stat-icon"><i class="bi bi-calendar2-check"></i></div>
    </div>
    <div class="stat-card">
      <div>
        <div class="stat-label">Needs arrangement</div>
        <div class="stat-value"><?= $withoutArrangement ?></div>
      </div>
      <div class="stat-icon warn"><i class="bi bi-exclamation-circle"></i></div>
    </div>
  </div>

  <div class="mb-3 d-flex flex-wrap gap-2">
    <a href="payment_arrangements.php" class="btn btn-primary">Manage arrangements</a>
    <?php if ($withoutArrangement > 0): ?>
      <a href="payment_arrangement.php?new=1" class="btn btn-outline-primary">New arrangement</a>
    <?php endif; ?>
  </div>

  <div class="soft-card">
    <div class="soft-card-header">
      <span>Open overdue balances</span>
      <span class="small text-muted"><?= count($openList) ?> employees</span>
    </div>
    <?php if (empty($openList)): ?>
      <div class="empty-state">
        <strong>All clear</strong>
        No employees currently have overdue salary.
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Employee</th>
              <th>ID</th>
              <th>Open due</th>
              <th>Arrangement</th>
              <th>Month left</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($openList as $emp): ?>
              <?php $arr = $emp['arrangement'] ?? null; ?>
              <tr>
                <td><strong><?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?></strong></td>
                <td><code><?= htmlspecialchars($emp['employee_id']) ?></code></td>
                <td class="text-danger fw-semibold">R <?= number_format((float) $emp['open_due'], 2) ?></td>
                <td class="small">
                  <?php if ($arr): ?>
                    <a href="payment_arrangement.php?id=<?= (int) $arr['id'] ?>">
                      #<?= (int) $arr['id'] ?> · R <?= number_format((float) $arr['outstanding_balance'], 2) ?> left
                    </a>
                    <div class="text-muted">Next instalment R <?= number_format((float) $emp['arrangement_next'], 2) ?></div>
                    <div>
                      <span class="badge <?= pa_status_badge_class($arr['status']) ?>">
                        <?= htmlspecialchars(pa_status_label($arr['status'])) ?>
                      </span>
                    </div>
                  <?php else: ?>
                    <span class="text-muted">None</span>
                  <?php endif; ?>
                </td>
                <td class="fw-semibold">R <?= number_format((float) ($emp['month_remaining'] ?? 0), 2) ?></td>
                <td class="text-nowrap">
                  <?php if ($arr): ?>
                    <a class="btn btn-sm btn-primary" href="payment_arrangement.php?id=<?= (int) $arr['id'] ?>">Record payment</a>
                  <?php else: ?>
                    <a class="btn btn-sm btn-outline-primary"
                       href="payment_arrangement.php?new=1&amp;employee_id=<?= urlencode($emp['employee_id']) ?>">
                      Create arrangement
                    </a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
