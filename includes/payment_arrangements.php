<?php
/**
 * Payment arrangements for outstanding / overdue salary.
 *
 * Supports fixed-amount and percentage-based instalments, automatic balance
 * calculations, payment history, and carry-forward of outstanding balances.
 * Approved / active arrangements cannot be silently altered or cancelled —
 * changes require an explicit cancel (with reason) or a new arrangement.
 */

require_once __DIR__ . '/payslip_helpers.php';

/** @return list<string> */
function pa_locked_statuses(): array
{
    return ['approved', 'active', 'completed', 'cancelled'];
}

function pa_is_locked(array $row): bool
{
    return in_array((string) ($row['status'] ?? ''), pa_locked_statuses(), true);
}

function pa_is_payable(array $row): bool
{
    $status = (string) ($row['status'] ?? '');
    $balance = (float) ($row['outstanding_balance'] ?? 0);
    return in_array($status, ['approved', 'active'], true) && $balance > 0.009;
}

function pa_status_label(string $status): string
{
    $map = [
        'draft' => 'Draft',
        'approved' => 'Approved',
        'active' => 'Active',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];
    return $map[$status] ?? ucfirst($status);
}

function pa_status_badge_class(string $status): string
{
    switch ($status) {
        case 'draft':
            return 'text-bg-secondary';
        case 'approved':
            return 'text-bg-info';
        case 'active':
            return 'text-bg-primary';
        case 'completed':
            return 'text-bg-success';
        case 'cancelled':
            return 'text-bg-danger';
        default:
            return 'text-bg-secondary';
    }
}

/**
 * Compute instalment amount and expected end date.
 *
 * @return array{ok:bool,error?:string,instalment_amount?:float,payment_percentage?:?float,end_date?:string,instalment_count?:int}
 */
function pa_calculate_plan(
    float $originalAmount,
    string $instalmentType,
    ?float $paymentPercentage,
    ?float $instalmentAmount,
    string $startDate
): array {
    $originalAmount = round($originalAmount, 2);
    if ($originalAmount <= 0) {
        return ['ok' => false, 'error' => 'Original amount due must be greater than zero.'];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        return ['ok' => false, 'error' => 'Start date is invalid.'];
    }

    $instalmentType = strtolower(trim($instalmentType));
    if (!in_array($instalmentType, ['fixed', 'percentage'], true)) {
        return ['ok' => false, 'error' => 'Instalment type must be fixed or percentage.'];
    }

    $pct = null;
    if ($instalmentType === 'percentage') {
        $pct = round((float) $paymentPercentage, 3);
        if ($pct <= 0 || $pct > 100) {
            return ['ok' => false, 'error' => 'Payment percentage must be between 0 and 100.'];
        }
        $instalment = round($originalAmount * ($pct / 100), 2);
        if ($instalment <= 0) {
            return ['ok' => false, 'error' => 'Percentage produces a zero instalment amount.'];
        }
    } else {
        $instalment = round((float) $instalmentAmount, 2);
        if ($instalment <= 0) {
            return ['ok' => false, 'error' => 'Instalment amount must be greater than zero.'];
        }
        if ($instalment > $originalAmount + 0.009) {
            return ['ok' => false, 'error' => 'Instalment amount cannot exceed the original amount due.'];
        }
        $pct = round(($instalment / $originalAmount) * 100, 3);
    }

    $count = (int) max(1, (int) ceil($originalAmount / $instalment));
    $endTs = strtotime($startDate . ' +' . max(0, $count - 1) . ' months');
    if ($endTs === false) {
        return ['ok' => false, 'error' => 'Could not calculate end date.'];
    }

    return [
        'ok' => true,
        'instalment_amount' => $instalment,
        'payment_percentage' => $pct,
        'end_date' => date('Y-m-d', $endTs),
        'instalment_count' => $count,
    ];
}

/**
 * Next scheduled instalment for an arrangement (capped at remaining balance).
 */
