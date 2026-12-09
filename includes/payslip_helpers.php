<?php
/**
 * Shared payslip calculation / status helpers.
 *
 * Overdue model:
 *   - Open overdue = sum of salary_due > 0 (money still owed TO the employee).
 *   - New slip stores overdue_bf (brought forward) + salary_due (closing balance after this payment).
 *   - Slip payment (cash out): salary_paid = gross + overtime + travel + overdue_bf - salary_due
 *     • Half-pay:   bf=0, due=1900, gross=3800 → paid 1900, status overdue
 *     • Catch-up:   bf=1900, due=0,  gross=0    → paid 1900 via arrangement instalment
 *   - Tracking: pay_overdue.php lists open balances only
 *   - Settlement: payment arrangements (pa_apply_payment → payslip_pay_overdue)
 *
 * Month left (salary only — overdue is tracked separately):
 *   - Counts only this month's normal salary: gross + overtime + travel − salary_due
 *   - Arrangement catch-ups do NOT reduce month remaining
 */

function payslip_default_monthly_salary(): float
{
    return 3800.00;
}

/**
 * Normalize employment type to employee|intern.
 */
function employee_type_normalize(?string $raw, string $default = 'intern'): string
{
    $value = strtolower(trim((string) $raw));
    if ($value === 'employee' || $value === 'intern') {
        return $value;
    }
    return $default === 'employee' ? 'employee' : 'intern';
}

/**
 * Human labels for employment type.
 *
 * @return array{singular: string, plural: string, list_page: string, add_label: string}
 */
function employee_type_labels(string $type): array
{
    $type = employee_type_normalize($type);
    if ($type === 'employee') {
        return [
            'singular' => 'Employee',
            'plural' => 'Employees',
            'list_page' => 'employees.php',
            'add_label' => 'Add Employee',
        ];
    }
    return [
        'singular' => 'Intern',
        'plural' => 'Interns',
        'list_page' => 'interns.php',
        'add_label' => 'Add Intern',
    ];
}

/**
 * Default work-time values saved on every payslip unless overridden.
 *
 * @return array{
 *   standard_working_days: float,
 *   standard_working_hours: float,
 *   hours_worked: float,
 *   overtime_hours: float,
 *   overtime_holiday_hours: float,
 *   night_shifts: float,
 *   leave_days: float
 * }
 */
function payslip_work_time_defaults(): array
{
    return [
        'standard_working_days' => 21.0,
        'standard_working_hours' => 9.0,
        'hours_worked' => 9.0,
        'overtime_hours' => 0.0,
        'overtime_holiday_hours' => 0.0,
        'night_shifts' => 0.0,
        'leave_days' => 1.0,
    ];
}

/**
 * Resolve work-time fields from input, falling back to defaults.
 *
 * @return array{
 *   standard_working_days: float,
 *   standard_working_hours: float,
 *   hours_worked: float,
 *   overtime_hours: float,
 *   overtime_holiday_hours: float,
 *   night_shifts: float,
 *   leave_days: float
 * }
 */
function payslip_resolve_work_time(array $data): array
{
    $defaults = payslip_work_time_defaults();
    $out = [];
    foreach ($defaults as $key => $default) {
        $out[$key] = array_key_exists($key, $data)
            ? round((float) $data[$key], 2)
            : $default;
    }
    return $out;
}

/** @deprecated Prefer monthly salary; kept to sync legacy annual_salary column. */
function payslip_default_annual_salary(): float
{
    return round(payslip_default_monthly_salary() * 12, 2);
}

function payslip_payment_status(float $salaryDue): string
{
    return $salaryDue > 0.009 ? 'overdue' : 'paid';
}

/**
 * SQL expression for cash paid on a payslip row (includes overdue catch-up).
 * Used for slip totals / PDF — not for Month left.
 */
function payslip_sql_salary_paid_expr(string $alias = 'p'): string
{
    return "({$alias}.gross_salary + {$alias}.overtime + {$alias}.travel_allowance"
        . " + COALESCE({$alias}.overdue_bf, 0) - COALESCE({$alias}.salary_due, 0))";
}

/**
 * SQL expression for salary counted toward monthly entitlement (excludes overdue).
 * Normal slip: gross + OT + travel − salary_due (≈ amount paid toward this month).
 * Overdue-only slip (gross/OT/travel = 0): contributes 0.
 */
