<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/payment_arrangements.php';
auth_require_admin();

pa_activate_due($conn);

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

$success_msg = null;
$error_msg = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_payslip'])) {
    $employee_user_id = (int) $_POST['employee_user_id'];
    $gross_salary = floatval($_POST['gross_salary']);
    $overtime = floatval($_POST['overtime']);
    $travel = floatval($_POST['travel']);
    // Amount actually paid this month. Any gap vs gross(+OT+travel) becomes overdue.
    $amount_paid = isset($_POST['amount_paid'])
        ? floatval($_POST['amount_paid'])
        : max(0, $gross_salary + $overtime + $travel - floatval($_POST['salary_due'] ?? 0));
    $medical = floatval($_POST['medical']);
    $paye = floatval($_POST['paye']);
    $uif = floatval($_POST['uif']);
    $advance = floatval($_POST['advance']);
    $other_deductions = floatval($_POST['other_deductions'] ?? 0);
    $pay_period = $_POST['pay_period'];
    $workDefaults = payslip_work_time_defaults();
    $standard_working_days = floatval($_POST['standard_working_days'] ?? $workDefaults['standard_working_days']);
    $standard_working_hours = floatval($_POST['standard_working_hours'] ?? $workDefaults['standard_working_hours']);
    $hours_worked = floatval($_POST['hours_worked'] ?? $workDefaults['hours_worked']);
    $overtime_hours = floatval($_POST['overtime_hours'] ?? $workDefaults['overtime_hours']);
    $overtime_holiday_hours = floatval($_POST['overtime_holiday_hours'] ?? $workDefaults['overtime_holiday_hours']);
    $night_shifts = floatval($_POST['night_shifts'] ?? $workDefaults['night_shifts']);
    $leave_days = floatval($_POST['leave_days'] ?? $workDefaults['leave_days']);

    $stmt = $conn->prepare("SELECT employee_id, first_name, last_name FROM employees WHERE user_id = ?");
    $stmt->bind_param("i", $employee_user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $employee = $result->fetch_assoc();
        $employee_id = $employee['employee_id'];
        $employee_name = trim(($employee['first_name'] ?? '') . ' ' . ($employee['last_name'] ?? ''));

        $insert = payslip_insert($conn, [
            'employee_id' => $employee_id,
            'pay_period' => $pay_period,
            'gross_salary' => $gross_salary,
            'overtime' => $overtime,
            'travel_allowance' => $travel,
            'amount_paid' => $amount_paid,
            'medical_aid' => $medical,
            'paye' => $paye,
            'uif' => $uif,
            'advance_salary' => $advance,
            'other_deductions' => $other_deductions,
            'standard_working_days' => $standard_working_days,
            'standard_working_hours' => $standard_working_hours,
            'hours_worked' => $hours_worked,
            'overtime_hours' => $overtime_hours,
            'overtime_holiday_hours' => $overtime_holiday_hours,
            'night_shifts' => $night_shifts,
            'leave_days' => $leave_days,
        ]);

        if ($insert['ok']) {
            $shortfall = (float) $insert['salary_due'];
            $openDue = payslip_get_carried_due($conn, $employee_id);
            $bal = payslip_period_balances($conn, $employee_id, $pay_period);
            $wasUpdate = !empty($insert['updated']);
            log_audit($conn, $wasUpdate ? 'update' : 'create', 'payslip', (string) $insert['payslip_id'], null, [
                'employee_id' => $employee_id,
                'employee_name' => $employee_name !== '' ? $employee_name : ($_POST['employee_name'] ?? ''),
                'pay_period' => $pay_period,
                'amount_paid' => $amount_paid,
                'net_salary' => $insert['net_salary'],
                'salary_due' => $shortfall,
                'payment_status' => $insert['payment_status'],
                'month_remaining' => $bal['month_remaining'],
                'updated' => $wasUpdate,
            ]);
            $extra = '';
            if ($shortfall > 0) {
                $extra .= ' · unpaid R' . number_format($shortfall, 2) . ' added to overdue';
            }

            // Optionally settle this month's arrangement instalment with the payslip.
            $applyInstalment = !empty($_POST['apply_arrangement_instalment']);
            $arrangementId = (int) ($_POST['arrangement_id'] ?? 0);
            if ($applyInstalment && $arrangementId > 0) {
                $arrBefore = pa_get($conn, $arrangementId);
                $instAmount = isset($_POST['arrangement_instalment_amount'])
                    ? (float) $_POST['arrangement_instalment_amount']
                    : ($arrBefore['next_instalment'] ?? 0);
                $instResult = pa_apply_payment(
                    $conn,
                    $arrangementId,
                    $instAmount,
                    $pay_period,
                    isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
                    'Outstanding salary instalment with monthly payslip'
                );
                if ($instResult['ok']) {
                    log_audit($conn, 'instalment', 'payment_arrangement', (string) $arrangementId, [
                        'outstanding_balance' => $arrBefore['outstanding_balance'] ?? null,
                    ], [
                        'employee_id' => $employee_id,
                        'employee_name' => $employee_name,
                        'paid' => $instResult['paid'],
                        'balance_before' => $instResult['balance_before'],
                        'balance_after' => $instResult['balance_after'],
                        'payslip_id' => $instResult['payslip_id'],
                        'via' => 'full_payslip',
                    ]);
                    $extra .= ' · outstanding instalment R' . number_format((float) $instResult['paid'], 2)
                        . ' settled (arrangement balance R' . number_format((float) $instResult['balance_after'], 2) . ')';
                    $openDue = (float) ($instResult['open_overdue_remaining'] ?? payslip_get_carried_due($conn, $employee_id));
                } else {
                    $extra .= ' · instalment not applied: ' . ($instResult['error'] ?? 'error');
                }
            }

            if ($openDue > 0) {
                $extra .= ' · open overdue R' . number_format($openDue, 2) . ' (settle via Arrangements)';
            }
            $extra .= ' · month left R' . number_format($bal['month_remaining'], 2);
            $actionLabel = $wasUpdate ? 'updated' : 'saved';
            $success_msg = "Payslip {$actionLabel} for " . $_POST['employee_name']
                . " (status: " . $insert['payment_status'] . ", paid R" . number_format((float) $insert['salary_paid'], 2) . ")"
                . $extra;
        } else {
            $error_msg = "Error saving payslip: " . $insert['error'];
        }
    } else {
        $error_msg = "Employee not found!";
    }
}

