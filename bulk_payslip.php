<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/mailer.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$success = null;
$error = null;
$warnings = [];
$peopleType = employee_type_normalize(
    $_POST['people_type'] ?? $_GET['people_type'] ?? 'intern',
    'intern'
);
$peopleLabels = employee_type_labels($peopleType);

if (isset($_POST['bulk_save'])) {
    $selected = $_POST['employee_ids'] ?? [];
    $payPeriod = trim($_POST['pay_period'] ?? '');
    $gross = floatval($_POST['gross_salary'] ?? 0);
    $overtime = floatval($_POST['overtime'] ?? 0);
    $travel = floatval($_POST['travel_allowance'] ?? 0);
    $medical = floatval($_POST['medical_aid'] ?? 0);
    $paye = floatval($_POST['paye'] ?? 0);
    $uif = floatval($_POST['uif'] ?? 0);
    $advance = floatval($_POST['advance_salary'] ?? 0);
    $otherDeductions = floatval($_POST['other_deductions'] ?? 0);
    $workDefaults = payslip_work_time_defaults();
    $standardWorkingDays = floatval($_POST['standard_working_days'] ?? $workDefaults['standard_working_days']);
    $standardWorkingHours = floatval($_POST['standard_working_hours'] ?? $workDefaults['standard_working_hours']);
    $hoursWorked = floatval($_POST['hours_worked'] ?? $workDefaults['hours_worked']);
    $overtimeHours = floatval($_POST['overtime_hours'] ?? $workDefaults['overtime_hours']);
    $overtimeHolidayHours = floatval($_POST['overtime_holiday_hours'] ?? $workDefaults['overtime_holiday_hours']);
    $nightShifts = floatval($_POST['night_shifts'] ?? $workDefaults['night_shifts']);
    $leaveDays = floatval($_POST['leave_days'] ?? $workDefaults['leave_days']);
    $alsoEmail = !empty($_POST['also_email']);

    if (empty($selected) || $payPeriod === '') {
        $error = 'Select at least one ' . strtolower($peopleLabels['singular']) . ' and a pay period.';
    } else {
        $created = 0;
        $updated = 0;
        $savedPayslipIds = [];
        $nameMap = [];
        $idsForNames = array_values(array_filter(array_map('trim', $selected)));
        if ($idsForNames) {
            $placeholders = implode(',', array_fill(0, count($idsForNames), '?'));
            $types = str_repeat('s', count($idsForNames));
            $nameStmt = $conn->prepare(
                "SELECT employee_id, first_name, last_name FROM employees WHERE employee_id IN ($placeholders)"
            );
            if ($nameStmt) {
                $nameStmt->bind_param($types, ...$idsForNames);
                $nameStmt->execute();
                $nameRes = $nameStmt->get_result();
                while ($nr = $nameRes->fetch_assoc()) {
                    $nameMap[(string) $nr['employee_id']] = trim(
                        ($nr['first_name'] ?? '') . ' ' . ($nr['last_name'] ?? '')
                    );
                }
                $nameStmt->close();
            }
        }
        foreach ($selected as $employeeId) {
            $employeeId = trim($employeeId);
            if ($employeeId === '') {
                continue;
            }

            // Bulk pays full entitlement this month (no shortfall). Does not clear prior overdue.
            // Existing slip for same employee/month is updated instead of duplicated.
            $amountPaid = $gross + $overtime + $travel;
            $insert = payslip_insert($conn, [
                'employee_id' => $employeeId,
                'pay_period' => $payPeriod,
                'gross_salary' => $gross,
                'overtime' => $overtime,
                'travel_allowance' => $travel,
                'amount_paid' => $amountPaid,
                'medical_aid' => $medical,
                'paye' => $paye,
                'uif' => $uif,
                'advance_salary' => $advance,
                'other_deductions' => $otherDeductions,
                'standard_working_days' => $standardWorkingDays,
                'standard_working_hours' => $standardWorkingHours,
                'hours_worked' => $hoursWorked,
                'overtime_hours' => $overtimeHours,
                'overtime_holiday_hours' => $overtimeHolidayHours,
                'night_shifts' => $nightShifts,
                'leave_days' => $leaveDays,
            ]);

            if ($insert['ok']) {
                $wasUpdate = !empty($insert['updated']);
                if ($wasUpdate) {
                    $updated++;
                } else {
                    $created++;
                }
                $savedPayslipIds[] = (int) $insert['payslip_id'];
                log_audit($conn, $wasUpdate ? 'update' : 'create', 'payslip', (string) $insert['payslip_id'], null, [
                    'employee_id' => $employeeId,
                    'employee_name' => $nameMap[$employeeId] ?? '',
                    'pay_period' => $payPeriod,
                    'net_salary' => $insert['net_salary'],
                    'payment_status' => $insert['payment_status'],
                    'bulk' => true,
                    'updated' => $wasUpdate,
                ]);
            } else {
                $empLabel = $nameMap[$employeeId] ?? $employeeId;
                $warnings[] = "Failed {$empLabel}: " . $insert['error'];
            }
        }
        $parts = [];
        if ($created > 0) {
            $parts[] = "created {$created}";
        }
        if ($updated > 0) {
            $parts[] = "updated {$updated}";
        }
        $success = empty($parts)
            ? 'No payslips saved.'
            : 'Payslips ' . implode(', ', $parts) . '.';

        if ($alsoEmail && !empty($savedPayslipIds)) {
            $bulkEmail = payslip_send_emails_bulk($conn, $savedPayslipIds);
            foreach ($bulkEmail['warnings'] as $w) {
                $warnings[] = $w;
            }
            if ($bulkEmail['sent'] > 0) {
                $success .= $bulkEmail['sent'] === 1
                    ? ' 1 emailed.'
                    : " {$bulkEmail['sent']} emailed.";
            }
            if ($bulkEmail['failed'] > 0) {
                $success .= " {$bulkEmail['failed']} email(s) failed.";
            }
        }
    }
}

