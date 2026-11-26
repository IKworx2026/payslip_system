<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payment_arrangements.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');

pa_activate_due($conn);

$success = null;
$error = null;
$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
$isNew = isset($_GET['new']) || (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['create_arrangement']));
$id = (int) ($_GET['id'] ?? $_POST['arrangement_id'] ?? 0);

$arrangement = null;
$payments = [];
$employeeName = '';
$openDue = 0.0;
$monthlySalary = 0.0;

function pa_page_employee_name(mysqli $conn, string $employeeId): string
{
    $stmt = $conn->prepare('SELECT first_name, last_name FROM employees WHERE employee_id = ? LIMIT 1');
    if (!$stmt) {
        return $employeeId;
    }
    $stmt->bind_param('s', $employeeId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return $employeeId;
    }
    return trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: $employeeId;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['create_arrangement'])) {
        $result = pa_create($conn, [
            'employee_id' => $_POST['employee_id'] ?? '',
            'original_amount' => $_POST['original_amount'] ?? 0,
            'instalment_type' => $_POST['instalment_type'] ?? 'fixed',
            'payment_percentage' => $_POST['payment_percentage'] ?? null,
            'instalment_amount' => $_POST['instalment_amount'] ?? null,
            'start_date' => $_POST['start_date'] ?? date('Y-m-d'),
            'end_date' => $_POST['end_date'] ?? '',
            'notes' => $_POST['notes'] ?? '',
        ], $userId);

        if ($result['ok']) {
            $created = $result['arrangement'];
            log_audit($conn, 'create', 'payment_arrangement', (string) $result['id'], null, [
                'employee_id' => $created['employee_id'],
                'employee_name' => pa_page_employee_name($conn, $created['employee_id']),
                'original_amount' => $created['original_amount'],
                'instalment_type' => $created['instalment_type'],
                'payment_percentage' => $created['payment_percentage'],
                'instalment_amount' => $created['instalment_amount'],
                'start_date' => $created['start_date'],
                'end_date' => $created['end_date'],
                'status' => $created['status'],
            ]);
            header('Location: payment_arrangement.php?id=' . (int) $result['id'] . '&created=1');
            exit;
        }
        $error = $result['error'] ?? 'Could not create arrangement.';
        $isNew = true;
    } elseif (isset($_POST['update_draft'])) {
        $id = (int) ($_POST['arrangement_id'] ?? 0);
        $before = pa_get($conn, $id);
        $result = pa_update_draft($conn, $id, [
            'original_amount' => $_POST['original_amount'] ?? 0,
            'instalment_type' => $_POST['instalment_type'] ?? 'fixed',
            'payment_percentage' => $_POST['payment_percentage'] ?? null,
            'instalment_amount' => $_POST['instalment_amount'] ?? null,
            'start_date' => $_POST['start_date'] ?? date('Y-m-d'),
            'end_date' => $_POST['end_date'] ?? '',
            'notes' => $_POST['notes'] ?? '',
        ]);
        if ($result['ok']) {
            log_audit($conn, 'update', 'payment_arrangement', (string) $id, $before, $result['arrangement']);
            $success = 'Draft arrangement updated.';
        } else {
            $error = $result['error'] ?? 'Update failed.';
        }
    } elseif (isset($_POST['approve_arrangement'])) {
        $id = (int) ($_POST['arrangement_id'] ?? 0);
        $before = pa_get($conn, $id);
        $result = pa_approve($conn, $id, $userId);
        if ($result['ok']) {
            log_audit($conn, 'approve', 'payment_arrangement', (string) $id, $before, $result['arrangement']);
            header('Location: payment_arrangement.php?id=' . $id . '&approved=1');
            exit;
        }
        $error = $result['error'] ?? 'Approval failed.';
    } elseif (isset($_POST['cancel_arrangement'])) {
        $id = (int) ($_POST['arrangement_id'] ?? 0);
        $before = pa_get($conn, $id);
        $result = pa_cancel($conn, $id, (string) ($_POST['cancel_reason'] ?? ''), $userId);
        if ($result['ok']) {
            log_audit($conn, 'cancel', 'payment_arrangement', (string) $id, $before, [
                'status' => 'cancelled',
                'cancel_reason' => $_POST['cancel_reason'] ?? '',
                'employee_id' => $before['employee_id'] ?? null,
                'outstanding_balance' => $before['outstanding_balance'] ?? null,
            ]);
            header('Location: payment_arrangement.php?id=' . $id . '&cancelled=1');
            exit;
        }
        $error = $result['error'] ?? 'Cancellation failed.';
    } elseif (isset($_POST['apply_instalment'])) {
        $id = (int) ($_POST['arrangement_id'] ?? 0);
        $before = pa_get($conn, $id);
        $payDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
        $amount = (float) ($_POST['amount'] ?? 0);
        $result = pa_apply_payment(
            $conn,
            $id,
            $amount,
            $payDate,
            $userId,
            (string) ($_POST['payment_notes'] ?? 'Arrangement instalment')
        );
        if ($result['ok']) {
            log_audit($conn, 'instalment', 'payment_arrangement', (string) $id, [
                'outstanding_balance' => $before['outstanding_balance'] ?? null,
            ], [
                'employee_id' => $before['employee_id'] ?? null,
                'employee_name' => pa_page_employee_name($conn, (string) ($before['employee_id'] ?? '')),
                'paid' => $result['paid'],
                'balance_before' => $result['balance_before'],
                'balance_after' => $result['balance_after'],
                'payslip_id' => $result['payslip_id'],
                'payment_date' => $payDate,
            ]);
            header('Location: payment_arrangement.php?id=' . $id . '&paid=1');
            exit;
        }
        $error = $result['error'] ?? 'Payment failed.';
    }
}