$balanceAsOf = date('Y-m-d');
$rLatestYear = $conn->query('SELECT MAX(pay_period) AS d FROM payslips');
if ($rLatestYear && ($ly = $rLatestYear->fetch_assoc()) && !empty($ly['d'])) {
    $balanceAsOf = $ly['d'];
}
$balanceMonthLabel = date('M Y', strtotime($balanceAsOf));

$peopleType = employee_type_normalize(
    $_POST['people_type'] ?? $_GET['people_type'] ?? 'intern',
    'intern'
);
$peopleLabels = employee_type_labels($peopleType);

$employees = [];
$empStmt = $conn->prepare(
    "SELECT user_id, employee_id, first_name, last_name, position, address, contact_no
     FROM employees
     WHERE COALESCE(is_active,1)=1 AND employment_type = ?
     ORDER BY first_name, last_name"
);
if ($empStmt) {
    $empStmt->bind_param('s', $peopleType);
    $empStmt->execute();
    $result = $empStmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $bal = payslip_period_balances($conn, $row['employee_id'], $balanceAsOf);
        $employees[$row['user_id']] = [
            'employee_id' => $row['employee_id'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'position' => $row['position'],
            'address' => $row['address'],
            'contact' => $row['contact_no'],
            'monthly_entitlement' => $bal['monthly'],
            'month_paid' => $bal['month_paid'],
            'month_remaining' => $bal['month_remaining'],
            'month_label' => $bal['month_label'],
        ];
    }
    $empStmt->close();
} else {
    $error = "Error fetching " . strtolower($peopleLabels['plural']) . ": " . $conn->error;
}
?>

