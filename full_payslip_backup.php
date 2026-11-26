<?php
include 'config.php';

// Prevent caching
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit;
}

// Handle form submission to save payslip
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_payslip'])) {
    $employee_user_id = $_POST['employee_user_id'];
    $gross_salary = floatval($_POST['gross_salary']);
    $overtime = floatval($_POST['overtime']);
    $travel = floatval($_POST['travel']);
    $salary_due = floatval($_POST['salary_due']);
    $medical = floatval($_POST['medical']);
    $paye = floatval($_POST['paye']);
    $uif = floatval($_POST['uif']);
    $advance = floatval($_POST['advance']);
    $net_salary = floatval($_POST['net_salary']);
    
    // Get employee_id from user_id
    $stmt = $conn->prepare("SELECT employee_id FROM employees WHERE user_id = ?");
    $stmt->bind_param("i", $employee_user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $employee = $result->fetch_assoc();
        $employee_id = $employee['employee_id'];
        
        // Calculate total deductions
        $total_deductions = $medical + $paye + $uif + $advance;
        
        // Insert into payslips table
        $insert_stmt = $conn->prepare("
            INSERT INTO payslips (
                employee_id, pay_period, gross_salary, overtime, travel_allowance, 
                salary_due, medical_aid, paye, uif, advance_salary, total_deductions, net_salary
            ) VALUES (?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $insert_stmt->bind_param(
            "sdddddddddd", 
            $employee_id, $gross_salary, $overtime, $travel, $salary_due, 
            $medical, $paye, $uif, $advance, $total_deductions, $net_salary
        );
        
        if ($insert_stmt->execute()) {
            $success_msg = "Payslip saved successfully for " . $_POST['employee_name'];
        } else {
            $error_msg = "Error saving payslip: " . $conn->error;
        }
    } else {
        $error_msg = "Employee not found!";
    }
}

// Database connection is already established in config.php
$employees = [];

// Fetch employees data from the correct database (employee_management)
$result = $conn->query("SELECT user_id, employee_id, first_name, last_name, position, address, contact_no FROM employees");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $employees[$row['user_id']] = [
            'employee_id' => $row['employee_id'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'position' => $row['position'],
            'address' => $row['address'],
            'contact' => $row['contact_no']
        ];
    }
} else {
    // Handle error - table might not exist yet
    $error = "Error fetching employees: " . $conn->error;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Scale of Payment</title>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
  <style>
    :root {
      --primary-color: #2c3e50;
      --secondary-color: #3498db;
      --accent-color: #e74c3c;
      --light-gray: #f5f7fa;
      --border-color: #ddd;
      --text-color: #333;
      --shadow: 0 2px 4px rgba(0,0,0,0.05);
    }
    
    * { box-sizing: border-box; margin: 0; padding: 0; }
    
    body {
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      background: #ecf0f1;
      padding: 10px;
      color: var(--text-color);
      line-height: 1.4;
      font-size: 14px;
    }

    .container {
      background: #fff;
      padding: 20px;
      max-width: 980px;
      margin: 0 auto;
      box-shadow: var(--shadow);
      border-radius: 6px;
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
    select, input[type="text"], input[type="number"] {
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
  </style>
</head>
<body>
  <div class="container" id="salaryContainer">

    <!-- Navigation Header -->
    <div class="header-nav">
      <div class="user-info">
        Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars($_SESSION['role']); ?>)
      </div>
      <div class="nav-buttons">
        <a href="view_payslip.php" class="btn-secondary">View Payslips</a>
        <?php if ($_SESSION['role'] == 'admin'): ?>
          <a href="register.php" class="btn-secondary">Add Admin</a>
        <?php endif; ?>
        <a href="logout.php" class="btn-secondary">Logout</a>
      </div>
    </div>

    <!-- Alerts -->
    <?php if(isset($error_msg)): ?>
        <div class='alert alert-danger'><?php echo $error_msg; ?></div>
    <?php endif; ?>

    <!-- Button Group -->
    <div class="button-group">
      <button class="download-btn" onclick="downloadPDF()">Download PDF</button>
      <button class="save-btn" onclick="savePayslip()">Save Payslip to Database</button>
    </div>

    <!-- Hidden form for saving payslip data -->
    <form id="payslipForm" method="POST" class="hidden-form">
      <input type="hidden" name="save_payslip" value="1">
      <input type="hidden" name="employee_user_id" id="formEmployeeUserId">
      <input type="hidden" name="employee_name" id="formEmployeeName">
      <input type="hidden" name="gross_salary" id="formGrossSalary">
      <input type="hidden" name="overtime" id="formOvertime">
      <input type="hidden" name="travel" id="formTravel">
      <input type="hidden" name="salary_due" id="formSalaryDue">
      <input type="hidden" name="medical" id="formMedical">
      <input type="hidden" name="paye" id="formPaye">
      <input type="hidden" name="uif" id="formUif">
      <input type="hidden" name="advance" id="formAdvance">
      <input type="hidden" name="net_salary" id="formNetSalary">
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

    <!-- Employee Info -->
    <div class="employee-info">
      <div>
        <label>Name of Employee</label>
        <select id="employeeName" onchange="populateEmployeeDetails()">
          <option value="">-- Select Employee --</option>
          <?php
          // Populate options dynamically from PHP array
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
    </div>

    <!-- Salary Tables -->
    <table>
      <tr><th>Description</th><th>Days</th><th>Description</th><th>Amount (ZAR)</th></tr>
      <tr><td>Standard Working Days in a Month</td><td><input type="number" value="1"></td><td>Total Gross</td><td><input type="number" id="gross" value="3500.00" oninput="calculateNet()"></td></tr>
      <tr><td>Standard Working Hours on Daily Basis</td><td><input type="number" value="10"></td><td>Salary of overtime working</td><td><input type="number" id="overtime" value="0.00" oninput="calculateNet()"></td></tr>
    </table>

    <div class="section-title">Salary Paid</div>
    <table>
      <tr><th>Pending Balance</th><th>Travel</th><th>Salary Paid</th></tr>
      <tr><td><input type="number" id="salaryDue" value="0.00" oninput="calculateNet()"></td>
          <td><input type="number" id="travel" value="0.00" oninput="calculateNet()"></td>
          <td><input type="number" id="salaryPaid" readonly></td></tr>
    </table>

    <div class="section-title">Computation of Gross Salary</div>
    <table>
      <tr><td>Hours worked</td><td><input type="number" value="0"></td>
          <td>Medical Aid</td><td><input type="number" id="medical" value="0.00" oninput="calculateNet()"></td></tr>
      <tr><td>Overtime hours</td><td><input type="number" value="0.00"></td>
          <td>PAYE</td><td><input type="number" id="paye" value="0.00" oninput="calculateNet()"></td></tr>
      <tr><td>Overtime in holidays</td><td><input type="number" value="0"></td>
          <td>UIF</td><td><input type="number" id="uif" value="0.00" oninput="calculateNet()"></td></tr>
      <tr><td>Night shifts</td><td><input type="number" value="0"></td>
          <td>Company Investment</td><td><input type="number" value="0.00"></td></tr>
      <tr><td>Leave days</td><td><input type="number" value="1"></td>
          <td>Total deductions</td><td><input type="number" id="deductions" readonly></td></tr>
      <tr><td></td><td></td>
          <td>Advance Salary</td><td><input type="number" id="advance" value="0.00" oninput="calculateNet()"></td></tr>
    </table>

    <div class="section-title">Net Salary</div>
    <table>
      <tr class="net-row">
        <th>Net Salary (ZAR)</th>
        <td><input type="number" id="netSalary" readonly value="0.00"></td>
      </tr>
    </table>
  </div>

<script>
    // Employee data from PHP array
    const employees = <?php echo json_encode($employees); ?>;
 
    function populateEmployeeDetails() {
        const userId = document.getElementById('employeeName').value;
        if (employees[userId]) {
            const emp = employees[userId];
            document.getElementById('employeeID').value = emp['employee_id'] || '';
            document.getElementById('position').value = emp['position'] || '';
            document.getElementById('address').value = emp['address'] || '';
            document.getElementById('contactNo').value = emp['contact'] || '';
        } else {
            document.getElementById('employeeID').value = "";
            document.getElementById('position').value = "";
            document.getElementById('address').value = "";
            document.getElementById('contactNo').value = "";
        }
    }

    function parse(v) { return parseFloat(v) || 0; }

    function calculateNet() {
        const gross = parse(document.getElementById('gross').value);
        const overtime = parse(document.getElementById('overtime').value);
        const travel = parse(document.getElementById('travel').value);
        const salaryDue = parse(document.getElementById('salaryDue').value);
        const medical = parse(document.getElementById('medical').value);
        const paye = parse(document.getElementById('paye').value);
        const uif = parse(document.getElementById('uif').value);
        const advance = parse(document.getElementById('advance').value);
        const totalDeductions = medical + paye + uif + advance;
        document.getElementById('deductions').value = totalDeductions.toFixed(2);
        let salaryPaidCalc = gross + overtime + travel - salaryDue;
        if (salaryPaidCalc < 0) salaryPaidCalc = 0;
        document.getElementById('salaryPaid').value = salaryPaidCalc.toFixed(2);
        const netSalary = salaryPaidCalc - totalDeductions;
        document.getElementById('netSalary').value = netSalary.toFixed(2);
    }

    function savePayslip() {
        const employeeSelect = document.getElementById('employeeName');
        const selectedUserId = employeeSelect.value;
        const selectedEmployeeName = employeeSelect.options[employeeSelect.selectedIndex].text;
        
        if (!selectedUserId) {
            alert('Please select an employee first!');
            return;
        }

        // Populate the hidden form with current values
        document.getElementById('formEmployeeUserId').value = selectedUserId;
        document.getElementById('formEmployeeName').value = selectedEmployeeName;
        document.getElementById('formGrossSalary').value = parse(document.getElementById('gross').value);
        document.getElementById('formOvertime').value = parse(document.getElementById('overtime').value);
        document.getElementById('formTravel').value = parse(document.getElementById('travel').value);
        document.getElementById('formSalaryDue').value = parse(document.getElementById('salaryDue').value);
        document.getElementById('formMedical').value = parse(document.getElementById('medical').value);
        document.getElementById('formPaye').value = parse(document.getElementById('paye').value);
        document.getElementById('formUif').value = parse(document.getElementById('uif').value);
        document.getElementById('formAdvance').value = parse(document.getElementById('advance').value);
        document.getElementById('formNetSalary').value = parse(document.getElementById('netSalary').value);

        // Submit the form
        if (confirm('Save this payslip to the database? This will make it available in the View Payslips section.')) {
            document.getElementById('payslipForm').submit();
        }
    }

    async function downloadPDF() {
    const { jsPDF } = window.jspdf;
    const container = document.getElementById("salaryContainer");
    const downloadBtn = document.querySelector('.download-btn');
    const headerNav = document.querySelector('.header-nav');
    const saveBtn = document.querySelector('.save-btn');

    // Hide the navigation header and buttons
    if (headerNav) headerNav.style.display = 'none';
    if (downloadBtn) downloadBtn.style.display = 'none';
    if (saveBtn) saveBtn.style.display = 'none';

    try {
      const canvas = await html2canvas(container, { scale: 2 });
      const imgData = canvas.toDataURL("image/png");
      const pdf = new jsPDF("p", "mm", "a4");
      const pdfWidth = pdf.internal.pageSize.getWidth();
      const pdfHeight = (canvas.height * pdfWidth) / canvas.width;
      pdf.addImage(imgData, "PNG", 0, 0, pdfWidth, pdfHeight);

      // Add date at the bottom center
      const marginBottom = 10; // mm from bottom
      const pageHeight = pdf.internal.pageSize.getHeight();
      // Format date as 'day month year', e.g., '25 September 2025'
      const now = new Date();
      const day = now.getDate();
      const month = now.toLocaleString('default', { month: 'long' });
      const year = now.getFullYear();
      const dateStr = `${day} ${month} ${year}`;
      pdf.setFontSize(10);
      pdf.text(`Date: ${dateStr}`, pdfWidth / 2, pageHeight - marginBottom, { align: 'center' });

      // Get employee name for filename
      const employeeSelect = document.getElementById('employeeName');
      const employeeName = employeeSelect.options[employeeSelect.selectedIndex].text || 'employee';
      const filename = `payslip_${employeeName.replace(/\s+/g, '_')}_${new Date().toISOString().split('T')[0]}.pdf`;

      pdf.save(filename);
    } finally {
      // Show the navigation header and buttons again
      if (headerNav) headerNav.style.display = '';
      if (downloadBtn) downloadBtn.style.display = '';
      if (saveBtn) saveBtn.style.display = '';
      // Do NOT reset or reload the dropdown selection or input values
    }

  // Prevent any default form submission or page reload
  return false;
    }

    document.getElementById('employeeName').addEventListener('change', populateEmployeeDetails);
    window.onload = () => {
        populateEmployeeDetails();
        calculateNet();
    };
</script>
</body>
</html>