function payslip_sql_monthly_salary_paid_expr(string $alias = 'p'): string
{
    // Leading parentheses required so callers can use SUM{$expr} safely.
    return "(GREATEST(0, {$alias}.gross_salary + {$alias}.overtime + {$alias}.travel_allowance"
        . " - COALESCE({$alias}.salary_due, 0)))";
}

/**
 * Resolve an employee's monthly entitlement (source of truth).
 */
function payslip_employee_monthly_salary(mysqli $conn, string $employeeId): float
{
    $monthly = payslip_default_monthly_salary();

    $stmt = $conn->prepare(
        'SELECT monthly_salary, annual_salary FROM employees WHERE employee_id = ? LIMIT 1'
    );
    if ($stmt) {
        $stmt->bind_param('s', $employeeId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            if (isset($row['monthly_salary']) && (float) $row['monthly_salary'] > 0) {
                $monthly = (float) $row['monthly_salary'];
            } elseif (isset($row['annual_salary']) && (float) $row['annual_salary'] > 0) {
                $monthly = round((float) $row['annual_salary'] / 12, 2);
            }
        }
    }

    return round($monthly, 2);
}

/** @deprecated Use payslip_employee_monthly_salary(). */
function payslip_monthly_entitlement(float $annual): float
{
    return round($annual / 12, 2);
}

/**
 * Normal salary already paid toward monthly entitlement in a calendar month (Y-m).
 * Does not include arrangement catch-up amounts.
 */
function payslip_month_paid(mysqli $conn, string $employeeId, string $yearMonth): float
{
    if (!preg_match('/^\d{4}-\d{2}$/', $yearMonth)) {
        return 0.0;
    }
    $expr = payslip_sql_monthly_salary_paid_expr('p');
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM{$expr}, 0) AS paid
         FROM payslips p
         WHERE p.employee_id = ? AND DATE_FORMAT(p.pay_period, '%Y-%m') = ?"
    );
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('ss', $employeeId, $yearMonth);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return max(0, (float) ($row['paid'] ?? 0));
}

/**
 * Month remaining for an employee (salary only; overdue is separate).
 *
 * @return array{
 *   monthly: float,
 *   month_paid: float, month_remaining: float, year_month: string, month_label: string,
 *   open_overdue: float
 * }
 */
function payslip_period_balances(mysqli $conn, string $employeeId, ?string $asOfDate = null): array
{
    $asOfDate = $asOfDate ?: date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOfDate)) {
        $asOfDate = date('Y-m-d');
    }
    $yearMonth = date('Y-m', strtotime($asOfDate));
    $monthly = payslip_employee_monthly_salary($conn, $employeeId);
    $monthPaid = payslip_month_paid($conn, $employeeId, $yearMonth);
    $monthRemaining = max(0, round($monthly - $monthPaid, 2));

    return [
        'monthly' => $monthly,
        'month_paid' => round($monthPaid, 2),
        'month_remaining' => $monthRemaining,
        'year_month' => $yearMonth,
        'month_label' => date('M Y', strtotime($asOfDate)),
        'open_overdue' => payslip_get_carried_due($conn, $employeeId),
    ];
}

/**
 * Current open overdue for an employee (sum of unsettled shortfalls).
 * Settlement is only via payment arrangements — not create/bulk payslip.
 */
function payslip_get_carried_due(mysqli $conn, string $employeeId): float
{
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(salary_due), 0) AS due
         FROM payslips
         WHERE employee_id = ? AND salary_due > 0"
    );
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('s', $employeeId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return round((float) ($row['due'] ?? 0), 2);
}

/**
 * List employees who currently have open overdue.
 *
 * @return list<array<string,mixed>>
 */