// Load employees after saves so Remaining / overdue reflect the latest data.
$balanceAsOf = date('Y-m-d');
$rLatest = $conn->query('SELECT MAX(pay_period) AS d FROM payslips');
if ($rLatest && ($lr = $rLatest->fetch_assoc()) && !empty($lr['d'])) {
    $balanceAsOf = $lr['d'];
}
$balanceMonthLabel = date('M Y', strtotime($balanceAsOf));

$employees = [];
$empStmt = $conn->prepare(
    "SELECT user_id, employee_id, first_name, last_name
     FROM employees
     WHERE COALESCE(is_active,1)=1 AND employment_type = ?
     ORDER BY first_name, last_name"
);
if ($empStmt) {
    $empStmt->bind_param('s', $peopleType);
    $empStmt->execute();
    $result = $empStmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row['carried_due'] = payslip_get_carried_due($conn, $row['employee_id']);
        $bal = payslip_period_balances($conn, $row['employee_id'], $balanceAsOf);
        $row['month_remaining'] = $bal['month_remaining'];
        $employees[] = $row;
    }
    $empStmt->close();
}
$pageTitle = 'Bulk Payslips';
$pageEyebrow = 'Payroll';
require __DIR__ . '/includes/layout_start.php';
?>
  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php foreach ($warnings as $w): ?>
    <div class="alert alert-warning py-2"><?= htmlspecialchars($w) ?></div>
  <?php endforeach; ?>

  <form method="POST">
    <input type="hidden" name="people_type" value="<?= htmlspecialchars($peopleType) ?>" />
    <div class="card mb-3">
      <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
        <span class="fw-semibold">People type</span>
        <div class="d-flex gap-2">
          <a class="btn btn-sm <?= $peopleType === 'employee' ? 'btn-primary' : 'btn-outline-primary' ?>"
             href="bulk_payslip.php?people_type=employee">Employees</a>
          <a class="btn btn-sm <?= $peopleType === 'intern' ? 'btn-primary' : 'btn-outline-primary' ?>"
             href="bulk_payslip.php?people_type=intern">Interns</a>
        </div>
      </div>
    </div>
    <div class="card mb-4">
      <div class="card-header">Shared amounts</div>
      <div class="card-body row g-3">
        <div class="col-md-3">
          <label class="form-label">Pay period</label>
          <input type="date" name="pay_period" class="form-control" required value="<?= date('Y-m-d') ?>" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Gross salary</label>
          <input type="number" step="0.01" name="gross_salary" class="form-control" value="3800.00" required />
        </div>
        <div class="col-md-3">
          <label class="form-label">Overtime</label>
          <input type="number" step="0.01" name="overtime" class="form-control" value="0.00" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Travel allowance</label>
          <input type="number" step="0.01" name="travel_allowance" class="form-control" value="0.00" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Medical aid</label>
          <input type="number" step="0.01" name="medical_aid" class="form-control" value="0.00" />
        </div>
        <div class="col-md-3">
          <label class="form-label">PAYE</label>
          <input type="number" step="0.01" name="paye" class="form-control" value="0.00" />
        </div>
        <div class="col-md-3">
          <label class="form-label">UIF</label>
          <input type="number" step="0.01" name="uif" class="form-control" value="0.00" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Advance salary</label>
          <input type="number" step="0.01" name="advance_salary" class="form-control" value="0.00" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Other deductions</label>
          <input type="number" step="0.01" name="other_deductions" class="form-control" value="0.00" title="Any deduction not listed above (default R0)" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Standard working days</label>
          <input type="number" step="0.01" name="standard_working_days" class="form-control" value="21" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Standard working hours / day</label>
          <input type="number" step="0.01" name="standard_working_hours" class="form-control" value="9" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Hours worked</label>
          <input type="number" step="0.01" name="hours_worked" class="form-control" value="9" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Overtime hours</label>
          <input type="number" step="0.01" name="overtime_hours" class="form-control" value="0" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Overtime in holidays</label>
          <input type="number" step="0.01" name="overtime_holiday_hours" class="form-control" value="0" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Night shifts</label>
          <input type="number" step="0.01" name="night_shifts" class="form-control" value="0" />
        </div>
        <div class="col-md-3">
          <label class="form-label">Leave days</label>
          <input type="number" step="0.01" name="leave_days" class="form-control" value="1" />
        </div>
        <div class="col-12">
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="also_email" value="1" id="also_email" />
            <label class="form-check-label" for="also_email">
              Also email payslip PDFs to selected <?= htmlspecialchars(strtolower($peopleLabels['plural'])) ?> after generating
            </label>
          </div>
          <button type="submit" name="bulk_save" class="btn btn-sm btn-primary" onclick="return confirm(document.getElementById('also_email').checked ? 'Generate payslips and email them to selected <?= htmlspecialchars(strtolower($peopleLabels['plural']), ENT_QUOTES) ?>?' : 'Generate payslips for selected <?= htmlspecialchars(strtolower($peopleLabels['plural']), ENT_QUOTES) ?>?')">Generate Payslips</button>
        </div>
      </div>
    </div>

    <div class="card mb-4">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span>Select <?= htmlspecialchars(strtolower($peopleLabels['plural'])) ?> (<?= count($employees) ?>)</span>
        <div>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleAll(true)" <?= count($employees) === 0 ? 'disabled' : '' ?>>Select all</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAll(false)" <?= count($employees) === 0 ? 'disabled' : '' ?>>Clear</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead>
            <tr>
              <th></th>
              <th>Name</th>
              <th>Month left salary (<?= htmlspecialchars($balanceMonthLabel) ?>)</th>
              <th>Open overdue</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($employees) === 0): ?>
              <tr>
                <td colspan="4" class="text-center text-muted py-4">
                  No active <?= htmlspecialchars(strtolower($peopleLabels['plural'])) ?> found.
                </td>
              </tr>
            <?php endif; ?>
            <?php foreach ($employees as $emp): ?>
              <tr>
                <td>
                  <input class="form-check-input emp-check" type="checkbox" name="employee_ids[]" value="<?= htmlspecialchars($emp['employee_id']) ?>" />
                </td>
                <td><?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?></td>
                <td class="fw-semibold">R <?= number_format((float)$emp['month_remaining'], 2) ?></td>
                <td><?= number_format((float)$emp['carried_due'], 2) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </form>
<script>
function toggleAll(checked) {
  document.querySelectorAll('.emp-check').forEach(function (el) { el.checked = checked; });
}
</script>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
