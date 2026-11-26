<?php
include __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/payslip_helpers.php';
require_once __DIR__ . '/../includes/payment_arrangements.php';

header('Content-Type: application/json');
auth_require_admin();

pa_activate_due($conn);

$employeeId = trim($_GET['employee_id'] ?? '');
$asOf = trim($_GET['as_of'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf)) {
    $asOf = date('Y-m-d');
}

if ($employeeId === '') {
    echo json_encode([
        'ok' => false,
        'salary_due' => 0,
        'overdue_bf' => 0,
        'month_remaining' => 0,
    ]);
    exit;
}

$due = payslip_get_carried_due($conn, $employeeId);
$bal = payslip_period_balances($conn, $employeeId, $asOf);
$arrangement = pa_get_active_for_employee($conn, $employeeId);

echo json_encode([
    'ok' => true,
    'salary_due' => $due,
    'overdue_bf' => $due,
    'monthly' => $bal['monthly'],
    'month_paid' => $bal['month_paid'],
    'month_remaining' => $bal['month_remaining'],
    'year_month' => $bal['year_month'],
    'month_label' => $bal['month_label'],
    // Back-compat aliases (monthly pool)
    'paid' => $bal['month_paid'],
    'remaining' => $bal['month_remaining'],
    'arrangement' => $arrangement ? [
        'id' => (int) $arrangement['id'],
        'status' => $arrangement['status'],
        'original_amount' => (float) $arrangement['original_amount'],
        'instalment_amount' => (float) $arrangement['instalment_amount'],
        'payment_percentage' => $arrangement['payment_percentage'],
        'outstanding_balance' => (float) $arrangement['outstanding_balance'],
        'next_instalment' => (float) $arrangement['next_instalment'],
        'start_date' => $arrangement['start_date'],
        'end_date' => $arrangement['end_date'],
    ] : null,
]);
