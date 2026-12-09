<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payslip_pdf.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/mailer.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$success = null;
$error = null;
$warnings = [];

$month = trim($_GET['month'] ?? ($_POST['month'] ?? ''));
if ($month === '' || !preg_match('/^\d{4}-\d{2}$/', $month)) {
    $latest = $conn->query('SELECT DATE_FORMAT(MAX(pay_period), "%Y-%m") AS m FROM payslips');
    $month = ($latest && ($lr = $latest->fetch_assoc()) && !empty($lr['m']))
        ? $lr['m']
        : date('Y-m');
}

$view = trim($_GET['view'] ?? ($_POST['view'] ?? 'monthly'));
if (!in_array($view, ['monthly', 'overdue'], true)) {
    $view = 'monthly';
}

if (isset($_POST['email_selected'])) {
    $selected = $_POST['payslip_ids'] ?? [];
    if (!is_array($selected)) {
        $selected = [];
    }
    $ids = [];
    foreach ($selected as $rawId) {
        $id = (int) $rawId;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    $ids = array_values($ids);

    if (count($ids) === 0) {
        $error = 'Select at least one payslip to email.';
    } else {
        $bulk = payslip_send_emails_bulk($conn, $ids);
        $warnings = $bulk['warnings'];
        if ($bulk['sent'] > 0) {
            $success = $bulk['sent'] === 1
                ? '1 payslip emailed.'
                : "{$bulk['sent']} payslips emailed.";
            if ($bulk['failed'] > 0) {
                $success .= " {$bulk['failed']} failed.";
            }
        } else {
            $error = 'Could not email the selected payslips.';
        }
    }
}

if (isset($_GET['download_payslip']) || isset($_POST['download_payslip'])) {
    $employee_id = $_REQUEST['employee_id'] ?? '';
    $payslip_id = isset($_REQUEST['payslip_id']) ? (int) $_REQUEST['payslip_id'] : 0;

    if ($payslip_id > 0) {
        $stmt = $conn->prepare(
            "SELECT e.*, p.* FROM employees e
             INNER JOIN payslips p ON e.employee_id = p.employee_id
             WHERE p.payslip_id = ? LIMIT 1"
        );
        $stmt->bind_param('i', $payslip_id);
    } else {
        $stmt = $conn->prepare(
            "SELECT e.*, p.* FROM employees e
             INNER JOIN payslips p ON e.employee_id = p.employee_id
             WHERE e.employee_id = ?
             ORDER BY p.payslip_id DESC LIMIT 1"
        );
        $stmt->bind_param('s', $employee_id);
    }
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data) {
        die('No payslip data found.');
    }

    log_audit($conn, 'export', 'payslip', (string) $data['payslip_id'], null, ['format' => 'pdf']);
    stream_payslip_pdf($data, true);
    exit;
}

$stmt = $conn->prepare(
    "SELECT e.*, p.payslip_id, p.pay_period, p.gross_salary, p.net_salary,
            p.overtime, p.travel_allowance, p.overdue_bf, p.medical_aid, p.paye, p.uif,
            p.advance_salary, p.other_deductions, p.total_deductions, p.salary_due, p.payment_status
     FROM employees e
     INNER JOIN payslips p ON e.employee_id = p.employee_id
     WHERE DATE_FORMAT(p.pay_period, '%Y-%m') = ?
     ORDER BY e.first_name, e.last_name, p.pay_period DESC, p.payslip_id DESC"
);
$stmt->bind_param('s', $month);
$stmt->execute();
$result = $stmt->get_result();

$monthlyPayslips = [];
$overdueSettlements = [];
while ($row = $result->fetch_assoc()) {
    if (payslip_is_overdue_payment($row)) {
        $overdueSettlements[] = $row;
    } else {
        $monthlyPayslips[] = $row;
    }
}
$stmt->close();

$exportMonthQs = 'month=' . urlencode($month) . '&amp;view=' . urlencode($view);
$monthlyCount = count($monthlyPayslips);
$overdueCount = count($overdueSettlements);
$showingOverdue = $view === 'overdue';

if (!function_exists('view_payslip_actions')) {
    function view_payslip_actions(array $emp, string $exportMonthQs): void
    {
        $hasEmail = trim((string) ($emp['email'] ?? '')) !== ''
            && filter_var($emp['email'], FILTER_VALIDATE_EMAIL);
        ?>
        <td class="text-nowrap">
          <a class="btn btn-sm btn-primary"
             href="preview_payslip.php?payslip_id=<?= (int) $emp['payslip_id'] ?>&amp;<?= $exportMonthQs ?>"
             title="Preview before sending">
            <i class="bi bi-eye"></i> Preview
          </a>
          <a class="btn btn-sm btn-outline-danger"
             href="view_payslip.php?download_payslip=1&amp;payslip_id=<?= (int) $emp['payslip_id'] ?>">
            PDF
          </a>
          <a class="btn btn-sm btn-outline-success"
             href="export_payslips.php?employee_id=<?= urlencode($emp['employee_id']) ?>&amp;<?= $exportMonthQs ?>">
            Excel
          </a>
          <?php if ($hasEmail): ?>
            <span class="badge text-bg-light text-muted border ms-1" title="<?= htmlspecialchars($emp['email']) ?>">
              <i class="bi bi-envelope"></i>
            </span>
          <?php else: ?>
            <span class="badge text-bg-warning ms-1" title="No email on employee record">No email</span>
          <?php endif; ?>
        </td>
        <?php
    }
}