<?php
$pageTitle = 'Create Payslip';
$pageEyebrow = 'Payroll';
$hidePageTitle = true;
require __DIR__ . '/includes/layout_start.php';
?>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
  <style>
    .payslip-builder-wrap {
      --primary-color: #2c3e50;
      --secondary-color: #3498db;
      --accent-color: #e74c3c;
      --light-gray: #f5f7fa;
      --border-color: #e2e8f0;
      --text-color: #2d3748;
      --shadow: 0 2px 8px rgba(26,32,44,0.05);
      color: var(--text-color);
      line-height: 1.4;
      font-size: 14px;
    }

    .payslip-builder-wrap .container {
      background: transparent;
      padding: 20px;
      max-width: 980px;
      margin: 0 auto;
      box-shadow: none;
      border-radius: 16px;
      border: none;
    }

    /* Header navigation */
    .header-nav {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
      padding-bottom: 10px;
      border-bottom: 1px solid var(--border-color);
    }

    .user-info {
      font-size: 0.9rem;
      color: var(--primary-color);
    }

    .nav-buttons {
      display: flex;
      gap: 10px;
    }

    /* Download button */
    .download-btn {
      background: var(--secondary-color);
      color: #fff;
      padding: 8px 14px;
      border-radius: 5px;
      font-size: 0.9rem;
      cursor: pointer;
      border: none;
      transition: background 0.3s;
      text-decoration: none;
      display: inline-block;
      margin-right: 10px;
    }
    .download-btn:hover {
      background: #217dbb;
    }

    .save-btn {
      background: #28a745;
      color: #fff;
      padding: 8px 14px;
      border-radius: 5px;
      font-size: 0.9rem;
      cursor: pointer;
      border: none;
      transition: background 0.3s;
      text-decoration: none;
      display: inline-block;
    }
    .save-btn:hover {
      background: #218838;
    }

    .btn-secondary {
      background: #6c757d;
      color: #fff;
      padding: 8px 14px;
      border-radius: 5px;
      font-size: 0.9rem;
      cursor: pointer;
      border: none;
      transition: background 0.3s;
      text-decoration: none;
      display: inline-block;
    }
    .btn-secondary:hover {
      background: #545b62;
    }

    /* Company header layout */
    .company-header {
      margin-bottom: 15px;
    }

    .company-name {
      font-size: 1.6rem;
      font-weight: 700;
      color: var(--primary-color);
      margin-bottom: 8px;
      text-align: center;
    }

    .address {
      text-align: left;
      font-size: 0.9rem;
      color: #555;
      margin-bottom: 10px;
      line-height: 1.3;
    }
    .address a {
      color: var(--secondary-color);
      text-decoration: none;
    }

    /* Flex container for header with logo aligned right */
    .header-flex {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 15px;
    }

    h1 {
      color: var(--primary-color);
      font-weight: 600;
      padding-bottom: 10px;
      border-bottom: 2px solid var(--secondary-color);
      font-size: 1.5rem;
      width: 100%;
    }
    h1.center {
      text-align: center;
      margin-bottom: 20px;
    }

    /* Employee info */
    .employee-info {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 12px;
      margin-bottom: 20px;
      background: var(--light-gray);
      padding: 15px;
      border-radius: 5px;
    }
    label {
      font-weight: 600;
      display: block;
      margin-bottom: 5px;
      color: var(--primary-color);
      font-size: 0.85rem;
    }
    select, input[type="text"], input[type="number"], input[type="date"] {
      width: 100%;
      padding: 7px 9px;
      border: 1px solid var(--border-color);
      border-radius: 3px;
      font-size: 0.9rem;
      margin-bottom: 1px;
    }
    select:focus, input:focus {
      border-color: var(--secondary-color);
      outline: none;
      box-shadow: 0 0 0 2px rgba(52, 152, 219, 0.2);
    }

    table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 15px;
      font-size: 0.9rem;
    }
    th, td {
      border: 1px solid var(--border-color);
      padding: 8px 10px;
      text-align: left;
    }
    th { background-color: var(--primary-color); color: white; }
    tr:nth-child(even) { background-color: var(--light-gray); }

    .section-title {
      font-weight: 600;
      margin: 15px 0 10px;
      color: var(--primary-color);
      font-size: 1rem;
      border-bottom: 1px solid var(--border-color);
    }

    .net-row th {
      background-color: var(--secondary-color);
      color: #fff;
      font-size: 1rem;
      text-align: right;
    }
    .net-row td input {
      font-weight: 700;
      color: var(--accent-color);
      font-size: 1.1rem;
      border: none;
      background: transparent;
      width: 100%;
    }

    /* Style for the logo container to align right */
    .logo-container {
      display: flex;
      justify-content: flex-end; 
      align-items: center;
    }

    /* Center the header text */
    h1.center {
      text-align: center;
    }

    .alert {
      padding: 10px;
      margin-bottom: 15px;
      border-radius: 4px;
    }
    .alert-danger {
      background-color: #f8d7da;
      color: #721c24;
      border: 1px solid #f5c6cb;
    }
    .alert-success {
      background-color: #d4edda;
      color: #155724;
      border: 1px solid #c3e6cb;
    }

    .button-group {
      margin-bottom: 15px;
    }

    .hidden-form {
      display: none;
    }

    /* Generated date styling */
    .generated-date {
      text-align: right;
      margin-top: 25px;
      padding-top: 12px;
      border-top: 1px solid var(--border-color);
      font-size: 0.9rem;
      color: #666;
      font-style: italic;
    }

    .date-input-container {
      display: flex;
      align-items: center;
      gap: 10px;
      justify-content: flex-end;
      margin-top: 25px;
      padding-top: 12px;
      border-top: 1px solid var(--border-color);
    }

    .date-input-container label {
      margin-bottom: 0;
      font-weight: 600;
      color: var(--primary-color);
    }

    .date-input-container input {
      width: auto;
      min-width: 150px;
    }
  </style>
  <p class="page-eyebrow">Payroll</p>
  <h1 class="page-title">Create Payslip</h1>
  <div class="payslip-builder-wrap">
  <div class="container" id="salaryContainer">

    <!-- Alerts -->
    <?php if(isset($error_msg)): ?>
        <div class='alert alert-danger'><?php echo $error_msg; ?></div>
    <?php endif; ?>
    <?php if(isset($success_msg)): ?>
        <div class='alert alert-success'><?php echo $success_msg; ?></div>
    <?php endif; ?>

    <!-- Button Group -->
    <div class="button-group">
      <button class="download-btn" onclick="downloadPDF()">Download PDF</button>
      <button class="save-btn" onclick="savePayslip()">Save Payslip to Database</button>
    </div>

    <!-- Hidden form for saving payslip data -->
    <form id="payslipForm" method="POST" class="hidden-form">
      <input type="hidden" name="save_payslip" value="1">
      <input type="hidden" name="people_type" value="<?= htmlspecialchars($peopleType) ?>">
      <input type="hidden" name="employee_user_id" id="formEmployeeUserId">
      <input type="hidden" name="employee_name" id="formEmployeeName">
      <input type="hidden" name="gross_salary" id="formGrossSalary">
      <input type="hidden" name="overtime" id="formOvertime">
      <input type="hidden" name="travel" id="formTravel">
      <input type="hidden" name="amount_paid" id="formAmountPaid">
      <input type="hidden" name="medical" id="formMedical">
      <input type="hidden" name="paye" id="formPaye">
      <input type="hidden" name="uif" id="formUif">
      <input type="hidden" name="advance" id="formAdvance">
      <input type="hidden" name="other_deductions" id="formOtherDeductions">
      <input type="hidden" name="standard_working_days" id="formStandardWorkingDays">
      <input type="hidden" name="standard_working_hours" id="formStandardWorkingHours">
      <input type="hidden" name="hours_worked" id="formHoursWorked">
      <input type="hidden" name="overtime_hours" id="formOvertimeHours">
      <input type="hidden" name="overtime_holiday_hours" id="formOvertimeHolidayHours">
      <input type="hidden" name="night_shifts" id="formNightShifts">
      <input type="hidden" name="leave_days" id="formLeaveDays">
      <input type="hidden" name="pay_period" id="formPayPeriod">
      <input type="hidden" name="apply_arrangement_instalment" id="formApplyArrangement" value="0">
      <input type="hidden" name="arrangement_id" id="formArrangementId" value="">
      <input type="hidden" name="arrangement_instalment_amount" id="formArrangementAmount" value="">
    </form>

    <!-- Company header with name and header flex container -->
    <div class="company-header">
      <div class="company-name">INNOVATIVE KNOWLEDGE WORX</div>
      
      <!-- Flex container for address and logo -->
      <div class="header-flex">
        <div class="address">
          484 Hilda, Hatfield, Pretoria, Gauteng<br>
          Phone: 012 667 5849 &nbsp;|&nbsp; Fax: 086 403 7914<br>
          <a href="http://www.ikworx.co.za" target="_blank">www.ikworx.co.za</a><br>
          <a href="mailto:info@ikworx.co.za">info@ikworx.co.za</a>
        </div>
        <div class="logo-container">
          <img class="img-fluid" src="./logo.jpg" width="100" alt="Company Logo">
        </div>
      </div>
    </div>

    <!-- Title -->
    <div class="header-container">
      <h1 class="center">Employee Payslip</h1>
    </div>

    <?php if (isset($error)): ?>
      <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- People type filter -->
    <div class="employee-info" style="margin-bottom:12px">
      <div>
        <label>People type</label>
        <div class="d-flex gap-2 flex-wrap">
          <a class="btn btn-sm <?= $peopleType === 'employee' ? 'btn-primary' : 'btn-outline-primary' ?>"
             href="full_payslip.php?people_type=employee">Employees</a>
          <a class="btn btn-sm <?= $peopleType === 'intern' ? 'btn-primary' : 'btn-outline-primary' ?>"
             href="full_payslip.php?people_type=intern">Interns</a>
        </div>
      </div>
    </div>

    <!-- Employee Info -->
    <div class="employee-info">
      <div>
        <label>Name of <?= htmlspecialchars($peopleLabels['singular']) ?></label>
        <select id="employeeName" onchange="populateEmployeeDetails()">
          <option value="">-- Select <?= htmlspecialchars($peopleLabels['singular']) ?> --</option>
          <?php
          foreach ($employees as $user_id => $emp) {
              $name = htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']);
              echo "<option value=\"$user_id\">$name</option>";
          }
          ?>
        </select>
      </div>
      <div><label>ID No</label><input type="text" id="employeeID" readonly></div>
      <div><label>Position</label><input type="text" id="position" readonly></div>
      <div><label>Physical Address</label><input type="text" id="address" readonly></div>
      <div><label>Contact No</label><input type="text" id="contactNo" readonly></div>
      <div><label>Monthly salary</label><input type="text" id="monthlySalary" readonly></div>
      <div><label>Month left (salary)</label><input type="text" id="monthRemaining" readonly style="font-weight:700;color:#2b6cb0" title="Monthly salary minus normal salary paid this month (overdue settled separately)"></div>
      <div><label>Open overdue</label><input type="text" id="openOverdue" readonly style="font-weight:700;color:#c05621" title="Tracked separately — settle via Arrangements"></div>
      <div style="grid-column:1 / -1">
        <label>Payment arrangement</label>
        <div id="arrangementBox" class="note" style="padding:10px 12px;background:#fff8e1;border:1px solid #f6e05e;border-radius:8px;display:none">
          <div id="arrangementSummary" style="margin-bottom:8px"></div>
          <label style="display:flex;align-items:center;gap:8px;font-weight:600;margin:0">
            <input type="checkbox" id="applyArrangementInstalment" />
            Include outstanding salary instalment with this payslip
          </label>
          <div id="arrangementEarnings" class="small text-muted" style="margin-top:6px"></div>
        </div>
        <div id="arrangementNone" class="note" style="color:#666;font-size:12px">No active payment arrangement for this person.</div>
      </div>
    </div>

    <!-- Salary Tables -->
    <table>
      <tr><th>Description</th><th>Days</th><th>Description</th><th>Amount (ZAR)</th></tr>
      <tr><td>Standard Working Days in a Month</td><td><input type="number" id="standardWorkingDays" step="0.01" value="21"></td><td>Total Gross</td><td><input type="number" id="gross" value="3800.00" oninput="calculateNet()"></td></tr>
      <tr><td>Standard Working Hours on Daily Basis</td><td><input type="number" id="standardWorkingHours" step="0.01" value="9"></td><td>Salary of overtime working</td><td><input type="number" id="overtime" value="0.00" oninput="calculateNet()"></td></tr>
    </table>

    <div class="section-title">Salary Paid</div>
    <table>
      <tr>
        <th>Pending Balance</th>
        <th>Travel</th>
        <th>Salary Paid</th>
      </tr>
      <tr>
        <td><input type="number" id="salaryDue" value="0.00" step="0.01" readonly style="background:#fff8e1;font-weight:700;color:#c05621" title="Goes to overdue (auto)"></td>
        <td><input type="number" id="travel" value="0.00" step="0.01" oninput="calculateNet()"></td>
        <td><input type="number" id="amountPaid" value="3800.00" step="0.01" oninput="calculateNet()" title="What is actually being paid this month"></td>
      </tr>
    </table>
    <p class="note" style="margin:6px 0 12px;color:#666;font-size:12px">
      Entitlement = Gross + Overtime + Travel. If <strong>Amount paid</strong> is less, the difference is overdue
      and can only be settled through a <a href="payment_arrangements.php">payment arrangement</a>.
    </p>

    <div class="section-title">Computation of Gross Salary</div>
    <table>
      <tr><td>Hours worked</td><td><input type="number" id="hoursWorked" step="0.01" value="9"></td>
          <td>Medical Aid</td><td><input type="number" id="medical" value="0.00" oninput="calculateNet()"></td></tr>
      <tr><td>Overtime hours</td><td><input type="number" id="overtimeHours" step="0.01" value="0"></td>
          <td>PAYE</td><td><input type="number" id="paye" value="0.00" oninput="calculateNet()"></td></tr>
      <tr><td>Overtime in holidays</td><td><input type="number" id="overtimeHolidayHours" step="0.01" value="0"></td>
          <td>UIF</td><td><input type="number" id="uif" value="0.00" oninput="calculateNet()"></td></tr>
      <tr><td>Night shifts</td><td><input type="number" id="nightShifts" step="0.01" value="0"></td>
          <td>Other deductions</td><td><input type="number" id="otherDeductions" value="0.00" step="0.01" oninput="calculateNet()" title="Any deduction not listed above (default R0)"></td></tr>
      <tr><td>Leave days</td><td><input type="number" id="leaveDays" step="0.01" value="1"></td>
          <td>Advance Salary</td><td><input type="number" id="advance" value="0.00" oninput="calculateNet()"></td></tr>
      <tr><td></td><td></td>
          <td>Total deductions</td><td><input type="number" id="deductions" readonly></td></tr>
    </table>

    <div class="section-title">Net Salary</div>
    <table>
      <tr class="net-row">
        <th>Net Salary (ZAR)</th>
        <td><input type="number" id="netSalary" readonly value="0.00"></td>
      </tr>
    </table>

    <!-- Manual Date Input Section -->
    <div class="date-input-container">
      <label for="documentDate">Document Date:</label>
      <input type="date" id="documentDate" onchange="updateDateDisplay()">
      <span id="dateDisplay" style="font-style: italic; color: #666;"></span>
    </div>
  </div>