function pa_next_instalment_amount(array $row): float
{
    $balance = round((float) ($row['outstanding_balance'] ?? 0), 2);
    $instalment = round((float) ($row['instalment_amount'] ?? 0), 2);
    if ($balance <= 0 || $instalment <= 0) {
        return 0.0;
    }
    return round(min($balance, $instalment), 2);
}

/**
 * Total paid toward an arrangement.
 */
function pa_total_paid(mysqli $conn, int $arrangementId): float
{
    $stmt = $conn->prepare(
        'SELECT COALESCE(SUM(amount), 0) AS paid
         FROM payment_arrangement_payments
         WHERE arrangement_id = ?'
    );
    if (!$stmt) {
        return 0.0;
    }
    $stmt->bind_param('i', $arrangementId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return round((float) ($row['paid'] ?? 0), 2);
}

/**
 * @return list<array<string,mixed>>
 */
function pa_list_payments(mysqli $conn, int $arrangementId): array
{
    $stmt = $conn->prepare(
        'SELECT * FROM payment_arrangement_payments
         WHERE arrangement_id = ?
         ORDER BY payment_date ASC, id ASC'
    );
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('i', $arrangementId);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $row['amount'] = round((float) $row['amount'], 2);
        $row['balance_before'] = round((float) $row['balance_before'], 2);
        $row['balance_after'] = round((float) $row['balance_after'], 2);
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function pa_get(mysqli $conn, int $id): ?array
{
    $stmt = $conn->prepare('SELECT * FROM payment_arrangements WHERE id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    return pa_normalize_row($row);
}

/**
 * Active / approved arrangement for an employee (at most one payable plan).
 */
function pa_get_active_for_employee(mysqli $conn, string $employeeId): ?array
{
    $stmt = $conn->prepare(
        "SELECT * FROM payment_arrangements
         WHERE employee_id = ?
           AND status IN ('approved','active')
           AND outstanding_balance > 0
         ORDER BY FIELD(status,'active','approved'), start_date ASC, id ASC
         LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $employeeId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? pa_normalize_row($row) : null;
}

/**
 * @return array<string,mixed>
 */
function pa_normalize_row(array $row): array
{
    $row['id'] = (int) $row['id'];
    $row['original_amount'] = round((float) $row['original_amount'], 2);
    $row['instalment_amount'] = round((float) $row['instalment_amount'], 2);
    $row['outstanding_balance'] = round((float) $row['outstanding_balance'], 2);
    $row['payment_percentage'] = $row['payment_percentage'] !== null
        ? round((float) $row['payment_percentage'], 3)
        : null;
    $row['next_instalment'] = pa_next_instalment_amount($row);
    $calc = pa_calculate_plan(
        $row['original_amount'],
        (string) $row['instalment_type'],
        $row['payment_percentage'],
        $row['instalment_amount'],
        (string) $row['start_date']
    );
    $row['instalment_count'] = $calc['ok'] ? (int) $calc['instalment_count'] : null;
    return $row;
}

/**
 * @return list<array<string,mixed>>
 */
function pa_list(mysqli $conn, ?string $status = null, ?string $employeeId = null): array
{
    $sql = "SELECT pa.*, e.first_name, e.last_name, e.position, e.employment_type
            FROM payment_arrangements pa
            LEFT JOIN employees e ON e.employee_id = pa.employee_id
            WHERE 1=1";
    $types = '';
    $params = [];

    if ($status !== null && $status !== '' && $status !== 'all') {
        $sql .= ' AND pa.status = ?';
        $types .= 's';
        $params[] = $status;
    }
    if ($employeeId !== null && $employeeId !== '') {
        $sql .= ' AND pa.employee_id = ?';
        $types .= 's';
        $params[] = $employeeId;
    }

    $sql .= " ORDER BY
                FIELD(pa.status,'active','approved','draft','completed','cancelled'),
                pa.start_date DESC, pa.id DESC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = pa_normalize_row($row);
    }
    $stmt->close();
    return $rows;
}

/**
 * Create a draft arrangement. Does not alter open overdue until payments are applied.
 *
 * @return array{ok:bool,error?:string,id?:int,arrangement?:array}
 */
function pa_create(mysqli $conn, array $data, ?int $userId = null): array
{
    $employeeId = trim((string) ($data['employee_id'] ?? ''));
    if ($employeeId === '') {
        return ['ok' => false, 'error' => 'Employee is required.'];
    }

    $empStmt = $conn->prepare(
        'SELECT employee_id FROM employees WHERE employee_id = ? AND COALESCE(is_active,1)=1 LIMIT 1'
    );
    if (!$empStmt) {
        return ['ok' => false, 'error' => $conn->error];
    }
    $empStmt->bind_param('s', $employeeId);
    $empStmt->execute();
    $emp = $empStmt->get_result()->fetch_assoc();
    $empStmt->close();
    if (!$emp) {
        return ['ok' => false, 'error' => 'Employee not found or inactive.'];
    }

    $existing = pa_get_active_for_employee($conn, $employeeId);
    if ($existing) {
        return [
            'ok' => false,
            'error' => 'This employee already has an approved/active payment arrangement (#'
                . $existing['id'] . '). Cancel it explicitly before creating another.',
        ];
    }

    $original = round((float) ($data['original_amount'] ?? 0), 2);
    $openDue = payslip_get_carried_due($conn, $employeeId);
    if ($original <= 0) {
        $original = $openDue;
    }
    if ($original <= 0) {
        return ['ok' => false, 'error' => 'No outstanding amount to arrange.'];
    }
    if ($openDue > 0 && $original > $openDue + 0.009) {
        return [
            'ok' => false,
            'error' => 'Original amount cannot exceed open overdue (R' . number_format($openDue, 2) . ').',
        ];
    }

    $startDate = trim((string) ($data['start_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        $startDate = date('Y-m-d');
    }

    $instalmentType = strtolower(trim((string) ($data['instalment_type'] ?? 'fixed')));
    $plan = pa_calculate_plan(
        $original,
        $instalmentType,
        isset($data['payment_percentage']) ? (float) $data['payment_percentage'] : null,
        isset($data['instalment_amount']) ? (float) $data['instalment_amount'] : null,
        $startDate
    );
    if (!$plan['ok']) {
        return $plan;
    }

    // Optional explicit end date (must not be before calculated minimum)
    $endDate = trim((string) ($data['end_date'] ?? ''));
    if ($endDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $endDate = $plan['end_date'];
    } elseif ($endDate < $startDate) {
        return ['ok' => false, 'error' => 'End date cannot be before start date.'];
    }

    $notes = trim((string) ($data['notes'] ?? ''));
    $instalmentAmount = $plan['instalment_amount'];
    $paymentPercentage = $plan['payment_percentage'];
    $status = 'draft';

    $stmt = $conn->prepare(
        'INSERT INTO payment_arrangements (
            employee_id, original_amount, instalment_type, payment_percentage,
            instalment_amount, start_date, end_date, outstanding_balance, status,
            notes, created_by
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => $conn->error];
    }

    $stmt->bind_param(
        'sdsddssdssi',
        $employeeId,
        $original,
        $instalmentType,
        $paymentPercentage,
        $instalmentAmount,
        $startDate,
        $endDate,
        $original,
        $status,
        $notes,
        $userId
    );

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        return ['ok' => false, 'error' => $error];
    }

    $id = (int) $stmt->insert_id;
    $stmt->close();
    $row = pa_get($conn, $id);

    return ['ok' => true, 'id' => $id, 'arrangement' => $row];
}

/**
 * Update a draft arrangement only. Approved plans are immutable.
 *
 * @return array{ok:bool,error?:string,arrangement?:array}
 */
function pa_update_draft(mysqli $conn, int $id, array $data): array
{
    $row = pa_get($conn, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'Arrangement not found.'];
    }
    if ($row['status'] !== 'draft') {
        return [
            'ok' => false,
            'error' => 'Approved payment arrangements cannot be altered. Cancel explicitly and create a new plan if needed.',
        ];
    }

    $original = array_key_exists('original_amount', $data)
        ? round((float) $data['original_amount'], 2)
        : $row['original_amount'];
    $instalmentType = array_key_exists('instalment_type', $data)
        ? strtolower(trim((string) $data['instalment_type']))
        : (string) $row['instalment_type'];
    $startDate = array_key_exists('start_date', $data)
        ? trim((string) $data['start_date'])
        : (string) $row['start_date'];
    $pct = array_key_exists('payment_percentage', $data)
        ? (float) $data['payment_percentage']
        : $row['payment_percentage'];
    $instalmentIn = array_key_exists('instalment_amount', $data)
        ? (float) $data['instalment_amount']
        : $row['instalment_amount'];
    $notes = array_key_exists('notes', $data)
        ? trim((string) $data['notes'])
        : (string) ($row['notes'] ?? '');

    $plan = pa_calculate_plan($original, $instalmentType, $pct, $instalmentIn, $startDate);
    if (!$plan['ok']) {
        return $plan;
    }

    $endDate = trim((string) ($data['end_date'] ?? $plan['end_date']));
    if ($endDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $endDate = $plan['end_date'];
    }

    $instalmentAmount = $plan['instalment_amount'];
    $paymentPercentage = $plan['payment_percentage'];

    $stmt = $conn->prepare(
        'UPDATE payment_arrangements SET
            original_amount = ?, instalment_type = ?, payment_percentage = ?,
            instalment_amount = ?, start_date = ?, end_date = ?,
            outstanding_balance = ?, notes = ?
         WHERE id = ? AND status = \'draft\''
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => $conn->error];
    }
    $stmt->bind_param(
        'dsddssdsi',
        $original,
        $instalmentType,
        $paymentPercentage,
        $instalmentAmount,
        $startDate,
        $endDate,
        $original,
        $notes,
        $id
    );
    if (!$stmt->execute() || $stmt->affected_rows < 1) {
        $error = $stmt->error ?: 'Draft was not updated (it may no longer be editable).';
        $stmt->close();
        return ['ok' => false, 'error' => $error];
    }
    $stmt->close();

    return ['ok' => true, 'arrangement' => pa_get($conn, $id)];
}

/**
 * Approve a draft — locks the plan against silent edits/cancellation.
 *
 * @return array{ok:bool,error?:string,arrangement?:array}
 */
function pa_approve(mysqli $conn, int $id, ?int $userId = null): array
{
    $row = pa_get($conn, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'Arrangement not found.'];
    }
    if ($row['status'] !== 'draft') {
        return ['ok' => false, 'error' => 'Only draft arrangements can be approved.'];
    }

    $existing = pa_get_active_for_employee($conn, (string) $row['employee_id']);
    if ($existing && (int) $existing['id'] !== $id) {
        return [
            'ok' => false,
            'error' => 'Employee already has arrangement #' . $existing['id'] . ' in force.',
        ];
    }

    $today = date('Y-m-d');
    $status = ($today >= $row['start_date']) ? 'active' : 'approved';

    $stmt = $conn->prepare(
        "UPDATE payment_arrangements
         SET status = ?, approved_by = ?, approved_at = NOW()
         WHERE id = ? AND status = 'draft'"
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => $conn->error];
    }
    $stmt->bind_param('sii', $status, $userId, $id);
    if (!$stmt->execute() || $stmt->affected_rows < 1) {
        $stmt->close();
        return ['ok' => false, 'error' => 'Could not approve arrangement.'];
    }
    $stmt->close();

    return ['ok' => true, 'arrangement' => pa_get($conn, $id)];
}