$currentList = $showingOverdue ? $overdueSettlements : $monthlyPayslips;
$listCount = count($currentList);

$pageTitle = 'Employee Payslips';
$pageEyebrow = 'View / Export';
$hidePageTitle = true;
require __DIR__ . '/includes/layout_start.php';
?>
  <div class="page-header-row">
    <div>
      <p class="page-eyebrow">View / Export</p>
      <h1 class="page-title">Employee Payslips</h1>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="export_payslips.php?all=1&amp;<?= $exportMonthQs ?>" class="btn btn-outline-primary">
        <i class="bi bi-file-earmark-excel"></i> Export Excel
      </a>
    </div>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php foreach ($warnings as $w): ?>
    <div class="alert alert-warning py-2"><?= htmlspecialchars($w) ?></div>
  <?php endforeach; ?>

  <form method="GET" class="row g-2 mb-3 align-items-end soft-card soft-card-body">
    <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>" />
    <div class="col-auto">
      <label class="form-label">Month</label>
      <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($month) ?>" />
    </div>
    <div class="col-auto">
      <button type="submit" class="btn btn-primary">Filter</button>
    </div>
  </form>

  <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <div class="btn-group" role="group" aria-label="Payslip view toggle">
      <a href="?month=<?= urlencode($month) ?>&amp;view=monthly"
         class="btn <?= !$showingOverdue ? 'btn-primary' : 'btn-outline-primary' ?>">
        Monthly payslips
        <span class="badge <?= !$showingOverdue ? 'text-bg-light text-primary' : 'text-bg-secondary' ?> ms-1"><?= $monthlyCount ?></span>
      </a>
      <a href="?month=<?= urlencode($month) ?>&amp;view=overdue"
         class="btn <?= $showingOverdue ? 'btn-primary' : 'btn-outline-primary' ?>">
        Overdue settlements
        <span class="badge <?= $showingOverdue ? 'text-bg-light text-primary' : 'text-bg-secondary' ?> ms-1"><?= $overdueCount ?></span>
      </a>
    </div>
  </div>

  <form method="POST" id="payslip-email-form">
    <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>" />
    <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>" />

    <?php if (!$showingOverdue): ?>
      <div class="soft-card">
        <div class="soft-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
          <span>Monthly payslips · <?= htmlspecialchars($month) ?></span>
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="small text-muted" id="email-selected-label" hidden>0 selected</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllPayslips(true)" <?= $listCount === 0 ? 'disabled' : '' ?>>Select all</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllPayslips(false)" <?= $listCount === 0 ? 'disabled' : '' ?>>Clear</button>
            <button
              type="submit"
              name="email_selected"
              id="email-selected-btn"
              class="btn btn-sm btn-primary"
              disabled
              onclick="return confirmEmailSelected()"
            >
              <i class="bi bi-envelope"></i> Email selected
            </button>
          </div>
        </div>
        <?php if (empty($monthlyPayslips)): ?>
          <div class="empty-state">
            <strong>No monthly payslips</strong>
            Salary payslips for this month will appear here.
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th style="width:2.5rem">
                    <input
                      class="form-check-input"
                      type="checkbox"
                      id="select-all-payslips"
                      aria-label="Select all payslips"
                      onchange="toggleAllPayslips(this.checked)"
                    />
                  </th>
                  <th>Employee</th>
                  <th>Pay Period</th>
                  <th>Gross</th>
                  <th>Net paid</th>
                  <th>Shortfall → overdue</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($monthlyPayslips as $emp): ?>
                  <?php
                    $status = $emp['payment_status'] ?? (((float) $emp['salary_due'] > 0) ? 'overdue' : 'paid');
                    $badge = $status === 'overdue' ? 'text-bg-warning' : 'text-bg-success';
                    $due = (float) ($emp['salary_due'] ?? 0);
                    $hasEmail = trim((string) ($emp['email'] ?? '')) !== ''
                        && filter_var($emp['email'], FILTER_VALIDATE_EMAIL);
                  ?>
                  <tr>
                    <td>
                      <input
                        class="form-check-input payslip-check"
                        type="checkbox"
                        name="payslip_ids[]"
                        value="<?= (int) $emp['payslip_id'] ?>"
                        <?= $hasEmail ? '' : 'disabled title="No email on file"' ?>
                        onchange="updateEmailSelectedState()"
                      />
                    </td>
                    <td><strong><?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?></strong></td>
                    <td><?= htmlspecialchars($emp['pay_period']) ?></td>
                    <td>R <?= number_format((float) $emp['gross_salary'], 2) ?></td>
                    <td>R <?= number_format((float) $emp['net_salary'], 2) ?></td>
                    <td class="<?= $due > 0.009 ? 'text-danger fw-semibold' : 'text-muted' ?>">
                      <?= $due > 0.009 ? 'R ' . number_format($due, 2) : '—' ?>
                    </td>
                    <td><span class="badge <?= $badge ?>"><?= htmlspecialchars(strtoupper($status)) ?></span></td>
                    <?php view_payslip_actions($emp, $exportMonthQs); ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="soft-card">
        <div class="soft-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
          <span>Overdue settlements · <?= htmlspecialchars($month) ?></span>
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="payment_arrangements.php" class="small me-2">Arrangements</a>
            <a href="pay_overdue.php" class="small me-2">Overdue</a>
            <span class="small text-muted" id="email-selected-label" hidden>0 selected</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllPayslips(true)" <?= $listCount === 0 ? 'disabled' : '' ?>>Select all</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllPayslips(false)" <?= $listCount === 0 ? 'disabled' : '' ?>>Clear</button>
            <button
              type="submit"
              name="email_selected"
              id="email-selected-btn"
              class="btn btn-sm btn-primary"
              disabled
              onclick="return confirmEmailSelected()"
            >
              <i class="bi bi-envelope"></i> Email selected
            </button>
          </div>
        </div>
        <?php if (empty($overdueSettlements)): ?>
          <div class="empty-state">
            <strong>No overdue settlements</strong>
            Catch-up payments made via arrangements appear here.
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th style="width:2.5rem">
                    <input
                      class="form-check-input"
                      type="checkbox"
                      id="select-all-payslips"
                      aria-label="Select all settlements"
                      onchange="toggleAllPayslips(this.checked)"
                    />
                  </th>
                  <th>Employee</th>
                  <th>Paid on</th>
                  <th>Brought forward</th>
                  <th>Settled</th>
                  <th>Still open after</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($overdueSettlements as $emp): ?>
                  <?php
                    $bf = (float) ($emp['overdue_bf'] ?? 0);
                    $due = (float) ($emp['salary_due'] ?? 0);
                    $settled = max(0, round($bf - $due, 2));
                    if ($settled < 0.009) {
                        $settled = (float) $emp['net_salary'];
                    }
                    $status = $due > 0.009 ? 'partial' : 'cleared';
                    $badge = $due > 0.009 ? 'text-bg-warning' : 'text-bg-success';
                    $hasEmail = trim((string) ($emp['email'] ?? '')) !== ''
                        && filter_var($emp['email'], FILTER_VALIDATE_EMAIL);
                  ?>
                  <tr style="background:#fff7ed">
                    <td>
                      <input
                        class="form-check-input payslip-check"
                        type="checkbox"
                        name="payslip_ids[]"
                        value="<?= (int) $emp['payslip_id'] ?>"
                        <?= $hasEmail ? '' : 'disabled title="No email on file"' ?>
                        onchange="updateEmailSelectedState()"
                      />
                    </td>
                    <td><strong><?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?></strong></td>
                    <td><?= htmlspecialchars($emp['pay_period']) ?></td>
                    <td>R <?= number_format($bf, 2) ?></td>
                    <td class="text-success fw-semibold">R <?= number_format($settled, 2) ?></td>
                    <td class="<?= $due > 0.009 ? 'text-danger fw-semibold' : 'text-muted' ?>">
                      <?= $due > 0.009 ? 'R ' . number_format($due, 2) : '—' ?>
                    </td>
                    <td><span class="badge <?= $badge ?>"><?= htmlspecialchars(strtoupper($status)) ?></span></td>
                    <?php view_payslip_actions($emp, $exportMonthQs); ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </form>