if (!$isNew) {
    if ($id <= 0) {
        header('Location: payment_arrangements.php');
        exit;
    }
    $arrangement = pa_get($conn, $id);
    if (!$arrangement) {
        $error = 'Arrangement not found.';
    } else {
        $payments = pa_list_payments($conn, $id);
        $employeeName = pa_page_employee_name($conn, $arrangement['employee_id']);
        $openDue = payslip_get_carried_due($conn, $arrangement['employee_id']);
        $monthlySalary = payslip_employee_monthly_salary($conn, $arrangement['employee_id']);
    }
}

$preselectEmployee = trim($_GET['employee_id'] ?? '');
$employeesForForm = [];
if ($isNew || ($arrangement && $arrangement['status'] === 'draft')) {
    $empRes = $conn->query(
        "SELECT e.employee_id, e.first_name, e.last_name, e.employment_type,
                COALESCE((
                  SELECT SUM(p.salary_due) FROM payslips p
                  WHERE p.employee_id = e.employee_id AND p.salary_due > 0
                ), 0) AS open_due
         FROM employees e
         WHERE COALESCE(e.is_active,1)=1
         ORDER BY e.first_name, e.last_name"
    );
    if ($empRes) {
        while ($row = $empRes->fetch_assoc()) {
            $row['open_due'] = round((float) $row['open_due'], 2);
            $employeesForForm[] = $row;
        }
    }
}

if (!empty($_GET['created'])) {
    $success = 'Draft arrangement created. Review the terms, then approve to lock them.';
}
if (!empty($_GET['approved'])) {
    $success = 'Arrangement approved. Terms are locked and cannot be silently altered or cancelled.';
}
if (!empty($_GET['cancelled'])) {
    $success = 'Arrangement cancelled. The cancellation reason has been recorded.';
}
if (!empty($_GET['paid'])) {
    $success = 'Instalment applied. Outstanding balance and open overdue were updated.';
}

