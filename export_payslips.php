<?php
include 'config.php';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
auth_require_admin();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$employeeId = trim($_GET['employee_id'] ?? '');
$all = isset($_GET['all']) && $_GET['all'] == '1';
$month = trim($_GET['month'] ?? ''); // YYYY-MM
$format = trim($_GET['format'] ?? 'xlsx');
$view = trim($_GET['view'] ?? 'monthly');
if (!in_array($view, ['monthly', 'overdue'], true)) {
    $view = 'monthly';
}

if (!$all && $employeeId === '') {
    die('Specify employee_id or all=1');
}

$sql = "SELECT e.first_name, e.last_name, e.employee_id, e.position, e.address, e.contact_no, e.email,
               p.pay_period, p.gross_salary, p.overtime, p.travel_allowance, p.overdue_bf, p.salary_due,
               p.medical_aid, p.paye, p.uif, p.advance_salary, p.other_deductions, p.total_deductions, p.net_salary,
               p.payment_status, p.standard_working_days, p.standard_working_hours, p.hours_worked,
               p.overtime_hours, p.overtime_holiday_hours, p.night_shifts, p.leave_days, p.generated_at
        FROM payslips p
        INNER JOIN employees e ON e.employee_id = p.employee_id
        WHERE 1=1";
$types = '';
$params = [];

if (!$all) {
    $sql .= ' AND e.employee_id = ?';
    $types .= 's';
    $params[] = $employeeId;
}

if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
    $sql .= ' AND DATE_FORMAT(p.pay_period, "%Y-%m") = ?';
    $types .= 's';
    $params[] = $month;
}

$sql .= ' ORDER BY e.first_name, e.last_name, p.pay_period DESC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$rows = [];
while ($row = $result->fetch_assoc()) {
    $isOverdue = payslip_is_overdue_payment($row);
    if ($view === 'overdue' && !$isOverdue) {
        continue;
    }
    if ($view === 'monthly' && $isOverdue) {
        continue;
    }
    $rows[] = $row;
}
$stmt->close();

$stamp = date('Ymd_His');

if ($format === 'pdf') {
    require_once __DIR__ . '/includes/payslip_pdf.php';
    if (empty($rows)) {
        die('No payslips found for export.');
    }
    // Need full employee+payslip shape for PDF helper
    $pdfRows = [];
    foreach ($rows as $r) {
        $pdfRows[] = $r;
    }
    log_audit($conn, 'export', 'payslip', $all ? 'all' : $employeeId, null, [
        'format' => 'pdf',
        'month' => $month,
        'view' => $view,
        'count' => count($pdfRows),
    ]);
    if (!$all && !empty($pdfRows)) {
        $filename = 'payslip_' . payslip_export_name_slug($pdfRows[0]) . '_' . $stamp . '.pdf';
    } else {
        $filename = 'payslips_' . $view . '_' . ($month !== '' ? $month : 'all') . '_' . $stamp . '.pdf';
    }
    stream_multi_payslip_pdf($pdfRows, $filename);
    exit;
}

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle($view === 'overdue' ? 'Overdue' : 'Monthly');

if ($view === 'overdue') {
    $headers = [
        'Employee Name', 'Employee ID', 'Position', 'Type', 'Pay Period',
        'Amount Paid', 'Generated At',
    ];
} else {
    $headers = [
        'Employee Name', 'Employee ID', 'Position', 'Type', 'Pay Period',
        'Total Deductions', 'Amount Paid', 'Outstanding', 'Generated At',
    ];
}
$sheet->fromArray($headers, null, 'A1');

$r = 2;
foreach ($rows as $row) {
    $type = payslip_is_overdue_payment($row) ? 'Overdue settlement' : 'Monthly payslip';
    $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    $amountPaid = (float) $row['net_salary'];

    if ($view === 'overdue') {
        $sheet->fromArray([
            $name,
            $row['employee_id'],
            $row['position'],
            $type,
            $row['pay_period'],
            $amountPaid,
            $row['generated_at'],
        ], null, 'A' . $r);
    } else {
        $outstanding = round((float) ($row['salary_due'] ?? 0), 2);
        $sheet->fromArray([
            $name,
            $row['employee_id'],
            $row['position'],
            $type,
            $row['pay_period'],
            (float) $row['total_deductions'],
            $amountPaid,
            $outstanding,
            $row['generated_at'],
        ], null, 'A' . $r);
    }
    $r++;
}

$lastCol = $view === 'overdue' ? 'G' : 'I';
foreach (range('A', $lastCol) as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

log_audit($conn, 'export', 'payslip', $all ? 'all' : $employeeId, null, [
    'format' => 'xlsx',
    'month' => $month,
    'view' => $view,
    'count' => count($rows),
]);

if (!$all && !empty($rows)) {
    $filename = 'payslip_' . payslip_export_name_slug($rows[0]) . '_' . $view . '_' . $stamp . '.xlsx';
} else {
    $filename = 'payslips_' . $view . '_' . ($all ? 'all' : preg_replace('/[^a-zA-Z0-9_-]/', '_', $employeeId));
    if ($month !== '') {
        $filename .= '_' . $month;
    }
    $filename .= '_' . $stamp . '.xlsx';
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