<script>
function payslipChecks() {
  return Array.prototype.slice.call(document.querySelectorAll('.payslip-check:not(:disabled)'));
}

function toggleAllPayslips(checked) {
  payslipChecks().forEach(function (el) { el.checked = checked; });
  var master = document.getElementById('select-all-payslips');
  if (master) master.checked = checked;
  updateEmailSelectedState();
}

function updateEmailSelectedState() {
  var checks = payslipChecks();
  var selected = checks.filter(function (el) { return el.checked; }).length;
  var btn = document.getElementById('email-selected-btn');
  var label = document.getElementById('email-selected-label');
  var master = document.getElementById('select-all-payslips');

  if (btn) btn.disabled = selected === 0;
  if (label) {
    label.hidden = selected === 0;
    label.textContent = selected === 1 ? '1 selected' : selected + ' selected';
  }
  if (master && checks.length > 0) {
    master.checked = selected === checks.length;
    master.indeterminate = selected > 0 && selected < checks.length;
  }
}

function confirmEmailSelected() {
  var selected = payslipChecks().filter(function (el) { return el.checked; }).length;
  if (selected === 0) return false;
  var noun = selected === 1 ? 'payslip' : 'payslips';
  return confirm('Email ' + selected + ' ' + noun + ' to employees?');
}

updateEmailSelectedState();
</script>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