$pageTitle = $isNew ? 'New Payment Arrangement' : ('Arrangement #' . $id);
$pageEyebrow = 'Payroll';
require __DIR__ . '/includes/layout_start.php';
?>
  <div class="mb-3">
    <a href="payment_arrangements.php" class="small">&larr; All arrangements</a>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <?php if ($isNew): ?>
    <div class="soft-card">
      <div class="soft-card-header"><span>Create payment arrangement</span></div>
      <div class="soft-card-body">
        <p class="text-muted small mb-3">
          Distribute outstanding salary across months using fixed instalments or a percentage of the original amount.
          The plan stays as a draft until you approve it.
        </p>
        <form method="POST" id="arrangementForm" class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Employee</label>
            <select name="employee_id" id="employee_id" class="form-select" required onchange="fillOpenDue()">
              <option value="">— Select —</option>
              <?php foreach ($employeesForForm as $emp): ?>
                <?php
                  $label = trim($emp['first_name'] . ' ' . $emp['last_name'])
                      . ' (' . $emp['employee_id'] . ')'
                      . ' · overdue R' . number_format((float) $emp['open_due'], 2);
                  $sel = ($preselectEmployee !== '' && $preselectEmployee === $emp['employee_id']) ? ' selected' : '';
                ?>
                <option value="<?= htmlspecialchars($emp['employee_id']) ?>"
                        data-due="<?= htmlspecialchars(number_format((float) $emp['open_due'], 2, '.', '')) ?>"
                        <?= $sel ?>>
                  <?= htmlspecialchars($label) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Original amount due</label>
            <input type="number" step="0.01" min="0.01" name="original_amount" id="original_amount"
                   class="form-control" required oninput="recalcPlan()" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Start date</label>
            <input type="date" name="start_date" id="start_date" class="form-control"
                   value="<?= date('Y-m-d') ?>" required onchange="recalcPlan()" />
          </div>

          <div class="col-md-4">
            <label class="form-label">Instalment type</label>
            <select name="instalment_type" id="instalment_type" class="form-select" onchange="toggleType(); recalcPlan();">
              <option value="fixed">Fixed-amount instalments</option>
              <option value="percentage">Percentage-based instalments</option>
            </select>
          </div>
          <div class="col-md-4" id="pctWrap" style="display:none">
            <label class="form-label">Payment percentage</label>
            <div class="input-group">
              <input type="number" step="0.001" min="0.001" max="100" name="payment_percentage"
                     id="payment_percentage" class="form-control" value="25" oninput="recalcPlan()" />
              <span class="input-group-text">%</span>
            </div>
          </div>
          <div class="col-md-4" id="amtWrap">
            <label class="form-label">Instalment amount</label>
            <input type="number" step="0.01" min="0.01" name="instalment_amount" id="instalment_amount"
                   class="form-control" value="2500" oninput="recalcPlan()" />
          </div>
          <div class="col-md-4">
            <label class="form-label">End date (expected)</label>
            <input type="date" name="end_date" id="end_date" class="form-control" />
            <div class="form-text">Auto-calculated from instalments; you may extend it.</div>
          </div>

          <div class="col-12">
            <div class="alert alert-light border mb-0" id="planPreview">
              Enter amounts to preview instalments and expected completion.
            </div>
          </div>

          <div class="col-12">
            <label class="form-label">Notes</label>
            <textarea name="notes" class="form-control" rows="2" placeholder="Optional agreement notes"></textarea>
          </div>
          <div class="col-12">
            <button type="submit" name="create_arrangement" class="btn btn-primary">Save as draft</button>
            <a href="payment_arrangements.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
    <script>
      const employeesDue = <?= json_encode(array_column($employeesForForm, 'open_due', 'employee_id')) ?>;

      function toggleType() {
        const type = document.getElementById('instalment_type').value;
        document.getElementById('pctWrap').style.display = type === 'percentage' ? '' : 'none';
        document.getElementById('amtWrap').style.display = type === 'fixed' ? '' : 'none';
        document.getElementById('instalment_amount').required = type === 'fixed';
        document.getElementById('payment_percentage').required = type === 'percentage';
      }

      function fillOpenDue() {
        const id = document.getElementById('employee_id').value;
        const due = Number(employeesDue[id] || 0);
        if (due > 0) {
          document.getElementById('original_amount').value = due.toFixed(2);
        }
        recalcPlan();
      }

      function recalcPlan() {
        const original = Number(document.getElementById('original_amount').value || 0);
        const type = document.getElementById('instalment_type').value;
        const start = document.getElementById('start_date').value;
        let instalment = 0;
        let pct = 0;
        if (type === 'percentage') {
          pct = Number(document.getElementById('payment_percentage').value || 0);
          instalment = original > 0 && pct > 0 ? Math.round(original * (pct / 100) * 100) / 100 : 0;
          document.getElementById('instalment_amount').value = instalment > 0 ? instalment.toFixed(2) : '';
        } else {
          instalment = Number(document.getElementById('instalment_amount').value || 0);
          pct = original > 0 && instalment > 0 ? Math.round((instalment / original) * 1000) / 10 : 0;
        }
        const preview = document.getElementById('planPreview');
        if (original <= 0 || instalment <= 0 || !start) {
          preview.textContent = 'Enter amounts to preview instalments and expected completion.';
          return;
        }
        const count = Math.max(1, Math.ceil(original / instalment));
        const startDate = new Date(start + 'T00:00:00');
        const endDate = new Date(startDate);
        endDate.setMonth(endDate.getMonth() + (count - 1));
        const endIso = endDate.toISOString().slice(0, 10);
        const endInput = document.getElementById('end_date');
        if (!endInput.dataset.touched) endInput.value = endIso;
        const monthly = original; // illustrative only when equal to one month salary
        preview.innerHTML =
          '<strong>Preview:</strong> ' + count + ' instalment(s) of <strong>R ' + instalment.toFixed(2) + '</strong>' +
          ' (' + pct.toFixed(1) + '% of original). Expected end <strong>' + endIso + '</strong>.' +
          '<br><span class="text-muted">Example month while active: basic salary + R ' + instalment.toFixed(2) +
          ' outstanding instalment = higher gross earnings; balance reduces as each instalment is settled.</span>';
      }

      document.getElementById('end_date').addEventListener('input', function () {
        this.dataset.touched = '1';
      });
      toggleType();
      fillOpenDue();
    </script>

  <?php elseif ($arrangement): ?>
    <?php
      $locked = pa_is_locked($arrangement);
      $payable = pa_is_payable($arrangement);
      $totalPaid = pa_total_paid($conn, (int) $arrangement['id']);
      $next = (float) $arrangement['next_instalment'];
      $exampleGross = round($monthlySalary + $next, 2);
    ?>

    <div class="stat-grid" style="grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); margin-bottom: 20px;">
      <div class="stat-card">
        <div>
          <div class="stat-label">Original amount due</div>
          <div class="stat-value">R <?= number_format((float) $arrangement['original_amount'], 2) ?></div>
        </div>
      </div>
      <div class="stat-card">
        <div>
          <div class="stat-label">Instalment amount</div>
          <div class="stat-value">R <?= number_format((float) $arrangement['instalment_amount'], 2) ?></div>
        </div>
      </div>
      <div class="stat-card">
        <div>
          <div class="stat-label">Outstanding balance</div>
          <div class="stat-value is-danger">R <?= number_format((float) $arrangement['outstanding_balance'], 2) ?></div>
        </div>
      </div>
      <div class="stat-card">
        <div>
          <div class="stat-label">Payment status</div>
          <div class="stat-value" style="font-size:1.1rem">
            <span class="badge <?= pa_status_badge_class($arrangement['status']) ?>">
              <?= htmlspecialchars(pa_status_label($arrangement['status'])) ?>
            </span>
          </div>
        </div>
      </div>
    </div>

    <div class="dashboard-grid">
      <div class="soft-card">
        <div class="soft-card-header">
          <span><?= htmlspecialchars($employeeName) ?></span>
          <code class="small"><?= htmlspecialchars($arrangement['employee_id']) ?></code>
        </div>
        <div class="soft-card-body">
          <dl class="row mb-0">
            <dt class="col-sm-5">Payment percentage</dt>
            <dd class="col-sm-7"><?= $arrangement['payment_percentage'] !== null
                ? number_format((float) $arrangement['payment_percentage'], 3) . '%'
                : '—' ?></dd>
            <dt class="col-sm-5">Instalment type</dt>
            <dd class="col-sm-7"><?= $arrangement['instalment_type'] === 'percentage' ? 'Percentage-based' : 'Fixed amount' ?></dd>
            <dt class="col-sm-5">Start date</dt>
            <dd class="col-sm-7"><?= htmlspecialchars($arrangement['start_date']) ?></dd>
            <dt class="col-sm-5">End date</dt>
            <dd class="col-sm-7"><?= htmlspecialchars($arrangement['end_date']) ?></dd>
            <dt class="col-sm-5">Planned instalments</dt>
            <dd class="col-sm-7"><?= (int) ($arrangement['instalment_count'] ?? 0) ?></dd>
            <dt class="col-sm-5">Total paid (history)</dt>
            <dd class="col-sm-7">R <?= number_format($totalPaid, 2) ?></dd>
            <dt class="col-sm-5">Open overdue (payslips)</dt>
            <dd class="col-sm-7">R <?= number_format($openDue, 2) ?></dd>
            <?php if (!empty($arrangement['notes'])): ?>
              <dt class="col-sm-5">Notes</dt>
              <dd class="col-sm-7"><?= nl2br(htmlspecialchars($arrangement['notes'])) ?></dd>
            <?php endif; ?>
            <?php if ($arrangement['status'] === 'cancelled' && !empty($arrangement['cancel_reason'])): ?>
              <dt class="col-sm-5">Cancel reason</dt>
              <dd class="col-sm-7 text-danger"><?= nl2br(htmlspecialchars($arrangement['cancel_reason'])) ?></dd>
            <?php endif; ?>
          </dl>

          <?php if ($payable && $next > 0): ?>
            <div class="alert alert-light border mt-3 mb-0">
              <strong>Monthly earnings while this arrangement runs</strong><br>
              Basic salary: R <?= number_format($monthlySalary, 2) ?><br>
              Outstanding salary instalment: R <?= number_format($next, 2) ?><br>
              <strong>Total gross earnings: R <?= number_format($exampleGross, 2) ?></strong>
              <div class="small text-muted mt-1">Outstanding balance decreases as each instalment is settled.</div>
            </div>
          <?php endif; ?>

          <?php if ($locked && in_array($arrangement['status'], ['approved', 'active'], true)): ?>
            <div class="alert alert-warning mt-3 mb-0">
              This arrangement is approved and locked. It cannot be silently altered.
              To change terms, cancel it with a reason and create a new arrangement.
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="soft-card">
        <div class="soft-card-header"><span>Actions</span></div>
        <div class="soft-card-body d-flex flex-column gap-3">
          <?php if ($arrangement['status'] === 'draft'): ?>
            <form method="POST" onsubmit="return confirm('Approve and lock this payment arrangement?');">
              <input type="hidden" name="arrangement_id" value="<?= (int) $arrangement['id'] ?>" />
              <button type="submit" name="approve_arrangement" class="btn btn-primary w-100">Approve arrangement</button>
            </form>
          <?php endif; ?>

          <?php if ($payable): ?>
            <form method="POST" class="border rounded p-3"
                  onsubmit="return confirm('Record this instalment and settle matching overdue?');">
              <input type="hidden" name="arrangement_id" value="<?= (int) $arrangement['id'] ?>" />
              <div class="mb-2 fw-semibold">Record instalment payment</div>
              <div class="mb-2">
                <label class="form-label small">Payment date</label>
                <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required />
              </div>
              <div class="mb-2">
                <label class="form-label small">Amount</label>
                <input type="number" step="0.01" min="0.01"
                       max="<?= htmlspecialchars(number_format(min($next, max($openDue, 0.01)), 2, '.', '')) ?>"
                       name="amount" class="form-control"
                       value="<?= htmlspecialchars(number_format(min($next, max($openDue, 0)), 2, '.', '')) ?>"
                       required />
                <div class="form-text">
                  Suggested instalment R <?= number_format($next, 2) ?>
                  · open overdue R <?= number_format($openDue, 2) ?>
                </div>
              </div>
              <div class="mb-2">
                <label class="form-label small">Notes</label>
                <input type="text" name="payment_notes" class="form-control" value="Arrangement instalment" />
              </div>
              <button type="submit" name="apply_instalment" class="btn btn-success w-100"
                      <?= $openDue <= 0 ? 'disabled' : '' ?>>
                Apply instalment
              </button>
            </form>
          <?php endif; ?>

          <?php if (in_array($arrangement['status'], ['draft', 'approved', 'active'], true)): ?>
            <form method="POST" class="border rounded p-3 border-danger-subtle"
                  onsubmit="return confirm('Cancel this arrangement? This requires a reason and is audited.');">
              <input type="hidden" name="arrangement_id" value="<?= (int) $arrangement['id'] ?>" />
              <div class="mb-2 fw-semibold text-danger">Explicit cancellation</div>
              <textarea name="cancel_reason" class="form-control mb-2" rows="2"
                        placeholder="Reason for cancellation (required)" required></textarea>
              <button type="submit" name="cancel_arrangement" class="btn btn-outline-danger w-100">Cancel arrangement</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if ($arrangement['status'] === 'draft'): ?>
      <div class="soft-card mt-3">
        <div class="soft-card-header"><span>Edit draft</span></div>
        <div class="soft-card-body">
          <form method="POST" class="row g-3">
            <input type="hidden" name="arrangement_id" value="<?= (int) $arrangement['id'] ?>" />
            <div class="col-md-3">
              <label class="form-label">Original amount</label>
              <input type="number" step="0.01" name="original_amount" class="form-control"
                     value="<?= htmlspecialchars(number_format((float) $arrangement['original_amount'], 2, '.', '')) ?>" required />
            </div>
            <div class="col-md-3">
              <label class="form-label">Type</label>
              <select name="instalment_type" class="form-select">
                <option value="fixed" <?= $arrangement['instalment_type'] === 'fixed' ? 'selected' : '' ?>>Fixed</option>
                <option value="percentage" <?= $arrangement['instalment_type'] === 'percentage' ? 'selected' : '' ?>>Percentage</option>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Percentage</label>
              <input type="number" step="0.001" name="payment_percentage" class="form-control"
                     value="<?= htmlspecialchars((string) ($arrangement['payment_percentage'] ?? '')) ?>" />
            </div>
            <div class="col-md-3">
              <label class="form-label">Instalment amount</label>
              <input type="number" step="0.01" name="instalment_amount" class="form-control"
                     value="<?= htmlspecialchars(number_format((float) $arrangement['instalment_amount'], 2, '.', '')) ?>" />
            </div>
            <div class="col-md-3">
              <label class="form-label">Start date</label>
              <input type="date" name="start_date" class="form-control"
                     value="<?= htmlspecialchars($arrangement['start_date']) ?>" required />
            </div>
            <div class="col-md-3">
              <label class="form-label">End date</label>
              <input type="date" name="end_date" class="form-control"
                     value="<?= htmlspecialchars($arrangement['end_date']) ?>" />
            </div>
            <div class="col-md-6">
              <label class="form-label">Notes</label>
              <input type="text" name="notes" class="form-control"
                     value="<?= htmlspecialchars((string) ($arrangement['notes'] ?? '')) ?>" />
            </div>
            <div class="col-12">
              <button type="submit" name="update_draft" class="btn btn-outline-primary">Update draft</button>
            </div>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <div class="soft-card mt-3">
      <div class="soft-card-header">
        <span>Payment history</span>
        <span class="small text-muted"><?= count($payments) ?> payment(s)</span>
      </div>
      <?php if (empty($payments)): ?>
        <div class="empty-state">
          <strong>No payments yet</strong>
          Instalments applied toward this arrangement will appear here.
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Date</th>
                <th>Amount</th>
                <th>Balance before</th>
                <th>Balance after</th>
                <th>Payslip</th>
                <th>Notes</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($payments as $p): ?>
                <tr>
                  <td><?= htmlspecialchars($p['payment_date']) ?></td>
                  <td class="fw-semibold">R <?= number_format((float) $p['amount'], 2) ?></td>
                  <td>R <?= number_format((float) $p['balance_before'], 2) ?></td>
                  <td>R <?= number_format((float) $p['balance_after'], 2) ?></td>
                  <td>
                    <?php if (!empty($p['payslip_id'])): ?>
                      <code>#<?= (int) $p['payslip_id'] ?></code>
                    <?php else: ?>—<?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars((string) ($p['notes'] ?? '')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
