<?php
/**
 * Audit trail helper.
 */

function log_audit(
    mysqli $conn,
    string $action,
    ?string $entityType = null,
    ?string $entityId = null,
    $oldValues = null,
    $newValues = null
): void {
    $userId = $_SESSION['user_id'] ?? ($_SESSION['pending_mfa_user_id'] ?? null);
    $username = $_SESSION['username'] ?? ($_SESSION['pending_mfa_username'] ?? null);

    $oldJson = $oldValues === null ? null : json_encode($oldValues, JSON_UNESCAPED_UNICODE);
    $newJson = $newValues === null ? null : json_encode($newValues, JSON_UNESCAPED_UNICODE);

    $stmt = $conn->prepare(
        "INSERT INTO audit_log (user_id, username, action, entity_type, entity_id, old_values, new_values)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        return;
    }

    $uid = $userId !== null ? (int) $userId : 0;
    $userLabel = $username !== null ? (string) $username : '';
    $entityTypeVal = $entityType !== null ? (string) $entityType : '';
    $entityIdVal = $entityId !== null ? (string) $entityId : '';
    $oldJsonVal = $oldJson !== null ? $oldJson : '';
    $newJsonVal = $newJson !== null ? $newJson : '';

    $stmt->bind_param(
        'issssss',
        $uid,
        $userLabel,
        $action,
        $entityTypeVal,
        $entityIdVal,
        $oldJsonVal,
        $newJsonVal
    );
    $stmt->execute();
    $stmt->close();
}

/**
 * Decode audit JSON (stored as string or already an array).
 */
function audit_decode_values($raw): array
{
    if ($raw === null || $raw === '') {
        return [];
    }
    if (is_array($raw)) {
        return $raw;
    }
    $decoded = json_decode((string) $raw, true);
    return is_array($decoded) ? $decoded : [];
}

function audit_money($value): string
{
    if ($value === null || $value === '') {
        return 'R0.00';
    }
    return 'R' . number_format((float) $value, 2);
}

/** @var array<string, string> employee_id => full name */
$GLOBALS['_audit_name_cache'] = $GLOBALS['_audit_name_cache'] ?? [];
/** @var array<string, string> payslip_id => full name */
$GLOBALS['_audit_payslip_name_cache'] = $GLOBALS['_audit_payslip_name_cache'] ?? [];

function audit_person_name(array $data): string
{
    $parts = array_filter([
        trim((string) ($data['first_name'] ?? '')),
        trim((string) ($data['last_name'] ?? '')),
    ]);
    if ($parts) {
        return implode(' ', $parts);
    }
    if (!empty($data['employee_name'])) {
        return trim((string) $data['employee_name']);
    }
    if (!empty($data['username'])) {
        return (string) $data['username'];
    }
    return '';
}

/**
 * Batch-load employee / payslip names for a set of audit rows.
 */
