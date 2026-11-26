<?php
/**
 * Lightweight schema upgrades (safe to run on every request).
 */

function schema_ensure(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $col = $conn->query("SHOW COLUMNS FROM employees LIKE 'annual_salary'");
    if ($col && $col->num_rows === 0) {
        $conn->query(
            "ALTER TABLE employees
             ADD COLUMN annual_salary DECIMAL(12,2) NOT NULL DEFAULT 45600.00
             AFTER email"
        );
        $conn->query('UPDATE employees SET annual_salary = 45600.00 WHERE annual_salary IS NULL OR annual_salary = 0');
    }

    $monthlyCol = $conn->query("SHOW COLUMNS FROM employees LIKE 'monthly_salary'");
    if ($monthlyCol && $monthlyCol->num_rows === 0) {
        $conn->query(
            "ALTER TABLE employees
             ADD COLUMN monthly_salary DECIMAL(12,2) NOT NULL DEFAULT 3800.00
             AFTER email"
        );
        // Backfill from annual if present, else default monthly
        $conn->query(
            'UPDATE employees
             SET monthly_salary = CASE
               WHEN annual_salary IS NOT NULL AND annual_salary > 0 THEN ROUND(annual_salary / 12, 2)
               ELSE 3800.00
             END
             WHERE monthly_salary IS NULL OR monthly_salary = 0'
        );
    } else {
        $conn->query(
            'UPDATE employees
             SET monthly_salary = ROUND(annual_salary / 12, 2)
             WHERE (monthly_salary IS NULL OR monthly_salary = 0)
               AND annual_salary IS NOT NULL AND annual_salary > 0'
        );
    }

    // Keep legacy annual column in sync from monthly (source of truth)
    $conn->query(
        'UPDATE employees
         SET annual_salary = ROUND(monthly_salary * 12, 2)
         WHERE monthly_salary IS NOT NULL AND monthly_salary > 0
           AND (annual_salary IS NULL OR annual_salary = 0)'
    );

    $dueCol = $conn->query("SHOW COLUMNS FROM payslips LIKE 'overdue_bf'");
    if ($dueCol && $dueCol->num_rows === 0) {
        $conn->query(
            "ALTER TABLE payslips
             ADD COLUMN overdue_bf DECIMAL(10,2) NOT NULL DEFAULT 0.00
             AFTER travel_allowance"
        );
    }

    $otherDedCol = $conn->query("SHOW COLUMNS FROM payslips LIKE 'other_deductions'");
    if ($otherDedCol && $otherDedCol->num_rows === 0) {
        $conn->query(
            "ALTER TABLE payslips
             ADD COLUMN other_deductions DECIMAL(10,2) NOT NULL DEFAULT 0.00
             AFTER advance_salary"
        );
    }

    $workTimeCols = [
        'standard_working_days' => "DECIMAL(10,2) NOT NULL DEFAULT 21.00 AFTER payment_status",
        'standard_working_hours' => "DECIMAL(10,2) NOT NULL DEFAULT 9.00 AFTER standard_working_days",
        'hours_worked' => "DECIMAL(10,2) NOT NULL DEFAULT 9.00 AFTER standard_working_hours",
        'overtime_hours' => "DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER hours_worked",
        'overtime_holiday_hours' => "DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER overtime_hours",
        'night_shifts' => "DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER overtime_holiday_hours",
        'leave_days' => "DECIMAL(10,2) NOT NULL DEFAULT 1.00 AFTER night_shifts",
    ];
    foreach ($workTimeCols as $colName => $definition) {
        $col = $conn->query("SHOW COLUMNS FROM payslips LIKE '{$colName}'");
        if ($col && $col->num_rows === 0) {
            $conn->query("ALTER TABLE payslips ADD COLUMN {$colName} {$definition}");
        }
    }

    $typeCol = $conn->query("SHOW COLUMNS FROM employees LIKE 'employment_type'");
    if ($typeCol && $typeCol->num_rows === 0) {
        $conn->query(
            "ALTER TABLE employees
             ADD COLUMN employment_type ENUM('employee','intern') NOT NULL DEFAULT 'intern'
             AFTER position"
        );
        $conn->query(
            "UPDATE employees
             SET employment_type = CASE
               WHEN LOWER(COALESCE(position, '')) LIKE '%intern%' THEN 'intern'
               ELSE 'employee'
             END"
        );
    }

    schema_ensure_payment_arrangements($conn);
}

/**
 * Payment arrangements + instalment payment history.
 */
function schema_ensure_payment_arrangements(mysqli $conn): void
{
    $conn->query(
        "CREATE TABLE IF NOT EXISTS payment_arrangements (
            id INT(11) NOT NULL AUTO_INCREMENT,
            employee_id VARCHAR(50) NOT NULL,
            original_amount DECIMAL(12,2) NOT NULL,
            instalment_type ENUM('fixed','percentage') NOT NULL DEFAULT 'fixed',
            payment_percentage DECIMAL(7,3) DEFAULT NULL,
            instalment_amount DECIMAL(12,2) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            outstanding_balance DECIMAL(12,2) NOT NULL,
            status ENUM('draft','approved','active','completed','cancelled') NOT NULL DEFAULT 'draft',
            notes TEXT DEFAULT NULL,
            cancel_reason TEXT DEFAULT NULL,
            created_by INT(11) DEFAULT NULL,
            approved_by INT(11) DEFAULT NULL,
            cancelled_by INT(11) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            approved_at DATETIME DEFAULT NULL,
            cancelled_at DATETIME DEFAULT NULL,
            completed_at DATETIME DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_pa_employee (employee_id),
            KEY idx_pa_status (status),
            KEY idx_pa_dates (start_date, end_date)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS payment_arrangement_payments (
            id INT(11) NOT NULL AUTO_INCREMENT,
            arrangement_id INT(11) NOT NULL,
            payslip_id INT(11) DEFAULT NULL,
            payment_date DATE NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            balance_before DECIMAL(12,2) NOT NULL,
            balance_after DECIMAL(12,2) NOT NULL,
            notes VARCHAR(255) DEFAULT NULL,
            created_by INT(11) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_pap_arrangement (arrangement_id),
            KEY idx_pap_payslip (payslip_id)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );
}
