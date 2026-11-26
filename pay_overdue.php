<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/payment_arrangements.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');

pa_activate_due($conn);

$success = null;
$error = null;
$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

if (isset($_POST['pay_overdue'])) {
    $employeeId = trim($_POST['employee_id'] ?? '');
    $amount = floatval($_POST['amount'] ?? 0);
    $payDate = trim($_POST['pay_date'] ?? date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate)) {
        $payDate = date('Y-m-d');
    }
    $useArrangement = !empty($_POST['use_arrangement']);
    $arrangementId = (int) ($_POST['arrangement_id'] ?? 0);

    $employeeName = '';
    $nameStmt = $conn->prepare('SELECT first_name, last_name FROM employees WHERE employee_id = ? LIMIT 1');
    if ($nameStmt) {
        $nameStmt->bind_param('s', $employeeId);
        $nameStmt->execute();
        $nameRes = $nameStmt->get_result();
        if ($nr = $nameRes->fetch_assoc()) {
            $employeeName = trim(($nr['first_name'] ?? '') . ' ' . ($nr['last_name'] ?? ''));
        }
        $nameStmt->close();
    }

    if ($useArrangement && $arrangementId > 0) {
        $before = pa_get($conn, $arrangementId);
        $result = pa_apply_payment(
            $conn,
            $arrangementId,
            $amount,
            $payDate,
            $userId,
            'Overdue instalment via Pay Overdue'
        );
        if ($result['ok']) {
            log_audit($conn, 'instalment', 'payment_arrangement', (string) $arrangementId, [
                'outstanding_balance' => $before['outstanding_balance'] ?? null,
            ], [
                'employee_id' => $employeeId,
                'employee_name' => $employeeName,
                'paid' => $result['paid'],
                'balance_before' => $result['balance_before'],
                'balance_after' => $result['balance_after'],
                'payslip_id' => $result['payslip_id'],
                'via' => 'pay_overdue',
            ]);
            $arrBal = (float) ($result['balance_after'] ?? 0);
            $success = sprintf(
                'Paid arrangement instalment R%s for %s. Arrangement outstanding: R%s. Open overdue: R%s.',
                number_format((float) $result['paid'], 2),
                $employeeName !== '' ? $employeeName : $employeeId,
                number_format($arrBal, 2),
                number_format((float) ($result['open_overdue_remaining'] ?? 0), 2)
            );
        } else {
            $error = $result['error'] ?? 'Arrangement payment failed.';
        }
    } else {
        $result = payslip_pay_overdue($conn, $employeeId, $amount, $payDate);
        if ($result['ok']) {
            log_audit($conn, 'pay_overdue', 'payslip', (string) $result['payslip_id'], null, [
                'employee_id' => $employeeId,
                'employee_name' => $employeeName,
                'paid' => $result['paid'],
                'open_before' => $result['open_before'],
                'remaining' => $result['remaining'],
                'month_remaining' => $result['month_remaining'] ?? null,
                'settled_prior' => $result['settled_prior'] ?? 0,
            ]);
            $success = sprintf(
                'Paid R%s overdue for %s. Overdue still open: R%s. Month left salary (%s) unchanged at R%s.',
                number_format($result['paid'], 2),
                $employeeName !== '' ? $employeeName : $employeeId,
                number_format($result['remaining'], 2),
                $result['month_label'] ?? date('M Y', strtotime($payDate)),
                number_format((float) ($result['month_remaining'] ?? 0), 2)
            );
        } else {
            $error = $result['error'] ?? 'Payment failed.';
        }
    }
}

$balanceAsOf = date('Y-m-d');
$openList = payslip_list_open_overdue($conn);
$totalOpen = 0.0;
foreach ($openList as &$row) {
    $totalOpen += (float) $row['open_due'];
    $bal = payslip_period_balances($conn, $row['employee_id'], $balanceAsOf);
    $row['month_remaining'] = $bal['month_remaining'];
    $row['month_label'] = $bal['month_label'];
    $arr = pa_get_active_for_employee($conn, $row['employee_id']);
    $row['arrangement'] = $arr;
    $row['arrangement_next'] = $arr ? (float) $arr['next_instalment'] : 0.0;
}
unset($row);

$pageTitle = 'Pay Overdue';
$pageEyebrow = 'Payroll';
require __DIR__ . '/includes/layout_start.php';
?>
  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div class="stat-grid" style="grid-template-columns: repeat(2, 1fr); margin-bottom: 20px;">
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
  </div>

  <div class="mb-3">
    <a href="payment_arrangements.php" class="btn btn-sm btn-outline-primary">Manage payment arrangements</a>
  </div>

  <div class="soft-card">
    <div class="soft-card-header">
      <span>Open overdue balances</span>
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
              <th>Pay</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($openList as $emp): ?>
              <?php
                $arr = $emp['arrangement'] ?? null;
                $suggest = $arr ? min((float) $emp['arrangement_next'], (float) $emp['open_due']) : (float) $emp['open_due'];
              ?>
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
                  <?php else: ?>
                    <a href="payment_arrangement.php?new=1&amp;employee_id=<?= urlencode($emp['employee_id']) ?>">Create arrangement</a>
                  <?php endif; ?>
                </td>
                <td class="fw-semibold">R <?= number_format((float) ($emp['month_remaining'] ?? 0), 2) ?></td>
                <td>
                  <form method="POST" class="d-flex flex-wrap gap-2 align-items-center"
                        onsubmit="return confirm('Pay overdue for <?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name'], ENT_QUOTES) ?>?');">
                    <input type="hidden" name="employee_id" value="<?= htmlspecialchars($emp['employee_id']) ?>" />
                    <?php if ($arr): ?>
                      <input type="hidden" name="arrangement_id" value="<?= (int) $arr['id'] ?>" />
                      <label class="small d-flex align-items-center gap-1 mb-0">
                        <input type="checkbox" name="use_arrangement" value="1" checked />
                        Use arrangement
                      </label>
                    <?php endif; ?>
                    <input type="date" name="pay_date" class="form-control form-control-sm" style="width:auto" value="<?= date('Y-m-d') ?>" required />
                    <input type="number" step="0.01" min="0.01" max="<?= htmlspecialchars((string) $emp['open_due']) ?>"
                           name="amount" class="form-control form-control-sm" style="width:140px"
                           value="<?= htmlspecialchars(number_format($suggest, 2, '.', '')) ?>" required />
                    <button type="submit" name="pay_overdue" class="btn btn-sm btn-primary">Pay overdue</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