/**
 * Explicit cancellation with a required reason. Never silent.
 *
 * @return array{ok:bool,error?:string,arrangement?:array}
 */
function pa_cancel(mysqli $conn, int $id, string $reason, ?int $userId = null): array
{
    $row = pa_get($conn, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'Arrangement not found.'];
    }
    if ($row['status'] === 'cancelled') {
        return ['ok' => false, 'error' => 'Arrangement is already cancelled.'];
    }
    if ($row['status'] === 'completed') {
        return ['ok' => false, 'error' => 'Completed arrangements cannot be cancelled.'];
    }

    $reason = trim($reason);
    if ($reason === '') {
        return ['ok' => false, 'error' => 'A cancellation reason is required.'];
    }

    $stmt = $conn->prepare(
        "UPDATE payment_arrangements
         SET status = 'cancelled', cancel_reason = ?, cancelled_by = ?, cancelled_at = NOW()
         WHERE id = ? AND status IN ('draft','approved','active')"
    );
    if (!$stmt) {
        return ['ok' => false, 'error' => $conn->error];
    }
    $stmt->bind_param('sii', $reason, $userId, $id);
    if (!$stmt->execute() || $stmt->affected_rows < 1) {
        $stmt->close();
        return ['ok' => false, 'error' => 'Could not cancel arrangement.'];
    }
    $stmt->close();

    return ['ok' => true, 'arrangement' => pa_get($conn, $id)];
}

