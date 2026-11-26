<?php
include 'config.php';

// Prevent caching
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

// Handle download payslip - MUST BE PROCESSED BEFORE ANY OUTPUT
if (isset($_POST['download_payslip'])) {
    downloadPayslipPDF();
    exit;
}

// Fetch all employees who have payslips with their latest payslip
$result = $conn->query("
    SELECT e.*, p.payslip_id, p.pay_period, p.gross_salary, p.net_salary, 
           p.overtime, p.travel_allowance, p.medical_aid, p.paye, p.uif, p.advance_salary, p.total_deductions
    FROM employees e 
    INNER JOIN payslips p ON e.employee_id = p.employee_id 
    WHERE p.payslip_id IN (
        SELECT MAX(payslip_id) 
        FROM payslips 
        GROUP BY employee_id
    )
    ORDER BY e.first_name, e.last_name
");

$employees = [];
while ($row = $result->fetch_assoc()) {
    $employees[$row['employee_id']] = $row;
}

// Handle email sending
if (isset($_POST['send_email'])) {
    $employee_id = $_POST['employee_id'];
    
    if (isset($employees[$employee_id])) {
        $emp = $employees[$employee_id];
        $email = $emp['email'] ? $emp['email'] : 'test@example.com';
        $name = $emp['first_name'] . ' ' . $emp['last_name'];
        $success_msg = "Email functionality would send payslip to $name ($email). Configure PHPMailer settings to enable.";
    } else {
        $error_msg = "Invalid employee selected.";
    }
}

// PDF Download Function
function downloadPayslipPDF() {
    global $conn;
    
    if (!isset($_POST['employee_id'])) {
        die("No employee selected");
    }
    
    $employee_id = $_POST['employee_id'];
    
    // Fetch employee and payslip data
    $stmt = $conn->prepare("
        SELECT e.*, p.* 
        FROM employees e 
        INNER JOIN payslips p ON e.employee_id = p.employee_id 
        WHERE e.employee_id = ? 
        ORDER BY p.payslip_id DESC 
        LIMIT 1
    ");
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    
    if (!$data) {
        die("No payslip data found for employee ID: $employee_id");
    }
    
    // Generate clean HTML content
    $html = generateCleanPayslipHTML($data);
    
    // Use Dompdf to create PDF
    require_once 'vendor/autoload.php';
    
    // Create Dompdf instance with better settings
    $options = new Dompdf\Options();
    $options->set('isRemoteEnabled', true);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'DejaVu Sans');
    
    $dompdf = new Dompdf\Dompdf($options);
    
    // Load HTML and render PDF
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    
    try {
        $dompdf->render();
        
        // Output the PDF
        $filename = "payslip_" . preg_replace('/[^a-zA-Z0-9]/', '_', $data['employee_id']) . "_" . $data['pay_period'] . ".pdf";
        $dompdf->stream($filename, [
            "Attachment" => true,
            "compress" => true
        ]);
        
    } catch (Exception $e) {
        die("Error generating PDF: " . $e->getMessage());
    }
    
    exit;
}

// Function to generate clean HTML content for payslip
function generateCleanPayslipHTML($data) {
    // Use very simple, clean HTML without complex CSS
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
        <title>Payslip - ' . htmlspecialchars($data['first_name'] . ' ' . $data['last_name']) . '</title>
        <style>
            body { font-family: Helvetica, Arial, sans-serif; margin: 20px; font-size: 12px; }
            .header { text-align: center; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 1px solid #000; }
            .company-name { font-size: 18px; font-weight: bold; margin-bottom: 5px; }
            .payslip-title { font-size: 16px; font-weight: bold; margin-bottom: 10px; }
            table { width: 100%; border-collapse: collapse; margin: 10px 0; }
            th, td { border: 1px solid #000; padding: 6px; text-align: left; }
            th { background-color: #f0f0f0; font-weight: bold; }
            .total-row { background-color: #e0e0e0; font-weight: bold; }
            .net-salary { background-color: #d4edda; font-weight: bold; }
            .section { margin: 15px 0; }
            .footer { margin-top: 30px; text-align: center; font-size: 10px; color: #666; }
        </style>
    </head>
    <body>
        <div class="header">
            <div class="company-name">INNOVATIVE KNOWLEDGE WORX</div>
            <div class="payslip-title">EMPLOYEE PAYSLIP</div>
            <div>Period: ' . htmlspecialchars($data['pay_period']) . '</div>
        </div>
        
        <div class="section">
            <table>
                <tr>
                    <td width="25%"><strong>Employee:</strong></td>
                    <td width="25%">' . htmlspecialchars($data['first_name'] . ' ' . $data['last_name']) . '</td>
                    <td width="25%"><strong>Employee ID:</strong></td>
                    <td width="25%">' . htmlspecialchars($data['employee_id']) . '</td>
                </tr>
                <tr>
                    <td><strong>Position:</strong></td>
                    <td>' . htmlspecialchars($data['position']) . '</td>
                    <td><strong>Date Generated:</strong></td>
                    <td>' . date('Y-m-d') . '</td>
                </tr>
            </table>
        </div>
        
        <div class="section">
            <table>
                <tr><th colspan="2">EARNINGS</th></tr>
                <tr><td>Basic Salary</td><td>R ' . number_format($data['gross_salary'], 2) . '</td></tr>
                <tr><td>Overtime</td><td>R ' . number_format($data['overtime'], 2) . '</td></tr>
                <tr><td>Travel Allowance</td><td>R ' . number_format($data['travel_allowance'], 2) . '</td></tr>
                <tr class="total-row"><td><strong>Total Earnings</strong></td><td><strong>R ' . number_format(($data['gross_salary'] + $data['overtime'] + $data['travel_allowance']), 2) . '</strong></td></tr>
            </table>
        </div>
        
        <div class="section">
            <table>
                <tr><th colspan="2">DEDUCTIONS</th></tr>
                <tr><td>PAYE</td><td>R ' . number_format($data['paye'], 2) . '</td></tr>
                <tr><td>UIF</td><td>R ' . number_format($data['uif'], 2) . '</td></tr>
                <tr><td>Medical Aid</td><td>R ' . number_format($data['medical_aid'], 2) . '</td></tr>
                <tr><td>Advance Salary</td><td>R ' . number_format($data['advance_salary'], 2) . '</td></tr>
                <tr class="total-row"><td><strong>Total Deductions</strong></td><td><strong>R ' . number_format($data['total_deductions'], 2) . '</strong></td></tr>
            </table>
        </div>
        
        <div class="section">
            <table>
                <tr class="net-salary">
                    <td width="80%"><strong>NET SALARY PAYABLE</strong></td>
                    <td width="20%"><strong>R ' . number_format($data['net_salary'], 2) . '</strong></td>
                </tr>
            </table>
        </div>
        
        <div class="footer">
            <p>Generated by IKWorx HR System on ' . date('Y-m-d H:i:s') . '</p>
            <p>This is a computer-generated document</p>
        </div>
    </body>
    </html>';
    
    return $html;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>View Payslips - Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .payslip-table th { background-color: #2c3e50; color: white; }
        .action-buttons .btn { margin: 2px; }
        .salary-amount { font-weight: bold; color: #27ae60; }
    </style>
</head>
<body class="bg-light">
    <div class="container-fluid">
        <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
            <div class="container">
                <a class="navbar-brand" href="full_payslip.php">IKWorx HR System</a>
                <div class="navbar-nav ms-auto">
                    <span class="navbar-text me-3">
                        Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?> (Admin)
                    </span>
                    <a class="nav-link" href="full_payslip.php">Create Payslip</a>
                    <a class="nav-link" href="register.php">Add Admin</a>
                    <a class="nav-link btn btn-outline-warning btn-sm" href="logout.php">Logout</a>
                </div>
            </div>
        </nav>

        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h1 class="h3">Employee Payslips Management</h1>
                        <div>
                            <a href="full_payslip.php" class="btn btn-primary">
                                <i class="bi bi-plus-circle"></i> Create New Payslip
                            </a>
                        </div>
                    </div>

                    <?php if(isset($success_msg)): ?>
                        <div class='alert alert-success alert-dismissible fade show'>
                            <?php echo $success_msg; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if(isset($error_msg)): ?>
                        <div class='alert alert-danger alert-dismissible fade show'>
                            <?php echo $error_msg; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($employees)): ?>
                        <div class="alert alert-info text-center">
                            <h4>No payslips found</h4>
                            <p>No employee payslips have been generated yet.</p>
                            <a href="full_payslip.php" class="btn btn-primary">Generate First Payslip</a>
                        </div>
                    <?php else: ?>
                        <div class="card shadow-sm">
                            <div class="card-header bg-primary text-white">
                                <h5 class="card-title mb-0">
                                    <i class="bi bi-file-earmark-text"></i> 
                                    Employee Payslips (<?php echo count($employees); ?> employees)
                                </h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover table-striped mb-0 payslip-table">
                                        <thead>
                                            <tr>
                                                <th>Employee Name</th>
                                                <th>Employee ID</th>
                                                <th>Position</th>
                                                <th>Latest Pay Period</th>
                                                <th>Gross Salary</th>
                                                <th>Net Salary</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($employees as $employee_id => $emp): ?>
                                                <tr>
                                                    <td><strong><?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?></strong></td>
                                                    <td><code><?php echo htmlspecialchars($emp['employee_id']); ?></code></td>
                                                    <td><?php echo htmlspecialchars($emp['position']); ?></td>
                                                    <td><?php echo htmlspecialchars($emp['pay_period']); ?></td>
                                                    <td class="salary-amount">R <?php echo number_format($emp['gross_salary'], 2); ?></td>
                                                    <td class="salary-amount">R <?php echo number_format($emp['net_salary'], 2); ?></td>
                                                    <td class="action-buttons">
                                                        <form method='POST' class="d-inline">
                                                            <input type='hidden' name='employee_id' value='<?php echo $employee_id; ?>' />
                                                            <button type='submit' class='btn btn-sm btn-outline-primary' name='download_payslip'
                                                                    title="Download PDF">
                                                                <i class="bi bi-download"></i> Download
                                                            </button>
                                                        </form>
                                                        
                                                        <form method='POST' class="d-inline">
                                                            <input type='hidden' name='employee_id' value='<?php echo $employee_id; ?>' />
                                                            <button type='submit' class='btn btn-sm btn-outline-success' name='send_email'
                                                                    title="Send via Email"
                                                                    onclick="return confirm('Send payslip to <?php echo htmlspecialchars(addslashes($emp['first_name'] . ' ' . $emp['last_name'])); ?>?')">
                                                                <i class="bi bi-envelope"></i> Email
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>