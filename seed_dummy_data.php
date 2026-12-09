<?php
/**
 * Seed dummy data for local play / demos.
 *
 * Modes:
 *   php seed_dummy_data.php            → current month (default)
 *   php seed_dummy_data.php month      → same as default
 *   php seed_dummy_data.php year       → full calendar year (current year)
 *   php seed_dummy_data.php 2025       → full calendar year 2025
 *
 * Current-month mode:
 *   Clears payslips. Most employees unpaid this month.
 *   A few carry open overdue from last month (half-pay shortfall).
 *
 * Year mode:
 *   Simulates Jan–Dec with half-pays and overdue catch-ups via arrangements.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/payment_arrangements.php';

if (PHP_SAPI !== 'cli') {
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        die('CLI or localhost only.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

function out(string $msg): void
{
    echo $msg . PHP_EOL;
}

$adminUser = 'admin';
$adminPass = 'admin123';
$adminHash = password_hash($adminPass, PASSWORD_DEFAULT);
$adminEmail = 'admin@demo.local';

$MONTHLY = 3800.00;
$HALF = 1900.00;
$YEARLY = round($MONTHLY * 12, 2);

$arg = PHP_SAPI === 'cli' ? ($argv[1] ?? 'month') : ($_GET['mode'] ?? 'month');
$arg = strtolower(trim((string) $arg));

$mode = 'month';
$YEAR = (int) date('Y');
if ($arg === 'year') {
    $mode = 'year';
} elseif (ctype_digit($arg)) {
    $mode = 'year';
    $YEAR = (int) $arg;
} elseif ($arg !== 'month' && $arg !== '') {
    out('Usage: php seed_dummy_data.php [month|year|YYYY]');
    exit(1);
}

if ($YEAR < 2000 || $YEAR > 2100) {
    out('Invalid year. Use e.g. php seed_dummy_data.php 2025');
    exit(1);
}

$NOW_YEAR = (int) date('Y');
$NOW_MONTH = (int) date('n');
$PREV_MONTH = $NOW_MONTH === 1 ? 12 : $NOW_MONTH - 1;
$PREV_YEAR = $NOW_MONTH === 1 ? $NOW_YEAR - 1 : $NOW_YEAR;

if ($mode === 'month') {
    out('Seeding current-month payroll snapshot...');
    out(sprintf(
        '  Monthly salary: R%s  |  Focus: %s (unpaid) + a few open overdues from %s',
        number_format($MONTHLY, 2),
        date('F Y'),
        date('F Y', mktime(0, 0, 0, $PREV_MONTH, 1, $PREV_YEAR))
    ));
} else {
    out('Seeding full-year payroll simulation...');
    out(sprintf(
        '  Monthly salary: R%s  |  Period: %d-01 → %d-12',
        number_format($MONTHLY, 2),
        $YEAR,
        $YEAR
    ));
}

$conn->begin_transaction();

try {
    $stmt = $conn->prepare(
        "INSERT INTO users (username, password, email, role, mfa_secret, mfa_enabled)
         VALUES (?, ?, ?, 'admin', NULL, 0)
         ON DUPLICATE KEY UPDATE
           password = VALUES(password),
           email = VALUES(email),
           role = 'admin',
           mfa_secret = NULL,
           mfa_enabled = 0"
    );
    $stmt->bind_param('sss', $adminUser, $adminHash, $adminEmail);
    $stmt->execute();
    $stmt->close();

    $conn->query('UPDATE users SET mfa_enabled = 0, mfa_secret = NULL');
    out("Admin ready: username={$adminUser} password={$adminPass} (MFA off)");

    // [id, first, last, position, employment_type, address, contact, email, is_active]
    $extraEmployees = [
        ['9901015800081', 'Thabo', 'Molefe', 'Intern', 'intern', '12 Church Street, Pretoria, 0002', '0821112233', 'thabo.molefe@demo.local', 1],
        ['0003035801082', 'Lerato', 'Nkosi', 'Intern', 'intern', '88 Main Rd, Johannesburg, 2001', '0832223344', 'lerato.nkosi@demo.local', 1],
        ['0107075802083', 'Sipho', 'Dlamini', 'Junior Developer', 'employee', '5 Oxford Ave, Sandton, 2196', '0843334455', 'sipho.dlamini@demo.local', 1],
        ['9809095803084', 'Aisha', 'Patel', 'Intern', 'intern', '21 Long Street, Cape Town, 8001', '0714445566', 'aisha.patel@demo.local', 1],
        ['9705055804085', 'Johan', 'van der Berg', 'Intern', 'intern', '9 Voortrekker Rd, Centurion, 0157', '0725556677', 'johan.vdb@demo.local', 0],
    ];

    $insEmp = $conn->prepare(
        "INSERT INTO employees (employee_id, first_name, last_name, position, employment_type, address, contact_no, email, monthly_salary, annual_salary, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           first_name = VALUES(first_name),
           last_name = VALUES(last_name),
           position = VALUES(position),
           employment_type = VALUES(employment_type),
           address = VALUES(address),
           contact_no = VALUES(contact_no),
           email = VALUES(email),
           monthly_salary = VALUES(monthly_salary),
           annual_salary = VALUES(annual_salary),
           is_active = VALUES(is_active)"
    );

    foreach ($extraEmployees as $e) {
        $monthly = $MONTHLY;
        $annual = $YEARLY;
        $insEmp->bind_param(
            'ssssssssddi',
            $e[0],
            $e[1],
            $e[2],
            $e[3],
            $e[4],
            $e[5],
            $e[6],
            $e[7],
            $monthly,
            $annual,
            $e[8]
        );
        $insEmp->execute();
    }
    $insEmp->close();

    $conn->query("UPDATE employees SET monthly_salary = {$MONTHLY}, annual_salary = {$YEARLY}");
    $conn->query(
        "UPDATE employees
         SET employment_type = CASE
           WHEN LOWER(COALESCE(position, '')) LIKE '%intern%' THEN 'intern'
           ELSE 'employee'
         END
         WHERE employment_type IS NULL OR employment_type = ''"
    );
    out('Extra employees upserted: ' . count($extraEmployees));
    out('Monthly salary set to R' . number_format($MONTHLY, 2) . ' for all employees');

    $conn->query('DELETE FROM payment_arrangement_payments');
    $conn->query('DELETE FROM payment_arrangements');
    $conn->query('DELETE FROM payslips');
    out('Cleared existing payslips and arrangements');

    $employees = [];
    $res = $conn->query('SELECT employee_id, first_name, last_name, is_active FROM employees ORDER BY user_id');
    while ($row = $res->fetch_assoc()) {
        $employees[] = $row;
    }

    $count = 0;
    $activeCount = 0;
    $halfCount = 0;
    $catchCount = 0;
    $openDueEmployees = 0;
    $unpaidThisMonth = 0;

    $uid = null;
    $uRes = $conn->query("SELECT user_id FROM users WHERE username = 'admin' LIMIT 1");
    if ($uRes && ($u = $uRes->fetch_assoc())) {
        $uid = (int) $u['user_id'];
    }

    if ($mode === 'month') {
        // A few active employees get last-month half-pay → open overdue (not caught up).
        // Everyone stays unpaid for the current month (no current-month payslips).
        $overdueIndexes = [0, 2, 4]; // first, third, fifth active employee
        $activeIndex = 0;

        foreach ($employees as $emp) {
            $eid = $emp['employee_id'];
            $active = (int) $emp['is_active'] === 1;

            if (!$active) {
                out(sprintf('  %s %s: inactive — skipped', $emp['first_name'], $emp['last_name']));
                continue;
            }

            $activeCount++;
            $unpaidThisMonth++;

            if (in_array($activeIndex, $overdueIndexes, true)) {
                $period = sprintf('%d-%02d-25', $PREV_YEAR, $PREV_MONTH);
                $insert = payslip_insert($conn, [
                    'employee_id' => $eid,
                    'pay_period' => $period,
                    'gross_salary' => $MONTHLY,
                    'overtime' => 0,
                    'travel_allowance' => 0,
                    'amount_paid' => $HALF,
                    'medical_aid' => 0,
                    'paye' => 0,
                    'uif' => 0,
                    'advance_salary' => 0,
                ]);
                if (!$insert['ok']) {
                    throw new RuntimeException("Payslip insert failed for {$eid} {$period}: " . $insert['error']);
                }
                $count++;
                $halfCount++;
                $openDue = payslip_get_carried_due($conn, $eid);
                if ($openDue > 0) {
                    $openDueEmployees++;
                }
                out(sprintf(
                    '  %s %s: unpaid this month · open overdue R%s (from %s half-pay)',
                    $emp['first_name'],
                    $emp['last_name'],
                    number_format($openDue, 2),
                    date('M Y', mktime(0, 0, 0, $PREV_MONTH, 1, $PREV_YEAR))
                ));
            } else {
                out(sprintf(
                    '  %s %s: unpaid this month · no overdue',
                    $emp['first_name'],
                    $emp['last_name']
                ));
            }

            $activeIndex++;
        }
    } else {
        /**
         * Half-pay month indices (0=Jan … 11=Dec).
         * Each half-pay creates R1,900 overdue; matching catch month settles it via an arrangement.
         */
        $patterns = [
            ['half' => [2, 6], 'catch' => [3, 7]],
            ['half' => [1, 8], 'catch' => [4, 9]],
            ['half' => [3, 9], 'catch' => [5, 10]],
            ['half' => [0, 5], 'catch' => [2, 7]],
            ['half' => [4, 10], 'catch' => [6, 11]],
        ];
        $END_MONTH = 12;

        foreach ($employees as $i => $emp) {
            $eid = $emp['employee_id'];
            $active = (int) $emp['is_active'] === 1;

            if (!$active) {
                $insert = payslip_insert($conn, [
                    'employee_id' => $eid,
                    'pay_period' => sprintf('%d-08-25', $YEAR),
                    'gross_salary' => $MONTHLY,
                    'overtime' => 0,
                    'travel_allowance' => 0,
                    'salary_due' => 0,
                    'medical_aid' => 0,
                    'paye' => 0,
                    'uif' => 0,
                    'advance_salary' => 0,
                    'net_salary' => $MONTHLY,
                ]);
                if ($insert['ok']) {
                    $count++;
                }
                continue;
            }

            $activeCount++;
            $pattern = $patterns[$i % count($patterns)];
            $halfSet = array_flip($pattern['half']);
            $catchSet = array_flip($pattern['catch']);
            $yearPaid = 0.0;

            for ($m = 1; $m <= $END_MONTH; $m++) {
                $mi = $m - 1;
                $period = sprintf('%d-%02d-25', $YEAR, $m);
                $isHalf = isset($halfSet[$mi]);
                $isCatch = isset($catchSet[$mi]);

                $insert = payslip_insert($conn, [
                    'employee_id' => $eid,
                    'pay_period' => $period,
                    'gross_salary' => $MONTHLY,
                    'overtime' => 0,
                    'travel_allowance' => 0,
                    'amount_paid' => $isHalf ? $HALF : $MONTHLY,
                    'medical_aid' => 0,
                    'paye' => 0,
                    'uif' => 0,
                    'advance_salary' => 0,
                ]);

                if (!$insert['ok']) {
                    throw new RuntimeException("Payslip insert failed for {$eid} {$period}: " . $insert['error']);
                }
                $count++;
                $yearPaid += (float) $insert['net_salary'];
                if ($isHalf) {
                    $halfCount++;
                }

                if ($isCatch) {
                    $openDue = payslip_get_carried_due($conn, $eid);
                    if ($openDue > 0) {
                        $payDate = sprintf('%d-%02d-28', $YEAR, $m);
                        $created = pa_create($conn, [
                            'employee_id' => $eid,
                            'original_amount' => $openDue,
                            'instalment_type' => 'fixed',
                            'instalment_amount' => $openDue,
                            'start_date' => $payDate,
                            'notes' => 'Seed catch-up arrangement',
                        ], $uid ?? null);
                        if (!$created['ok']) {
                            throw new RuntimeException("Arrangement create failed for {$eid} {$payDate}: " . ($created['error'] ?? ''));
                        }
                        $arrId = (int) $created['id'];
                        $approved = pa_approve($conn, $arrId, $uid ?? null);
                        if (!$approved['ok']) {
                            throw new RuntimeException("Arrangement approve failed for {$eid} {$payDate}: " . ($approved['error'] ?? ''));
                        }
                        $paid = pa_apply_payment(
                            $conn,
                            $arrId,
                            $openDue,
                            $payDate,
                            $uid ?? null,
                            'Seed catch-up instalment'
                        );
                        if (!$paid['ok']) {
                            throw new RuntimeException("Arrangement payment failed for {$eid} {$payDate}: " . ($paid['error'] ?? ''));
                        }
                        $count++;
                        $yearPaid += (float) $paid['paid'];
                        $catchCount++;
                    }
                }
            }

            $lastDue = payslip_get_carried_due($conn, $eid);
            if ($lastDue > 0) {
                $openDueEmployees++;
            }

            $remaining = max(0, round($YEARLY - $yearPaid, 2));
            out(sprintf(
                '  %s %s: paid R%s · left R%s%s',
                $emp['first_name'],
                $emp['last_name'],
                number_format($yearPaid, 2),
                number_format($remaining, 2),
                $lastDue > 0 ? ' · open due R' . number_format($lastDue, 2) : ''
            ));
        }
    }

    $conn->query('DELETE FROM audit_log');
    $audit = $conn->prepare(
        "INSERT INTO audit_log (user_id, username, action, entity_type, entity_id, old_values, new_values)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $note = json_encode([
        'note' => $mode === 'month'
            ? 'current-month unpaid + few overdues seed'
            : 'full-year payroll + overdue settlement seed',
        'mode' => $mode,
        'year' => $mode === 'month' ? $NOW_YEAR : $YEAR,
        'month' => $mode === 'month' ? $NOW_MONTH : null,
        'monthly' => $MONTHLY,
        'yearly' => $YEARLY,
    ]);
    $samples = [
        [$uid, 'admin', 'login', 'auth', (string) $uid, null, null],
        [$uid, 'admin', 'create', 'payslip', 'seed', null, $note],
        [$uid, 'admin', 'instalment', 'payment_arrangement', 'seed', null, $note],
    ];
    foreach ($samples as $a) {
        $audit->bind_param('issssss', $a[0], $a[1], $a[2], $a[3], $a[4], $a[5], $a[6]);
        $audit->execute();
    }
    $audit->close();

    $conn->commit();

    $empCount = (int) $conn->query('SELECT COUNT(*) c FROM employees')->fetch_assoc()['c'];
    $payCount = (int) $conn->query('SELECT COUNT(*) c FROM payslips')->fetch_assoc()['c'];
    $overdue = (int) $conn->query("SELECT COUNT(*) c FROM payslips WHERE payment_status='overdue'")->fetch_assoc()['c'];

    $openDueTotal = 0.0;
    $openRows = payslip_list_open_overdue($conn);
    foreach ($openRows as $r) {
        $openDueTotal += (float) $r['open_due'];
    }

    out('');
    out('Done.');
    out("Employees:     {$empCount} ({$activeCount} active)");
    if ($mode === 'month') {
        out('Focus month:   ' . date('F Y'));
        out("Unpaid now:    {$unpaidThisMonth} active employees (no payslip this month)");
        out("Payslips:      {$payCount} (prior-month half-pays only)");
        out("Half-pay rows: {$halfCount}");
    } else {
        out("Months:        Jan–Dec {$YEAR}");
        out("Payslips:      {$payCount} (inserted {$count})");
        out("Half-pay rows: {$halfCount} (created overdue shortfalls)");
        out("Catch-up rows: {$catchCount} (settled via arrangements)");
    }
    out("Overdue rows:  {$overdue} still marked overdue");
    out("Open due now:  {$openDueEmployees} employees · R" . number_format($openDueTotal, 2));
    out('');
    out('Login at /payslip_system/ with:');
    out("  username: {$adminUser}");
    out("  password: {$adminPass}");
    out('  MFA: disabled');
} catch (Throwable $e) {
    $conn->rollback();
    out('FAILED: ' . $e->getMessage());
    exit(1);
}