function payslip_list_open_overdue(mysqli $conn): array
{
    $sql = "SELECT e.user_id, e.employee_id, e.first_name, e.last_name, e.position,
                   COALESCE(SUM(p.salary_due), 0) AS open_due
            FROM employees e
            INNER JOIN payslips p ON p.employee_id = e.employee_id AND p.salary_due > 0
            WHERE COALESCE(e.is_active, 1) = 1
            GROUP BY e.user_id, e.employee_id, e.first_name, e.last_name, e.position
            HAVING open_due > 0
            ORDER BY open_due DESC, e.first_name, e.last_name";
    $result = $conn->query($sql);
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $row['open_due'] = round((float) $row['open_due'], 2);
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * Mark open-overdue payslips as settled (used only by overdue payment flow).
 */
function payslip_settle_open_overdue(mysqli $conn, string $employeeId, ?int $beforePayslipId = null): int
{
    if ($beforePayslipId !== null) {
        $stmt = $conn->prepare(
            "UPDATE payslips
             SET salary_due = 0, payment_status = 'paid'
             WHERE employee_id = ?
               AND payslip_id < ?
               AND salary_due > 0"
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('si', $employeeId, $beforePayslipId);
    } else {
        $stmt = $conn->prepare(
            "UPDATE payslips
             SET salary_due = 0, payment_status = 'paid'
             WHERE employee_id = ? AND salary_due > 0"
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('s', $employeeId);
    }
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    return max(0, (int) $affected);
}

/**
 * Settle open overdue (internal — called by payment arrangements only).
 * Creates a payslip row recording the overdue payment and settles prior shortfalls.
 *
 * @return array{ok:bool,error?:string,payslip_id?:int,paid?:float,remaining?:float,open_before?:float}
 */
function payslip_pay_overdue(mysqli $conn, string $employeeId, float $amount, string $payDate): array
{
    $open = payslip_get_carried_due($conn, $employeeId);
    if ($open <= 0) {
        return ['ok' => false, 'error' => 'No open overdue for this employee.'];
    }

    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Payment amount must be greater than zero.'];
    }
    if ($amount > $open + 0.009) {
        return ['ok' => false, 'error' => 'Amount cannot exceed open overdue (R' . number_format($open, 2) . ').'];
    }

    $remaining = round($open - $amount, 2);

    $insert = payslip_insert($conn, [
        'employee_id' => $employeeId,
        'pay_period' => $payDate,
        'gross_salary' => 0,
        'overtime' => 0,
        'travel_allowance' => 0,
        'overdue_bf' => $open,
        'salary_due' => $remaining,
        'medical_aid' => 0,
        'paye' => 0,
        'uif' => 0,
        'advance_salary' => 0,
        'other_deductions' => 0,
        'net_salary' => $amount,
        'is_overdue_payment' => true,
    ]);

    if (!$insert['ok']) {
        return $insert;
    }

    // Clear prior shortfall rows; remainder (if any) lives on this payment slip
    $settled = payslip_settle_open_overdue($conn, $employeeId, (int) $insert['payslip_id']);
    $balances = payslip_period_balances($conn, $employeeId, $payDate);

    return [
        'ok' => true,
        'payslip_id' => $insert['payslip_id'],
        'paid' => $amount,
        'remaining' => $remaining,
        'open_before' => $open,
        'payment_status' => $insert['payment_status'],
        'net_salary' => $amount,
        'settled_prior' => $settled,
        'month_remaining' => $balances['month_remaining'],
        'month_label' => $balances['month_label'],
    ];
}

/**
 * Compute net / paid from components.
 *
 * @return array{salary_paid: float, net_salary: float, total_deductions: float, payment_status: string}
 */
function payslip_compute(array $data): array
{
    $gross = (float) ($data['gross_salary'] ?? 0);
    $overtime = (float) ($data['overtime'] ?? 0);
    $travel = (float) ($data['travel_allowance'] ?? 0);
    $overdueBf = (float) ($data['overdue_bf'] ?? 0);
    $closingDue = (float) ($data['salary_due'] ?? 0);
    $medical = (float) ($data['medical_aid'] ?? 0);
    $paye = (float) ($data['paye'] ?? 0);
    $uif = (float) ($data['uif'] ?? 0);
    $advance = (float) ($data['advance_salary'] ?? 0);
    $other = (float) ($data['other_deductions'] ?? 0);

    $totalDeductions = round($medical + $paye + $uif + $advance + $other, 2);
    $salaryPaid = round($gross + $overtime + $travel + $overdueBf - $closingDue, 2);
    if ($salaryPaid < 0) {
        $salaryPaid = 0.0;
    }
    $net = round($salaryPaid - $totalDeductions, 2);

    return [
        'salary_paid' => $salaryPaid,
        'net_salary' => $net,
        'total_deductions' => $totalDeductions,
        'payment_status' => payslip_payment_status($closingDue),
        'overdue_cleared' => max(0, round($overdueBf - $closingDue, 2)),
    ];
}

/**
 * For a normal monthly payslip: anything not paid vs (gross+OT+travel) becomes overdue.
 *
 * @return array{entitlement: float, amount_paid: float, salary_due: float}
 */
function payslip_shortfall_from_payment(float $gross, float $overtime, float $travel, float $amountPaid): array
{
    $entitlement = round($gross + $overtime + $travel, 2);
    $amountPaid = round($amountPaid, 2);
    if ($amountPaid < 0) {
        $amountPaid = 0.0;
    }
    if ($amountPaid > $entitlement) {
        $amountPaid = $entitlement;
    }
    $due = round(max(0, $entitlement - $amountPaid), 2);

    return [
        'entitlement' => $entitlement,
        'amount_paid' => $amountPaid,
        'salary_due' => $due,
    ];
}

/**
 * True when this row is an overdue-settlement payment (not a monthly salary slip).
 * Convention: gross = 0 and overdue_bf > 0 (created by payslip_pay_overdue).
 */
function payslip_is_overdue_payment(array $row): bool
{
    $gross = (float) ($row['gross_salary'] ?? 0);
    $bf = (float) ($row['overdue_bf'] ?? 0);
    return $bf > 0.009 && $gross < 0.009;
}

/**
 * Latest regular (non overdue-payment) payslip for an employee in a calendar month.
 */
function payslip_find_regular_for_month(mysqli $conn, string $employeeId, string $payPeriod): ?int
{
    if (!preg_match('/^\d{4}-\d{2}/', $payPeriod)) {
        return null;
    }
    $yearMonth = substr($payPeriod, 0, 7);
    // Overdue-only rows: gross=0 with overdue_bf > 0 — leave those alone.
    $stmt = $conn->prepare(
        "SELECT payslip_id FROM payslips
         WHERE employee_id = ?
           AND DATE_FORMAT(pay_period, '%Y-%m') = ?
           AND NOT (COALESCE(overdue_bf, 0) > 0 AND COALESCE(gross_salary, 0) = 0)
         ORDER BY payslip_id DESC
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ss', $employeeId, $yearMonth);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['payslip_id'] : null;
}

function payslip_insert(mysqli $conn, array $data): array
{
    $isOverduePayment = !empty($data['is_overdue_payment']);

    $gross = (float) ($data['gross_salary'] ?? 0);
    $overtime = (float) ($data['overtime'] ?? 0);
    $travel = (float) ($data['travel_allowance'] ?? 0);

    // Regular payslips must never pay/clear prior overdue.
    // If amount_paid is given, shortfall vs gross(+OT+travel) becomes this month's overdue.
    if (!$isOverduePayment) {
        $data['overdue_bf'] = 0;
        if (array_key_exists('amount_paid', $data)) {
            $split = payslip_shortfall_from_payment($gross, $overtime, $travel, (float) $data['amount_paid']);
            $data['salary_due'] = $split['salary_due'];
        } elseif (isset($data['net_salary']) && !isset($data['salary_due'])) {
            // Back-compat: treat provided net (+ deductions later) carefully — prefer amount_paid
            $data['salary_due'] = 0;
        }
    }

    $overdueBf = round((float) ($data['overdue_bf'] ?? 0), 2);
    $closingDue = round((float) ($data['salary_due'] ?? 0), 2);
    $computed = payslip_compute([
        'gross_salary' => $gross,
        'overtime' => $overtime,
        'travel_allowance' => $travel,
        'overdue_bf' => $overdueBf,
        'salary_due' => $closingDue,
        'medical_aid' => $data['medical_aid'] ?? 0,
        'paye' => $data['paye'] ?? 0,
        'uif' => $data['uif'] ?? 0,
        'advance_salary' => $data['advance_salary'] ?? 0,
        'other_deductions' => $data['other_deductions'] ?? 0,
    ]);

    // For overdue-only payments keep explicit net; otherwise use computed paid-after-shortfall
    if ($isOverduePayment && isset($data['net_salary'])) {
        $net = (float) $data['net_salary'];
    } else {
        $net = $computed['net_salary'];
    }
    $totalDeductions = $computed['total_deductions'];
    $paymentStatus = $computed['payment_status'];

    $employeeId = $data['employee_id'];
    $payPeriod = $data['pay_period'];
    $medical = (float) ($data['medical_aid'] ?? 0);
    $paye = (float) ($data['paye'] ?? 0);
    $uif = (float) ($data['uif'] ?? 0);
    $advance = (float) ($data['advance_salary'] ?? 0);
    $other = (float) ($data['other_deductions'] ?? 0);
    $work = payslip_resolve_work_time($data);
    $standardWorkingDays = $work['standard_working_days'];
    $standardWorkingHours = $work['standard_working_hours'];
    $hoursWorked = $work['hours_worked'];
    $overtimeHours = $work['overtime_hours'];
    $overtimeHolidayHours = $work['overtime_holiday_hours'];
    $nightShifts = $work['night_shifts'];
    $leaveDays = $work['leave_days'];

    // Regular slips: update the latest one for this employee in the same month
    // instead of creating another duplicate row.
    $existingId = null;
    if (!$isOverduePayment) {
        $existingId = payslip_find_regular_for_month($conn, $employeeId, $payPeriod);
    }

    if ($existingId !== null) {
        $stmt = $conn->prepare(
            "UPDATE payslips SET
                pay_period = ?, gross_salary = ?, overtime = ?, travel_allowance = ?,
                overdue_bf = ?, salary_due = ?, medical_aid = ?, paye = ?, uif = ?,
                advance_salary = ?, other_deductions = ?, total_deductions = ?, net_salary = ?, payment_status = ?,
                standard_working_days = ?, standard_working_hours = ?, hours_worked = ?,
                overtime_hours = ?, overtime_holiday_hours = ?, night_shifts = ?, leave_days = ?,
                generated_at = CURRENT_TIMESTAMP
             WHERE payslip_id = ?"
        );
        if (!$stmt) {
            return ['ok' => false, 'error' => $conn->error];
        }
        $stmt->bind_param(
            'sddddddddddddsdddddddi',
            $payPeriod,
            $gross,
            $overtime,
            $travel,
            $overdueBf,
            $closingDue,
            $medical,
            $paye,
            $uif,
            $advance,
            $other,
            $totalDeductions,
            $net,
            $paymentStatus,
            $standardWorkingDays,
            $standardWorkingHours,
            $hoursWorked,
            $overtimeHours,
            $overtimeHolidayHours,
            $nightShifts,
            $leaveDays,
            $existingId
        );
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            return ['ok' => false, 'error' => $error];
        }
        $stmt->close();

        return [
            'ok' => true,
            'payslip_id' => $existingId,
            'updated' => true,
            'payment_status' => $paymentStatus,
            'total_deductions' => $totalDeductions,
            'net_salary' => $net,
            'salary_paid' => $computed['salary_paid'],
            'overdue_bf' => $overdueBf,
            'salary_due' => $closingDue,
            'overdue_cleared' => 0.0,
            'is_overdue_payment' => false,
            'work_time' => $work,
        ];
    }

    $stmt = $conn->prepare(
        "INSERT INTO payslips (
            employee_id, pay_period, gross_salary, overtime, travel_allowance,
            overdue_bf, salary_due, medical_aid, paye, uif, advance_salary,
            other_deductions, total_deductions, net_salary, payment_status,
            standard_working_days, standard_working_hours, hours_worked,
            overtime_hours, overtime_holiday_hours, night_shifts, leave_days
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        return ['ok' => false, 'error' => $conn->error];
    }

    $stmt->bind_param(
        'ssddddddddddddsddddddd',
        $employeeId,
        $payPeriod,
        $gross,
        $overtime,
        $travel,
        $overdueBf,
        $closingDue,
        $medical,
        $paye,
        $uif,
        $advance,
        $other,
        $totalDeductions,
        $net,
        $paymentStatus,
        $standardWorkingDays,
        $standardWorkingHours,
        $hoursWorked,
        $overtimeHours,
        $overtimeHolidayHours,
        $nightShifts,
        $leaveDays
    );

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        return ['ok' => false, 'error' => $error];
    }

    $id = (int) $stmt->insert_id;
    $stmt->close();

    return [
        'ok' => true,
        'payslip_id' => $id,
        'updated' => false,
        'payment_status' => $paymentStatus,
        'total_deductions' => $totalDeductions,
        'net_salary' => $net,
        'salary_paid' => $computed['salary_paid'],
        'overdue_bf' => $overdueBf,
        'salary_due' => $closingDue,
        'overdue_cleared' => $isOverduePayment ? $computed['overdue_cleared'] : 0.0,
        'is_overdue_payment' => $isOverduePayment,
        'work_time' => $work,
    ];
}

function payslip_exists_for_period(mysqli $conn, string $employeeId, string $payPeriod): bool
{
    return payslip_find_regular_for_month($conn, $employeeId, $payPeriod) !== null;
}

/**
 * Safe filename fragment from employee name (or ID fallback).
 */
function payslip_export_name_slug(array $data): string
{
    $name = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
    if ($name === '') {
        $name = (string) ($data['employee_id'] ?? 'employee');
    }
    $slug = preg_replace('/[^a-zA-Z0-9]+/', '_', $name);
    $slug = trim((string) $slug, '_');
    return $slug !== '' ? $slug : 'employee';
}