<script>
    // Employee data from PHP array
    const employees = <?php echo json_encode($employees); ?>;
    let baseMonthRemaining = null;
    let currentMonthLabel = <?= json_encode($balanceMonthLabel) ?>;
    let activeArrangement = null;

    function asOfDate() {
        const d = document.getElementById('documentDate').value;
        return (d && /^\d{4}-\d{2}-\d{2}$/.test(d)) ? d : <?= json_encode($balanceAsOf) ?>;
    }

    function setRemainingFields(monthLeft, preview) {
        const suffix = preview ? ' (after this payment)' : '';
        const monthEl = document.getElementById('monthRemaining');
        if (monthEl) {
            monthEl.value = 'R ' + Number(monthLeft).toFixed(2)
                + (currentMonthLabel ? ' · ' + currentMonthLabel : '')
                + suffix;
        }
    }

    function renderArrangement(arr, monthly) {
        const box = document.getElementById('arrangementBox');
        const none = document.getElementById('arrangementNone');
        const apply = document.getElementById('applyArrangementInstalment');
        activeArrangement = arr && Number(arr.outstanding_balance || 0) > 0 ? arr : null;
        if (!activeArrangement) {
            box.style.display = 'none';
            none.style.display = '';
            apply.checked = false;
            return;
        }
        none.style.display = 'none';
        box.style.display = '';
        const next = Number(activeArrangement.next_instalment || 0);
        document.getElementById('arrangementSummary').innerHTML =
            'Arrangement <a href="payment_arrangement.php?id=' + activeArrangement.id + '">#' + activeArrangement.id + '</a>' +
            ' · outstanding <strong>R ' + Number(activeArrangement.outstanding_balance).toFixed(2) + '</strong>' +
            ' · instalment <strong>R ' + next.toFixed(2) + '</strong>' +
            ' · status ' + (activeArrangement.status || '');
        document.getElementById('arrangementEarnings').textContent =
            'While active: basic R ' + Number(monthly || 0).toFixed(2) +
            ' + outstanding instalment R ' + next.toFixed(2) +
            ' = gross earnings R ' + (Number(monthly || 0) + next).toFixed(2) +
            '. Balance decreases when the instalment is settled.';
        apply.checked = true;
    }

    async function populateEmployeeDetails() {
        const userId = document.getElementById('employeeName').value;
        if (employees[userId]) {
            const emp = employees[userId];
            document.getElementById('employeeID').value = emp['employee_id'] || '';
            document.getElementById('position').value = emp['position'] || '';
            document.getElementById('address').value = emp['address'] || '';
            document.getElementById('contactNo').value = emp['contact'] || '';
            document.getElementById('monthlySalary').value = 'R ' + Number(emp['monthly_entitlement'] || 0).toFixed(2);
            baseMonthRemaining = Number(emp['month_remaining'] || 0);
            currentMonthLabel = emp['month_label'] || currentMonthLabel;
            setRemainingFields(baseMonthRemaining, false);
            try {
                const res = await fetch(
                    'api/carried_due.php?employee_id=' + encodeURIComponent(emp['employee_id'])
                    + '&as_of=' + encodeURIComponent(asOfDate())
                );
                const data = await res.json();
                if (data.ok) {
                    const due = Number(data.salary_due || 0);
                    document.getElementById('openOverdue').value = due > 0
                        ? ('R ' + due.toFixed(2) + ' — settle via Arrangements')
                        : 'R 0.00';
                    if (typeof data.month_remaining === 'number') {
                        baseMonthRemaining = Number(data.month_remaining);
                        emp['month_remaining'] = baseMonthRemaining;
                    }
                    if (data.month_label) {
                        currentMonthLabel = data.month_label;
                        emp['month_label'] = data.month_label;
                    }
                    if (typeof data.monthly === 'number') {
                        emp['monthly_entitlement'] = Number(data.monthly);
                        document.getElementById('monthlySalary').value = 'R ' + Number(data.monthly).toFixed(2);
                    }
                    renderArrangement(data.arrangement || null, emp['monthly_entitlement']);
                    setRemainingFields(baseMonthRemaining, false);
                }
            } catch (e) {
                document.getElementById('openOverdue').value = '';
                renderArrangement(null, emp['monthly_entitlement']);
            }
            // Default amount paid = full entitlement
            const g = parse(document.getElementById('gross').value);
            const o = parse(document.getElementById('overtime').value);
            const t = parse(document.getElementById('travel').value);
            document.getElementById('amountPaid').value = (g + o + t).toFixed(2);
            calculateNet();
        } else {
            baseMonthRemaining = null;
            document.getElementById('employeeID').value = "";
            document.getElementById('position').value = "";
            document.getElementById('address').value = "";
            document.getElementById('contactNo').value = "";
            document.getElementById('monthlySalary').value = "";
            document.getElementById('monthRemaining').value = "";
            document.getElementById('openOverdue').value = "";
            document.getElementById('amountPaid').value = "3800.00";
            renderArrangement(null, 0);
            calculateNet();
        }
    }

    function parse(v) { return parseFloat(v) || 0; }

    function calculateNet() {
        const gross = parse(document.getElementById('gross').value);
        const overtime = parse(document.getElementById('overtime').value);
        const travel = parse(document.getElementById('travel').value);
        const entitlement = gross + overtime + travel;
        let amountPaid = parse(document.getElementById('amountPaid').value);
        if (amountPaid < 0) amountPaid = 0;
        if (amountPaid > entitlement) {
            amountPaid = entitlement;
            document.getElementById('amountPaid').value = amountPaid.toFixed(2);
        }
        const shortfall = Math.max(0, entitlement - amountPaid);
        document.getElementById('salaryDue').value = shortfall.toFixed(2);

        const medical = parse(document.getElementById('medical').value);
        const paye = parse(document.getElementById('paye').value);
        const uif = parse(document.getElementById('uif').value);
        const advance = parse(document.getElementById('advance').value);
        const otherDeductions = parse(document.getElementById('otherDeductions').value);
        const totalDeductions = medical + paye + uif + advance + otherDeductions;
        document.getElementById('deductions').value = totalDeductions.toFixed(2);
        const netSalary = amountPaid - totalDeductions;
        document.getElementById('netSalary').value = netSalary.toFixed(2);

        // Live month remaining preview (before save)
        if (baseMonthRemaining !== null) {
            setRemainingFields(
                Math.max(0, baseMonthRemaining - amountPaid),
                amountPaid > 0
            );
        }
    }

    function updateDateDisplay() {
        const dateInput = document.getElementById('documentDate');
        const dateDisplay = document.getElementById('dateDisplay');
        
        if (dateInput.value) {
            const date = new Date(dateInput.value);
            const options = { day: 'numeric', month: 'long', year: 'numeric' };
            const formattedDate = date.toLocaleDateString('en-GB', options);
            dateDisplay.textContent = `Document generated on: ${formattedDate}`;
        } else {
            dateDisplay.textContent = '';
        }
    }

    function savePayslip() {
        const employeeSelect = document.getElementById('employeeName');
        const selectedUserId = employeeSelect.value;
        const selectedEmployeeName = employeeSelect.options[employeeSelect.selectedIndex].text;
        const documentDate = document.getElementById('documentDate').value;
        
        if (!selectedUserId) {
            alert('Please select an employee first!');
            return;
        }

        if (!documentDate) {
            alert('Please select a document date!');
            return;
        }

        calculateNet();
        const shortfall = parse(document.getElementById('salaryDue').value);
        let msg = 'Save this payslip to the database?';
        if (shortfall > 0) {
            msg += '\n\nUnpaid R' + shortfall.toFixed(2) + ' will be added to overdue (settle later via Arrangements).';
        }
        const applyArr = document.getElementById('applyArrangementInstalment').checked && activeArrangement;
        if (applyArr) {
            const next = Number(activeArrangement.next_instalment || 0);
            msg += '\n\nAlso settle outstanding salary instalment R' + next.toFixed(2)
                + ' against arrangement #' + activeArrangement.id + '.';
        }

        document.getElementById('formEmployeeUserId').value = selectedUserId;
        document.getElementById('formEmployeeName').value = selectedEmployeeName;
        document.getElementById('formGrossSalary').value = parse(document.getElementById('gross').value);
        document.getElementById('formOvertime').value = parse(document.getElementById('overtime').value);
        document.getElementById('formTravel').value = parse(document.getElementById('travel').value);
        document.getElementById('formAmountPaid').value = parse(document.getElementById('amountPaid').value);
        document.getElementById('formMedical').value = parse(document.getElementById('medical').value);
        document.getElementById('formPaye').value = parse(document.getElementById('paye').value);
        document.getElementById('formUif').value = parse(document.getElementById('uif').value);
        document.getElementById('formAdvance').value = parse(document.getElementById('advance').value);
        document.getElementById('formOtherDeductions').value = parse(document.getElementById('otherDeductions').value);
        document.getElementById('formStandardWorkingDays').value = parse(document.getElementById('standardWorkingDays').value);
        document.getElementById('formStandardWorkingHours').value = parse(document.getElementById('standardWorkingHours').value);
        document.getElementById('formHoursWorked').value = parse(document.getElementById('hoursWorked').value);
        document.getElementById('formOvertimeHours').value = parse(document.getElementById('overtimeHours').value);
        document.getElementById('formOvertimeHolidayHours').value = parse(document.getElementById('overtimeHolidayHours').value);
        document.getElementById('formNightShifts').value = parse(document.getElementById('nightShifts').value);
        document.getElementById('formLeaveDays').value = parse(document.getElementById('leaveDays').value);
        document.getElementById('formPayPeriod').value = documentDate;
        document.getElementById('formApplyArrangement').value = applyArr ? '1' : '0';
        document.getElementById('formArrangementId').value = applyArr ? String(activeArrangement.id) : '';
        document.getElementById('formArrangementAmount').value = applyArr
            ? String(Number(activeArrangement.next_instalment || 0).toFixed(2))
            : '';

        if (confirm(msg)) {
            document.getElementById('payslipForm').submit();
        }
    }

    async function downloadPDF() {
        const { jsPDF } = window.jspdf;
        const container = document.getElementById("salaryContainer");
        const downloadBtn = document.querySelector('.download-btn');
        const headerNav = document.querySelector('.navbar');
        const saveBtn = document.querySelector('.save-btn');
        const buttonGroup = document.querySelector('.button-group');

        if (headerNav) headerNav.style.display = 'none';
        if (downloadBtn) downloadBtn.style.display = 'none';
        if (saveBtn) saveBtn.style.display = 'none';
        if (buttonGroup) buttonGroup.style.display = 'none';

        try {
            const canvas = await html2canvas(container, { scale: 2 });
            const imgData = canvas.toDataURL("image/png");
            const pdf = new jsPDF("p", "mm", "a4");
            const pdfWidth = pdf.internal.pageSize.getWidth();
            const pdfHeight = (canvas.height * pdfWidth) / canvas.width;
            pdf.addImage(imgData, "PNG", 0, 0, pdfWidth, pdfHeight);

            const employeeSelect = document.getElementById('employeeName');
            const employeeName = (employeeSelect.options[employeeSelect.selectedIndex].text || 'employee')
                .replace(/[^a-zA-Z0-9]+/g, '_')
                .replace(/^_|_$/g, '') || 'employee';
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            const stamp = now.getFullYear()
                + pad(now.getMonth() + 1)
                + pad(now.getDate())
                + '_'
                + pad(now.getHours())
                + pad(now.getMinutes())
                + pad(now.getSeconds());
            const filename = `payslip_${employeeName}_${stamp}.pdf`;

            pdf.save(filename);
        } finally {
            if (headerNav) headerNav.style.display = '';
            if (downloadBtn) downloadBtn.style.display = '';
            if (saveBtn) saveBtn.style.display = '';
            if (buttonGroup) buttonGroup.style.display = '';
        }

        return false;
    }

    // Set default date to today
    document.addEventListener('DOMContentLoaded', function() {
        const today = new Date().toISOString().split('T')[0];
        document.getElementById('documentDate').value = today;
        updateDateDisplay();
    });

    document.getElementById('employeeName').addEventListener('change', populateEmployeeDetails);
    document.getElementById('documentDate').addEventListener('change', function () {
        updateDateDisplay();
        if (document.getElementById('employeeName').value) {
            populateEmployeeDetails();
        }
    });
    window.onload = () => {
        populateEmployeeDetails();
        calculateNet();
    };
</script>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>