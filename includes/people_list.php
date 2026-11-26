<?php
/**
 * Shared Employees / Interns list page.
 * Caller must set $peopleType to 'employee' or 'intern' before including.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/payslip_helpers.php';
require_once __DIR__ . '/payment_arrangements.php';
auth_require_admin();

pa_activate_due($conn);

header('Cache-Control: no-cache, no-store, must-revalidate');

$peopleType = employee_type_normalize($peopleType ?? 'employee', 'employee');
$labels = employee_type_labels($peopleType);
$success = null;
$error = null;

if (isset($_GET['added'])) {
    $success = $labels['singular'] . ' added.';
} elseif (isset($_GET['updated'])) {
    $success = $labels['singular'] . ' updated.';
}

$balanceAsOf = date('Y-m-d');
$rLatest = $conn->query('SELECT MAX(pay_period) AS d FROM payslips');
if ($rLatest && ($lr = $rLatest->fetch_assoc()) && !empty($lr['d'])) {
    $balanceAsOf = $lr['d'];
}
$balanceMonthLabel = date('M Y', strtotime($balanceAsOf));

if (isset($_POST['deactivate'])) {
    $userId = (int) $_POST['deactivate'];
    if ($userId > 0) {
        $oldStmt = $conn->prepare(
            'SELECT * FROM employees WHERE user_id = ? AND employment_type = ?'
        );
        $oldStmt->bind_param('is', $userId, $peopleType);
        $oldStmt->execute();
        $old = $oldStmt->get_result()->fetch_assoc();
        $oldStmt->close();

        if ($old) {
            $stmt = $conn->prepare('UPDATE employees SET is_active = 0 WHERE user_id = ? AND employment_type = ?');
            $stmt->bind_param('is', $userId, $peopleType);
            if ($stmt->execute()) {
                log_audit($conn, 'deactivate', 'employee', $old['employee_id'], $old, ['is_active' => 0]);
                $success = $labels['singular'] . ' deactivated.';
            } else {
                $error = 'Could not deactivate ' . strtolower($labels['singular']) . '.';
            }
            $stmt->close();
        } else {
            $error = $labels['singular'] . ' not found.';
        }
    }
}

if (isset($_POST['bulk_delete'])) {
    $selected = $_POST['user_ids'] ?? [];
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
        $error = 'Select at least one ' . strtolower($labels['singular']) . ' to delete.';
    } else {
        $deleted = 0;
        $failed = 0;
        $fetchStmt = $conn->prepare(
            'SELECT * FROM employees WHERE user_id = ? AND employment_type = ?'
        );
        $deleteStmt = $conn->prepare(
            'DELETE FROM employees WHERE user_id = ? AND employment_type = ?'
        );

        foreach ($ids as $userId) {
            $fetchStmt->bind_param('is', $userId, $peopleType);
            $fetchStmt->execute();
            $old = $fetchStmt->get_result()->fetch_assoc();
            if (!$old) {
                $failed++;
                continue;
            }

            $deleteStmt->bind_param('is', $userId, $peopleType);
            if ($deleteStmt->execute() && $deleteStmt->affected_rows > 0) {
                log_audit($conn, 'delete', 'employee', $old['employee_id'], $old, null);
                $deleted++;
            } else {
                $failed++;
            }
        }

        $fetchStmt->close();
        $deleteStmt->close();

        if ($deleted > 0) {
            $success = $deleted === 1
                ? '1 ' . strtolower($labels['singular']) . ' deleted.'
                : "{$deleted} " . strtolower($labels['plural']) . ' deleted.';
            if ($failed > 0) {
                $success .= " {$failed} could not be deleted.";
            }
        } else {
            $error = 'Could not delete the selected ' . strtolower($labels['plural']) . '.';
        }
    }
}

$arrangementBalances = pa_outstanding_by_employee($conn);

$people = [];
$listStmt = $conn->prepare(
    'SELECT e.* FROM employees e
     WHERE e.employment_type = ?
     ORDER BY e.is_active DESC, e.first_name, e.last_name'
);
$listStmt->bind_param('s', $peopleType);
$listStmt->execute();
$result = $listStmt->get_result();
while ($row = $result->fetch_assoc()) {
    $bal = payslip_period_balances($conn, $row['employee_id'], $balanceAsOf);
    $row['month_paid'] = (float) $bal['month_paid'];
    $row['month_remaining'] = (float) $bal['month_remaining'];
    $row['monthly_entitlement'] = (float) $bal['monthly'];
    $row['open_overdue'] = (float) $bal['open_overdue'];
    $row['arrangement_balance'] = (float) ($arrangementBalances[$row['employee_id']] ?? 0);
    $monthly = (float) $bal['monthly'];
    $row['month_pct'] = $monthly > 0 ? min(100, round(($row['month_paid'] / $monthly) * 100)) : 0;
    $people[] = $row;
}
$listStmt->close();

$pageTitle = $labels['plural'];
$pageEyebrow = 'People';
$addUrl = 'add_employee.php?type=' . urlencode($peopleType);
require __DIR__ . '/layout_start.php';
?>
  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <form method="POST" id="people-bulk-form">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>All <?= htmlspecialchars(strtolower($labels['plural'])) ?> (<?= count($people) ?>)</span>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <span class="small text-muted" id="bulk-selected-label" hidden>0 selected</span>
          <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllPeople(true)" <?= count($people) === 0 ? 'disabled' : '' ?>>Select all</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllPeople(false)" <?= count($people) === 0 ? 'disabled' : '' ?>>Clear</button>
          <button
            type="submit"
            name="bulk_delete"
            id="bulk-delete-btn"
            class="btn btn-sm btn-outline-danger"
            disabled
            onclick="return confirmBulkDelete()"
          >Delete selected</button>
          <a href="<?= htmlspecialchars($addUrl) ?>" class="btn btn-sm btn-primary"><?= htmlspecialchars($labels['add_label']) ?></a>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th style="width:2.5rem">
                <input
                  class="form-check-input"
                  type="checkbox"
                  id="select-all-people"
                  aria-label="Select all <?= htmlspecialchars(strtolower($labels['plural'])) ?>"
                  <?= count($people) === 0 ? 'disabled' : '' ?>
                  onchange="toggleAllPeople(this.checked)"
                />
              </th>
              <th>Name</th>
              <th>Position</th>
              <th>Month left salary (<?= htmlspecialchars($balanceMonthLabel) ?>)</th>
              <th>Outstanding</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($people) === 0): ?>
              <tr>
                <td colspan="7" class="text-center text-muted py-4">
                  No <?= htmlspecialchars(strtolower($labels['plural'])) ?> yet.
                  <a href="<?= htmlspecialchars($addUrl) ?>">Add the first <?= htmlspecialchars(strtolower($labels['singular'])) ?></a>
                </td>
              </tr>
            <?php endif; ?>
            <?php foreach ($people as $emp): ?>
              <?php
                $monthRemaining = (float) $emp['month_remaining'];
                $monthPct = (int) $emp['month_pct'];
                $openOverdue = (float) $emp['open_overdue'];
                $arrBal = (float) $emp['arrangement_balance'];
              ?>
              <tr>
                <td>
                  <input
                    class="form-check-input people-check"
                    type="checkbox"
                    name="user_ids[]"
                    value="<?= (int)$emp['user_id'] ?>"
                    aria-label="Select <?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?>"
                    onchange="updateBulkDeleteState()"
                  />
                </td>
                <td><?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?></td>
                <td><?= htmlspecialchars($emp['position'] ?? '') ?></td>
                <td style="min-width:140px">
                  <div class="fw-semibold <?= $monthRemaining <= 0 ? 'text-success' : '' ?>">
                    R <?= number_format($monthRemaining, 2) ?>
                  </div>
                  <div class="salary-progress" title="<?= $monthPct ?>% of month paid">
                    <span style="width: <?= $monthPct ?>%"></span>
                  </div>
                </td>
                <td style="min-width:120px">
                  <?php if ($openOverdue > 0.009 || $arrBal > 0.009): ?>
                    <div class="fw-semibold text-danger">R <?= number_format($openOverdue, 2) ?></div>
                    <?php if ($arrBal > 0.009): ?>
                      <div class="small">
                        <a href="payment_arrangements.php?status=open">Arr. R <?= number_format($arrBal, 2) ?></a>
                      </div>
                    <?php elseif ($openOverdue > 0.009): ?>
                      <div class="small">
                        <a href="payment_arrangement.php?new=1&amp;employee_id=<?= urlencode($emp['employee_id']) ?>">Arrange</a>
                      </div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-muted">R 0.00</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ((int)($emp['is_active'] ?? 1) === 1): ?>
                    <span class="badge text-bg-success">Active</span>
                  <?php else: ?>
                    <span class="badge text-bg-secondary">Inactive</span>
                  <?php endif; ?>
                </td>
                <td>
                  <a class="btn btn-sm btn-outline-primary" href="add_employee.php?edit=<?= (int)$emp['user_id'] ?>&amp;type=<?= urlencode($peopleType) ?>">Edit</a>
                  <?php if ((int)($emp['is_active'] ?? 1) === 1): ?>
                    <button
                      type="submit"
                      name="deactivate"
                      value="<?= (int)$emp['user_id'] ?>"
                      class="btn btn-sm btn-outline-danger"
                      onclick="return confirm('Deactivate this <?= htmlspecialchars(strtolower($labels['singular']), ENT_QUOTES) ?>?')"
                    >Deactivate</button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </form>
<script>
var peopleNounSingular = <?= json_encode(strtolower($labels['singular'])) ?>;
var peopleNounPlural = <?= json_encode(strtolower($labels['plural'])) ?>;

function peopleChecks() {
  return Array.prototype.slice.call(document.querySelectorAll('.people-check'));
}

function toggleAllPeople(checked) {
  peopleChecks().forEach(function (el) { el.checked = checked; });
  var master = document.getElementById('select-all-people');
  if (master) master.checked = checked;
  updateBulkDeleteState();
}

function updateBulkDeleteState() {
  var checks = peopleChecks();
  var selected = checks.filter(function (el) { return el.checked; }).length;
  var btn = document.getElementById('bulk-delete-btn');
  var label = document.getElementById('bulk-selected-label');
  var master = document.getElementById('select-all-people');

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

function confirmBulkDelete() {
  var selected = peopleChecks().filter(function (el) { return el.checked; }).length;
  if (selected === 0) return false;
  var noun = selected === 1 ? peopleNounSingular : peopleNounPlural;
  return confirm(
    'Permanently delete ' + selected + ' ' + noun + '? Their payslips will also be removed. This cannot be undone.'
  );
}

updateBulkDeleteState();
</script>
<?php require __DIR__ . '/layout_end.php'; ?>