/**
 * Activate approved arrangements whose start date has arrived.
 */
function pa_activate_due(mysqli $conn): int
{
    $today = date('Y-m-d');
    $stmt = $conn->prepare(
        "UPDATE payment_arrangements
         SET status = 'active'
         WHERE status = 'approved' AND start_date <= ?"
    );
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('s', $today);
    $stmt->execute();
    $n = max(0, (int) $stmt->affected_rows);
    $stmt->close();
    return $n;
}

/**
 * Apply an instalment / partial payment toward an approved arrangement.
 * Settles corresponding open overdue via payslip_pay_overdue and records history.
 *
 * @return array{ok:bool,error?:string,payment_id?:int,paid?:float,balance_after?:float,payslip_id?:int,arrangement?:array}
 */
function pa_apply_payment(
    mysqli $conn,
    int $arrangementId,
    float $amount,
    string $paymentDate,
    ?int $userId = null,
    string $notes = ''
): array {
    pa_activate_due($conn);

    $row = pa_get($conn, $arrangementId);
    if (!$row) {
        return ['ok' => false, 'error' => 'Arrangement not found.'];
    }
    if (!pa_is_payable($row)) {
        return ['ok' => false, 'error' => 'Arrangement is not open for payment.'];
    }
    if ($paymentDate < $row['start_date']) {
        return ['ok' => false, 'error' => 'Payment date cannot be before the arrangement start date.'];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paymentDate)) {
        return ['ok' => false, 'error' => 'Payment date is invalid.'];
    }

    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Payment amount must be greater than zero.'];
    }

    $balanceBefore = (float) $row['outstanding_balance'];
    if ($amount > $balanceBefore + 0.009) {
        return [
            'ok' => false,
            'error' => 'Amount cannot exceed outstanding balance (R' . number_format($balanceBefore, 2) . ').',
        ];
    }

    $openDue = payslip_get_carried_due($conn, (string) $row['employee_id']);
    if ($openDue <= 0) {
        return ['ok' => false, 'error' => 'No open overdue remains to settle against this arrangement.'];
    }
    if ($amount > $openDue + 0.009) {
        $amount = $openDue;
    }

    $conn->begin_transaction();
    try {
        $settle = payslip_pay_overdue($conn, (string) $row['employee_id'], $amount, $paymentDate);
        if (!$settle['ok']) {
            throw new RuntimeException($settle['error'] ?? 'Overdue settlement failed.');
        }

        $balanceAfter = round($balanceBefore - $amount, 2);
        if ($balanceAfter < 0) {
            $balanceAfter = 0.0;
        }

        $payslipId = (int) ($settle['payslip_id'] ?? 0);
        $notes = trim($notes);
        if ($notes === '') {
            $notes = 'Arrangement instalment';
        }

        $payStmt = $conn->prepare(
            'INSERT INTO payment_arrangement_payments (
                arrangement_id, payslip_id, payment_date, amount,
                balance_before, balance_after, notes, created_by
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$payStmt) {
            throw new RuntimeException($conn->error);
        }
        $payStmt->bind_param(
            'iisdddsi',
            $arrangementId,
            $payslipId,
            $paymentDate,
            $amount,
            $balanceBefore,
            $balanceAfter,
            $notes,
            $userId
        );
        if (!$payStmt->execute()) {
            $err = $payStmt->error;
            $payStmt->close();
            throw new RuntimeException($err);
        }
        $paymentId = (int) $payStmt->insert_id;
        $payStmt->close();

        if ($balanceAfter <= 0.009) {
            $upd = $conn->prepare(
                "UPDATE payment_arrangements
                 SET outstanding_balance = 0, status = 'completed', completed_at = NOW()
                 WHERE id = ?"
            );
            if (!$upd) {
                throw new RuntimeException($conn->error);
            }
            $upd->bind_param('i', $arrangementId);
            if (!$upd->execute()) {
                $err = $upd->error;
                $upd->close();
                throw new RuntimeException($err);
            }
            $upd->close();
        } else {
            $status = 'active';
            $upd = $conn->prepare(
                'UPDATE payment_arrangements
                 SET outstanding_balance = ?, status = ?
                 WHERE id = ?'
            );
            if (!$upd) {
                throw new RuntimeException($conn->error);
            }
            $upd->bind_param('dsi', $balanceAfter, $status, $arrangementId);
            if (!$upd->execute()) {
                $err = $upd->error;
                $upd->close();
                throw new RuntimeException($err);
            }
            $upd->close();
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        return ['ok' => false, 'error' => $e->getMessage()];
    }

    return [
        'ok' => true,
        'payment_id' => $paymentId ?? null,
        'paid' => $amount,
        'balance_before' => $balanceBefore,
        'balance_after' => $balanceAfter ?? null,
        'payslip_id' => $payslipId ?? null,
        'arrangement' => pa_get($conn, $arrangementId),
        'open_overdue_remaining' => payslip_get_carried_due($conn, (string) $row['employee_id']),
    ];
}