function audit_preload_names(mysqli $conn, array $rows): void
{
    $employeeIds = [];
    $payslipIds = [];

    foreach ($rows as $row) {
        $entity = strtolower(trim((string) ($row['entity_type'] ?? '')));
        $id = trim((string) ($row['entity_id'] ?? ''));
        $old = audit_decode_values($row['old_values'] ?? null);
        $new = audit_decode_values($row['new_values'] ?? null);

        foreach ([$old, $new] as $payload) {
            if (!empty($payload['employee_id'])) {
                $employeeIds[(string) $payload['employee_id']] = true;
            }
        }
        if ($entity === 'employee' && $id !== '') {
            $employeeIds[$id] = true;
        }
        if ($entity === 'payslip' && $id !== '' && $id !== 'all' && ctype_digit($id)) {
            $payslipIds[$id] = true;
        }
        // Export by employee id (non-all)
        if ($entity === 'payslip' && $id !== '' && $id !== 'all' && !ctype_digit($id)) {
            $employeeIds[$id] = true;
        }
    }

    $missingEmp = array_keys(array_diff_key($employeeIds, $GLOBALS['_audit_name_cache']));
    if ($missingEmp) {
        $placeholders = implode(',', array_fill(0, count($missingEmp), '?'));
        $types = str_repeat('s', count($missingEmp));
        $stmt = $conn->prepare(
            "SELECT employee_id, first_name, last_name FROM employees WHERE employee_id IN ($placeholders)"
        );
        if ($stmt) {
            $stmt->bind_param($types, ...$missingEmp);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                if ($name !== '') {
                    $GLOBALS['_audit_name_cache'][(string) $r['employee_id']] = $name;
                }
            }
            $stmt->close();
        }
        foreach ($missingEmp as $eid) {
            if (!isset($GLOBALS['_audit_name_cache'][$eid])) {
                $GLOBALS['_audit_name_cache'][$eid] = '';
            }
        }
    }

    $missingPs = array_keys(array_diff_key($payslipIds, $GLOBALS['_audit_payslip_name_cache']));
    if ($missingPs) {
        $placeholders = implode(',', array_fill(0, count($missingPs), '?'));
        $types = str_repeat('i', count($missingPs));
        $idsInt = array_map('intval', $missingPs);
        $stmt = $conn->prepare(
            "SELECT p.payslip_id, e.employee_id, e.first_name, e.last_name
             FROM payslips p
             INNER JOIN employees e ON e.employee_id = p.employee_id
             WHERE p.payslip_id IN ($placeholders)"
        );
        if ($stmt) {
            $stmt->bind_param($types, ...$idsInt);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
                $pid = (string) $r['payslip_id'];
                if ($name !== '') {
                    $GLOBALS['_audit_payslip_name_cache'][$pid] = $name;
                    $GLOBALS['_audit_name_cache'][(string) $r['employee_id']] = $name;
                }
            }
            $stmt->close();
        }
        foreach ($missingPs as $pid) {
            if (!isset($GLOBALS['_audit_payslip_name_cache'][$pid])) {
                $GLOBALS['_audit_payslip_name_cache'][$pid] = '';
            }
        }
    }
}

function audit_employee_label(?string $employeeId, array $data = []): string
{
    $fromData = audit_person_name($data);
    if ($fromData !== '') {
        return $fromData;
    }
    $eid = trim((string) $employeeId);
    if ($eid === '') {
        return '';
    }
    $cached = $GLOBALS['_audit_name_cache'][$eid] ?? null;
    if ($cached !== null && $cached !== '') {
        return $cached;
    }
    return '';
}

function audit_subject_name(array $row, array $old, array $new): string
{
    $entity = strtolower(trim((string) ($row['entity_type'] ?? '')));
    $id = trim((string) ($row['entity_id'] ?? ''));
    $empId = (string) ($new['employee_id'] ?? $old['employee_id'] ?? ($entity === 'employee' ? $id : ''));

    $name = audit_employee_label($empId, $new)
        ?: audit_employee_label($empId, $old);

    if ($name === '' && $entity === 'payslip' && $id !== '' && $id !== 'all') {
        $name = $GLOBALS['_audit_payslip_name_cache'][$id] ?? '';
        if ($name === '') {
            $name = audit_employee_label($id, []);
        }
    }

    return $name;
}

function audit_field_label(string $key): string
{
    static $labels = [
        'employee_id' => 'Employee',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'employee_name' => 'Employee',
        'email' => 'Email',
        'phone' => 'Phone',
        'monthly_salary' => 'Monthly salary',
        'employment_type' => 'Type',
        'is_active' => 'Active',
        'pay_period' => 'Pay period',
        'amount_paid' => 'Amount paid',
        'net_salary' => 'Net salary',
        'gross_salary' => 'Gross salary',
        'salary_due' => 'Salary due',
        'salary_paid' => 'Salary paid',
        'payment_status' => 'Payment status',
        'format' => 'Format',
        'month' => 'Month',
        'count' => 'Count',
        'bulk' => 'Bulk',
        'updated' => 'Updated existing',
        'paid' => 'Paid',
        'open_before' => 'Open before',
        'remaining' => 'Remaining',
        'month_remaining' => 'Month remaining',
        'settled_prior' => 'Settled prior',
        'original_amount' => 'Original amount due',
        'instalment_type' => 'Instalment type',
        'payment_percentage' => 'Payment percentage',
        'instalment_amount' => 'Instalment amount',
        'outstanding_balance' => 'Outstanding balance',
        'balance_before' => 'Balance before',
        'balance_after' => 'Balance after',
        'cancel_reason' => 'Cancel reason',
        'start_date' => 'Start date',
        'end_date' => 'End date',
        'mfa' => 'MFA',
        'mfa_enabled' => 'MFA enabled',
        'mfa_skipped' => 'MFA skipped',
        'role' => 'Role',
        'username' => 'Username',
        'from' => 'Source',
    ];
    return $labels[$key] ?? ucwords(str_replace('_', ' ', $key));
}

