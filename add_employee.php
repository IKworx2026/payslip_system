<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/validation.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');

$success = null;
$error = null;
$edit = null;
$peopleType = employee_type_normalize($_GET['type'] ?? $_POST['employment_type'] ?? 'employee', 'employee');

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $conn->prepare('SELECT * FROM employees WHERE user_id = ?');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $edit = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$edit) {
        $error = 'Person not found.';
    } else {
        $peopleType = employee_type_normalize($edit['employment_type'] ?? $peopleType, $peopleType);
        if (empty($edit['monthly_salary']) && !empty($edit['annual_salary'])) {
            $edit['monthly_salary'] = round((float) $edit['annual_salary'] / 12, 2);
        }
    }
}

$labels = employee_type_labels($peopleType);
$defaultPosition = $peopleType === 'intern' ? 'Intern' : 'Staff';

if (isset($_POST['save_employee'])) {
    $userId = (int) ($_POST['user_id'] ?? 0);
    $employeeId = preg_replace('/\D+/', '', trim($_POST['employee_id'] ?? ''));
    $firstName = trim(preg_replace('/\s+/', ' ', $_POST['first_name'] ?? ''));
    $lastName = trim(preg_replace('/\s+/', ' ', $_POST['last_name'] ?? ''));
    $position = trim(preg_replace('/\s+/', ' ', $_POST['position'] ?? ''));
    $address = trim(preg_replace('/\s+/', ' ', $_POST['address'] ?? ''));
    $contactRaw = trim($_POST['contact_no'] ?? '');
    $contact = $contactRaw !== '' ? validation_normalize_sa_phone($contactRaw) : '';
    $email = trim($_POST['email'] ?? '');
    $monthlySalary = floatval($_POST['monthly_salary'] ?? payslip_default_monthly_salary());
    $annualSalary = round($monthlySalary * 12, 2); // keep legacy column in sync
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $peopleType = employee_type_normalize($_POST['employment_type'] ?? $peopleType, $peopleType);
    $labels = employee_type_labels($peopleType);
    $defaultPosition = $peopleType === 'intern' ? 'Intern' : 'Staff';

    $edit = [
        'user_id' => $userId,
        'employee_id' => $employeeId,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'position' => $position,
        'employment_type' => $peopleType,
        'address' => $address,
        'contact_no' => $contact,
        'email' => $email,
        'monthly_salary' => $monthlySalary,
        'annual_salary' => $annualSalary,
        'is_active' => $isActive,
    ];

    $fieldErrors = validation_employee_fields([
        'employee_id' => $employeeId,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'position' => $position,
        'address' => $address,
        'contact_no' => $contact,
        'email' => $email,
        'monthly_salary' => $monthlySalary,
    ]);

    if (empty($fieldErrors)) {
        $dupSql = 'SELECT user_id FROM employees WHERE employee_id = ?';
        if ($userId > 0) {
            $dupSql .= ' AND user_id <> ?';
        }
        $dupSql .= ' LIMIT 1';
        $dup = $conn->prepare($dupSql);
        if ($userId > 0) {
            $dup->bind_param('si', $employeeId, $userId);
        } else {
            $dup->bind_param('s', $employeeId);
        }
        $dup->execute();
        if ($dup->get_result()->num_rows > 0) {
            $fieldErrors[] = 'A person with this ID already exists.';
        }
        $dup->close();
    }

    if (!empty($fieldErrors)) {
        $error = implode(' ', $fieldErrors);
    } elseif ($userId > 0) {
        $oldStmt = $conn->prepare('SELECT * FROM employees WHERE user_id = ?');
        $oldStmt->bind_param('i', $userId);
        $oldStmt->execute();
        $old = $oldStmt->get_result()->fetch_assoc();
        $oldStmt->close();

        if (!$old) {
            $error = $labels['singular'] . ' not found.';
        } else {
            $stmt = $conn->prepare(
                'UPDATE employees SET employee_id=?, first_name=?, last_name=?, position=?, employment_type=?, address=?, contact_no=?, email=?, monthly_salary=?, annual_salary=?, is_active=? WHERE user_id=?'
            );
            $stmt->bind_param(
                'ssssssssddii',
                $employeeId,
                $firstName,
                $lastName,
                $position,
                $peopleType,
                $address,
                $contact,
                $email,
                $monthlySalary,
                $annualSalary,
                $isActive,
                $userId
            );
            if ($stmt->execute()) {
                log_audit($conn, 'update', 'employee', $employeeId, $old, [
                    'employee_id' => $employeeId,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'employment_type' => $peopleType,
                    'monthly_salary' => $monthlySalary,
                    'is_active' => $isActive,
                ]);
                header('Location: ' . $labels['list_page'] . '?updated=1');
                exit;
            }
            $error = 'Update failed: ' . $stmt->error;
            $stmt->close();
        }
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO employees (employee_id, first_name, last_name, position, employment_type, address, contact_no, email, monthly_salary, annual_salary, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->bind_param(
            'ssssssssddi',
            $employeeId,
            $firstName,
            $lastName,
            $position,
            $peopleType,
            $address,
            $contact,
            $email,
            $monthlySalary,
            $annualSalary,
            $isActive
        );
        if ($stmt->execute()) {
            log_audit($conn, 'create', 'employee', $employeeId, null, [
                'employee_id' => $employeeId,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'employment_type' => $peopleType,
                'monthly_salary' => $monthlySalary,
            ]);
            header('Location: ' . $labels['list_page'] . '?added=1');
            exit;
        }
        $error = 'Insert failed: ' . $stmt->error;
        $stmt->close();
    }
}

$pageTitle = $edit && !empty($edit['user_id'])
    ? 'Edit ' . $labels['singular']
    : $labels['add_label'];
$pageEyebrow = 'People';
$navPeopleType = $peopleType;
require __DIR__ . '/includes/layout_start.php';
?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span><?= htmlspecialchars($edit && !empty($edit['user_id']) ? 'Edit ' . strtolower($labels['singular']) : $labels['add_label']) ?></span>
      <a href="<?= htmlspecialchars($labels['list_page']) ?>" class="btn btn-sm btn-outline-secondary">Back to list</a>
    </div>
    <div class="card-body">
      <form method="POST" class="row g-3">
        <input type="hidden" name="user_id" value="<?= (int) ($edit['user_id'] ?? 0) ?>" />
        <div class="col-md-4">
          <label class="form-label">Type</label>
          <select name="employment_type" class="form-select" required>
            <option value="employee" <?= $peopleType === 'employee' ? 'selected' : '' ?>>Employee</option>
            <option value="intern" <?= $peopleType === 'intern' ? 'selected' : '' ?>>Intern</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">ID (SA ID)</label>
          <input type="text" name="employee_id" class="form-control" required
                 inputmode="numeric" pattern="\d{13}" maxlength="13" minlength="13"
                 title="13-digit South African ID number"
                 value="<?= htmlspecialchars($edit['employee_id'] ?? '') ?>" />
          <div class="form-text">Must be a valid 13-digit SA ID number.</div>
        </div>
        <div class="col-md-4">
          <label class="form-label">First name</label>
          <input type="text" name="first_name" class="form-control" required
                 maxlength="100" pattern="[A-Za-zÀ-ÖØ-öø-ÿ][A-Za-zÀ-ÖØ-öø-ÿ\s'\-\.]*"
                 value="<?= htmlspecialchars($edit['first_name'] ?? '') ?>" />
        </div>
        <div class="col-md-4">
          <label class="form-label">Last name</label>
          <input type="text" name="last_name" class="form-control" required
                 maxlength="100" pattern="[A-Za-zÀ-ÖØ-öø-ÿ][A-Za-zÀ-ÖØ-öø-ÿ\s'\-\.]*"
                 value="<?= htmlspecialchars($edit['last_name'] ?? '') ?>" />
        </div>
        <div class="col-md-4">
          <label class="form-label">Position</label>
          <input type="text" name="position" class="form-control" maxlength="100"
                 value="<?= htmlspecialchars($edit['position'] ?? $defaultPosition) ?>" />
        </div>
        <div class="col-md-4">
          <label class="form-label">Contact</label>
          <input type="tel" name="contact_no" class="form-control"
                 placeholder="0712345678" maxlength="16"
                 pattern="(0\d{9}|\+?27\d{9})"
                 title="South African number, e.g. 0712345678"
                 value="<?= htmlspecialchars($edit['contact_no'] ?? '') ?>" />
        </div>
        <div class="col-md-4">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" maxlength="100"
                 value="<?= htmlspecialchars($edit['email'] ?? '') ?>" />
        </div>
        <div class="col-md-4">
          <label class="form-label">Monthly salary (R)</label>
          <input type="number" step="0.01" min="500" max="1000000" name="monthly_salary" class="form-control" required
                 value="<?= htmlspecialchars(number_format((float) ($edit['monthly_salary'] ?? payslip_default_monthly_salary()), 2, '.', '')) ?>" />
          <div class="form-text">Month left = monthly salary − normal salary paid this month. Overdue is tracked separately.</div>
        </div>
        <div class="col-12">
          <label class="form-label">Address</label>
          <textarea name="address" class="form-control" rows="2" maxlength="500"><?= htmlspecialchars($edit['address'] ?? '') ?></textarea>
        </div>
        <div class="col-12">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" <?= !isset($edit['is_active']) || (int)$edit['is_active'] === 1 ? 'checked' : '' ?> />
            <label class="form-check-label" for="is_active">Active</label>
          </div>
        </div>
        <div class="col-12">
          <button type="submit" name="save_employee" class="btn btn-primary"><?= $edit && !empty($edit['user_id']) ? 'Update' : htmlspecialchars($labels['add_label']) ?></button>
          <a href="<?= htmlspecialchars($labels['list_page']) ?>" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