/**
 * Summary stats for dashboards.
 *
 * @return array{active_count:int,draft_count:int,total_outstanding:float,total_original:float}
 */
function pa_summary_stats(mysqli $conn): array
{
    $stats = [
        'active_count' => 0,
        'draft_count' => 0,
        'total_outstanding' => 0.0,
        'total_original' => 0.0,
    ];
    $sql = "SELECT
              SUM(CASE WHEN status IN ('approved','active') THEN 1 ELSE 0 END) AS active_count,
              SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_count,
              COALESCE(SUM(CASE WHEN status IN ('approved','active') THEN outstanding_balance ELSE 0 END), 0) AS total_outstanding,
              COALESCE(SUM(CASE WHEN status IN ('approved','active') THEN original_amount ELSE 0 END), 0) AS total_original
            FROM payment_arrangements";
    $result = $conn->query($sql);
    if ($result && ($row = $result->fetch_assoc())) {
        $stats['active_count'] = (int) ($row['active_count'] ?? 0);
        $stats['draft_count'] = (int) ($row['draft_count'] ?? 0);
        $stats['total_outstanding'] = round((float) ($row['total_outstanding'] ?? 0), 2);
        $stats['total_original'] = round((float) ($row['total_original'] ?? 0), 2);
    }
    return $stats;
}

/**
 * Map of employee_id => outstanding arrangement balance (active/approved only).
 *
 * @return array<string,float>
 */
function pa_outstanding_by_employee(mysqli $conn): array
{
    $map = [];
    $result = $conn->query(
        "SELECT employee_id, SUM(outstanding_balance) AS bal
         FROM payment_arrangements
         WHERE status IN ('approved','active') AND outstanding_balance > 0
         GROUP BY employee_id"
    );
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $map[(string) $row['employee_id']] = round((float) $row['bal'], 2);
        }
    }
    return $map;
}