function audit_format_value(string $key, $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    if (is_bool($value)) {
        return $value ? 'yes' : 'no';
    }
    if (is_array($value)) {
        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    $moneyKeys = [
        'monthly_salary', 'amount_paid', 'net_salary', 'gross_salary',
        'salary_due', 'salary_paid', 'paid', 'open_before', 'remaining',
        'month_remaining', 'settled_prior',
    ];
    if (in_array($key, $moneyKeys, true) && is_numeric($value)) {
        return audit_money($value);
    }

    if ($key === 'is_active' || $key === 'mfa_enabled' || $key === 'bulk' || $key === 'updated') {
        return ((int) $value === 1 || $value === true || $value === '1' || $value === 'true') ? 'yes' : 'no';
    }

    if ($key === 'payment_status') {
        return str_replace('_', ' ', (string) $value);
    }

    if ($key === 'employee_id') {
        $label = audit_employee_label((string) $value, []);
        return $label !== '' ? $label : (string) $value;
    }

    return (string) $value;
}

/**
 * Human-readable summary title for a history row.
 */
function audit_summary(array $row): string
{
    $action = strtolower(trim((string) ($row['action'] ?? '')));
    $entity = strtolower(trim((string) ($row['entity_type'] ?? '')));
    $id = trim((string) ($row['entity_id'] ?? ''));
    $old = audit_decode_values($row['old_values'] ?? null);
    $new = audit_decode_values($row['new_values'] ?? null);

    $name = audit_subject_name($row, $old, $new);
    $period = (string) ($new['pay_period'] ?? $old['pay_period'] ?? '');
    $who = $name !== '' ? " for {$name}" : '';

    switch ($action . '|' . $entity) {
        case 'create|employee':
            return $name !== '' ? "Created employee {$name}" : 'Created employee';

        case 'update|employee':
            return $name !== '' ? "Updated employee {$name}" : 'Updated employee';

        case 'deactivate|employee':
            return $name !== '' ? "Deactivated employee {$name}" : 'Deactivated employee';

        case 'delete|employee':
            return $name !== '' ? "Deleted employee {$name}" : 'Deleted employee';

        case 'create|payslip':
            $when = $period !== '' ? " · {$period}" : '';
            $bulk = !empty($new['bulk']) ? ' (bulk)' : '';
            return "Created payslip{$who}{$when}{$bulk}";

        case 'update|payslip':
            $when = $period !== '' ? " · {$period}" : '';
            $bulk = !empty($new['bulk']) ? ' (bulk)' : '';
            return "Updated payslip{$who}{$when}{$bulk}";

        case 'pay_overdue|payslip':
            $paid = isset($new['paid']) ? ' ' . audit_money($new['paid']) : '';
            return "Paid overdue{$paid}{$who} (legacy direct)";

        case 'create|payment_arrangement':
            $amt = isset($new['original_amount']) ? ' ' . audit_money($new['original_amount']) : '';
            return "Created payment arrangement{$amt}{$who}";

        case 'update|payment_arrangement':
            return "Updated payment arrangement draft{$who}";

        case 'approve|payment_arrangement':
            return "Approved payment arrangement{$who}";

        case 'cancel|payment_arrangement':
            return "Cancelled payment arrangement{$who}";

        case 'instalment|payment_arrangement':
            $paid = isset($new['paid']) ? ' ' . audit_money($new['paid']) : '';
            return "Recorded arrangement instalment{$paid}{$who}";

        case 'export|payslip':
            $fmt = strtoupper((string) ($new['format'] ?? 'file'));
            if ($id === 'all') {
                $count = isset($new['count']) ? (int) $new['count'] : 0;
                $month = (string) ($new['month'] ?? '');
                $scope = $month !== '' ? " for {$month}" : '';
                return "Exported {$count} payslip(s) as {$fmt}{$scope}";
            }
            $from = !empty($new['from']) ? ' (from ' . $new['from'] . ')' : '';
            if ($name !== '') {
                return "Exported payslip for {$name} as {$fmt}{$from}";
            }
            return "Exported payslip as {$fmt}{$from}";

        case 'email|payslip':
            $email = (string) ($new['email'] ?? '');
            $when = $period !== '' ? " · {$period}" : '';
            $to = $email !== '' ? " to {$email}" : '';
            return "Emailed payslip{$who}{$when}{$to}";

        case 'create|user':
            $uname = (string) ($new['username'] ?? $name);
            return $uname !== '' ? "Created admin user {$uname}" : 'Created admin user';

        case 'mfa_setup|user':
            $uname = (string) ($row['username'] ?? $new['username'] ?? '');
            return $uname !== '' ? "Enabled MFA for {$uname}" : 'Enabled MFA';

        case 'login|auth':
            if (!empty($new['mfa_skipped'])) {
                return 'Signed in (MFA skipped locally)';
            }
            if (($new['mfa'] ?? '') === 'disabled') {
                return 'Signed in (MFA not required)';
            }
            return 'Signed in';
    }

    $actionLabel = ucwords(str_replace('_', ' ', $action ?: 'action'));
    $entityLabel = $entity !== '' ? ' ' . $entity : '';
    $nameLabel = $name !== '' ? " · {$name}" : '';
    return trim("{$actionLabel}{$entityLabel}{$nameLabel}");
}

/**
 * Bullet details for a history row (what changed / key fields).
 *
 * @return list<string>
 */
function audit_detail_lines(array $row): array
{
    $action = strtolower(trim((string) ($row['action'] ?? '')));
    $entity = strtolower(trim((string) ($row['entity_type'] ?? '')));
    $old = audit_decode_values($row['old_values'] ?? null);
    $new = audit_decode_values($row['new_values'] ?? null);
    $lines = [];

    // Field-level diffs when both old and new exist
    if ($old && $new) {
        $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
        $skip = ['password', 'mfa_secret'];
        foreach ($keys as $key) {
            if (in_array($key, $skip, true)) {
                continue;
            }
            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;
            // Normalize for comparison
            $beforeCmp = is_scalar($before) || $before === null ? (string) ($before ?? '') : json_encode($before);
            $afterCmp = is_scalar($after) || $after === null ? (string) ($after ?? '') : json_encode($after);
            if ($beforeCmp === $afterCmp) {
                continue;
            }
            // Skip dumping entire employee row on deactivate when only is_active matters
            if ($action === 'deactivate' && $key !== 'is_active') {
                continue;
            }
            $lines[] = audit_field_label((string) $key)
                . ': '
                . audit_format_value((string) $key, $before)
                . ' → '
                . audit_format_value((string) $key, $after);
        }
        if ($action === 'deactivate' && empty($lines)) {
            $name = audit_person_name($old);
            if ($name !== '') {
                $lines[] = 'Employee: ' . $name;
            }
            $lines[] = 'Status: active → inactive';
        }
        if ($lines) {
            return $lines;
        }
    }

    // Delete: describe who was removed
    if ($action === 'delete' && $old) {
        $name = audit_employee_label((string) ($old['employee_id'] ?? ''), $old);
        if ($name !== '') {
            $lines[] = 'Employee: ' . $name;
        }
        if (isset($old['monthly_salary'])) {
            $lines[] = 'Monthly salary: ' . audit_money($old['monthly_salary']);
        }
        if ($lines) {
            return $lines;
        }
    }

    // Create / other new-only payloads — curated per action
    if ($new) {
        if ($entity === 'payslip' && ($action === 'create' || $action === 'update')) {
            $empName = audit_employee_label((string) ($new['employee_id'] ?? ''), $new);
            if ($empName !== '') {
                $lines[] = 'Employee: ' . $empName;
            }
            foreach (['pay_period', 'amount_paid', 'net_salary', 'salary_due', 'payment_status'] as $key) {
                if (array_key_exists($key, $new) && $new[$key] !== null && $new[$key] !== '') {
                    $lines[] = audit_field_label($key) . ': ' . audit_format_value($key, $new[$key]);
                }
            }
            if (!empty($new['bulk'])) {
                $lines[] = !empty($new['updated']) ? 'Source: bulk (updated existing)' : 'Source: bulk create';
            }
            return $lines;
        }

        if ($action === 'pay_overdue') {
            $empName = audit_employee_label((string) ($new['employee_id'] ?? ''), $new);
            if ($empName !== '') {
                $lines[] = 'Employee: ' . $empName;
            }
            foreach (['paid', 'open_before', 'remaining', 'month_remaining', 'settled_prior'] as $key) {
                if (array_key_exists($key, $new) && $new[$key] !== null && $new[$key] !== '') {
                    $lines[] = audit_field_label($key) . ': ' . audit_format_value($key, $new[$key]);
                }
            }
            return $lines;
        }

        if ($entity === 'payment_arrangement') {
            $empName = audit_employee_label((string) ($new['employee_id'] ?? $old['employee_id'] ?? ''), $new ?: $old);
            if ($empName !== '') {
                $lines[] = 'Employee: ' . $empName;
            }
            foreach ([
                'original_amount', 'instalment_type', 'payment_percentage', 'instalment_amount',
                'start_date', 'end_date', 'outstanding_balance', 'status', 'cancel_reason',
                'paid', 'balance_before', 'balance_after', 'payment_date', 'payslip_id',
            ] as $key) {
                if (array_key_exists($key, $new) && $new[$key] !== null && $new[$key] !== '') {
                    $lines[] = audit_field_label($key) . ': ' . audit_format_value($key, $new[$key]);
                }
            }
            return $lines;
        }

        if ($action === 'export') {
            $empId = (string) ($row['entity_id'] ?? '');
            if ($empId !== '' && $empId !== 'all') {
                $empName = audit_employee_label($empId, $new)
                    ?: ($GLOBALS['_audit_payslip_name_cache'][$empId] ?? '');
                if ($empName !== '') {
                    $lines[] = 'Employee: ' . $empName;
                }
            }
            foreach (['format', 'month', 'count', 'from'] as $key) {
                if (array_key_exists($key, $new) && $new[$key] !== null && $new[$key] !== '') {
                    $lines[] = audit_field_label($key) . ': ' . audit_format_value($key, $new[$key]);
                }
            }
            return $lines;
        }

        if ($action === 'email') {
            $empName = audit_employee_label((string) ($new['employee_id'] ?? ''), $new);
            if ($empName !== '') {
                $lines[] = 'Employee: ' . $empName;
            }
            foreach (['email', 'pay_period'] as $key) {
                if (array_key_exists($key, $new) && $new[$key] !== null && $new[$key] !== '') {
                    $lines[] = audit_field_label($key) . ': ' . audit_format_value($key, $new[$key]);
                }
            }
            return $lines;
        }

        if ($entity === 'employee' && $action === 'create') {
            $empName = audit_employee_label((string) ($new['employee_id'] ?? ''), $new);
            if ($empName !== '') {
                $lines[] = 'Employee: ' . $empName;
            }
            if (isset($new['monthly_salary'])) {
                $lines[] = 'Monthly salary: ' . audit_money($new['monthly_salary']);
            }
            return $lines;
        }

        if ($entity === 'user' && $action === 'create') {
            foreach (['username', 'email', 'role'] as $key) {
                if (array_key_exists($key, $new) && $new[$key] !== null && $new[$key] !== '') {
                    $lines[] = audit_field_label($key) . ': ' . audit_format_value($key, $new[$key]);
                }
            }
            return $lines;
        }

        // Generic fallback: list new values with labels (skip noise)
        $skip = ['password', 'mfa_secret', 'bulk', 'updated'];
        foreach ($new as $key => $value) {
            if (in_array($key, $skip, true) || $value === null || $value === '') {
                continue;
            }
            $lines[] = audit_field_label((string) $key) . ': ' . audit_format_value((string) $key, $value);
        }
    }

    return $lines;
}

/**
 * Badge colour class for an action.
 */
function audit_action_badge_class(string $action): string
{
    switch (strtolower($action)) {
        case 'create':
            return 'text-bg-success';
        case 'update':
        case 'pay_overdue':
        case 'instalment':
        case 'approve':
            return 'text-bg-primary';
        case 'delete':
        case 'deactivate':
        case 'cancel':
            return 'text-bg-danger';
        case 'export':
        case 'email':
            return 'text-bg-info';
        case 'login':
        case 'mfa_setup':
            return 'text-bg-secondary';
        default:
            return 'text-bg-secondary';
    }
}
