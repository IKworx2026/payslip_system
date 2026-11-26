<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payslip_pdf.php';
require_once __DIR__ . '/includes/payslip_helpers.php';
require_once __DIR__ . '/includes/mailer.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');

$payslipId = isset($_REQUEST['payslip_id']) ? (int) $_REQUEST['payslip_id'] : 0;
$month = trim($_GET['month'] ?? ($_POST['month'] ?? ''));
if ($month !== '' && !preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = '';
}

$success = null;
$error = null;

function preview_load_payslip(mysqli $conn, int $payslipId): ?array
{
    if ($payslipId <= 0) {
        return null;
    }
    $stmt = $conn->prepare(
        "SELECT e.*, p.* FROM employees e
         INNER JOIN payslips p ON e.employee_id = p.employee_id
         WHERE p.payslip_id = ? LIMIT 1"
    );
    $stmt->bind_param('i', $payslipId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

$data = preview_load_payslip($conn, $payslipId);

// Raw HTML fragment for the preview iframe (no app chrome).
if (isset($_GET['frame']) && (string) $_GET['frame'] === '1') {
    if (!$data) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><body><p>Payslip not found.</p></body></html>';
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo generate_payslip_html($data);
    exit;
}

if (!$data) {
    http_response_code(404);
    $pageTitle = 'Payslip Preview';
    $pageEyebrow = 'View / Export';
    require __DIR__ . '/includes/layout_start.php';
    echo '<div class="alert alert-danger">Payslip not found.</div>';
    echo '<a class="btn btn-outline-secondary" href="view_payslip.php">Back</a>';
    require __DIR__ . '/includes/layout_end.php';
    exit;
}

if (isset($_POST['download_payslip'])) {
    log_audit($conn, 'export', 'payslip', (string) $data['payslip_id'], null, ['format' => 'pdf', 'from' => 'preview']);
    stream_payslip_pdf($data, true);
    exit;
}

if (isset($_POST['send_email'])) {
    $result = payslip_send_email($conn, (int) $data['payslip_id']);
    if ($result['ok']) {
        log_audit($conn, 'email', 'payslip', (string) $data['payslip_id'], null, [
            'employee_id' => $data['employee_id'],
            'employee_name' => trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? '')),
            'email' => $result['email'] ?? ($data['email'] ?? ''),
            'pay_period' => $data['pay_period'] ?? '',
        ]);
        $success = 'Payslip emailed to ' . (string) ($result['email'] ?? $data['email'] ?? '');
    } else {
        $error = $result['error'] ?? 'Failed to send email.';
    }
}

$employeeName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
$employeeEmail = trim((string) ($data['email'] ?? ''));
$hasEmail = $employeeEmail !== '' && filter_var($employeeEmail, FILTER_VALIDATE_EMAIL);
$isOverduePay = payslip_is_overdue_payment($data);
$docLabel = $isOverduePay ? 'Overdue Settlement' : 'Payslip';
$backQs = $month !== '' ? ('?month=' . urlencode($month)) : '';
$frameUrl = 'preview_payslip.php?payslip_id=' . (int) $data['payslip_id'] . '&frame=1';

$pageTitle = 'Preview ' . $docLabel;
$pageEyebrow = 'View / Export';
$hidePageTitle = true;
require __DIR__ . '/includes/layout_start.php';
?>
  <div class="page-header-row">
    <div>
      <p class="page-eyebrow">View / Export</p>
      <h1 class="page-title">Preview <?= htmlspecialchars($docLabel) ?></h1>
      <p class="text-muted mb-0">
        Review <strong><?= htmlspecialchars($employeeName) ?></strong>
        (<?= htmlspecialchars((string) $data['pay_period']) ?>) before sending or downloading.
        <?php if ($isOverduePay): ?>
          <span class="badge text-bg-warning ms-1">Catch-up payment — not a monthly payslip</span>
        <?php endif; ?>
      </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="view_payslip.php<?= $backQs ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Back
      </a>
      <form method="POST" class="d-inline">
        <input type="hidden" name="payslip_id" value="<?= (int) $data['payslip_id'] ?>" />
        <?php if ($month !== ''): ?>
          <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>" />
        <?php endif; ?>
        <button type="submit" name="download_payslip" class="btn btn-outline-danger">
          <i class="bi bi-file-earmark-pdf"></i> Download PDF
        </button>
      </form>
      <?php if ($hasEmail): ?>
        <form method="POST" class="d-inline" onsubmit="return confirm('Send this payslip to <?= htmlspecialchars($employeeEmail, ENT_QUOTES) ?>?');">
          <input type="hidden" name="payslip_id" value="<?= (int) $data['payslip_id'] ?>" />
          <?php if ($month !== ''): ?>
            <input type="hidden" name="month" value="<?= htmlspecialchars($month) ?>" />
          <?php endif; ?>
        <button type="submit" name="send_email" class="btn btn-primary">
          <i class="bi bi-envelope"></i> Send email
        </button>
      </form>
      <?php else: ?>
        <button type="button" class="btn btn-primary" disabled title="Add an email on the employee record first">
          <i class="bi bi-envelope"></i> No email on file
        </button>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <?php if ($isOverduePay): ?>
    <div class="alert alert-warning">
      This is an <strong>overdue settlement receipt</strong>, not a monthly salary payslip.
      It only shows catch-up payment of previously owed salary.
    </div>
  <?php endif; ?>

  <div class="soft-card mb-3">
    <div class="soft-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span>Recipient</span>
      <?php if ($hasEmail): ?>
        <span class="badge text-bg-success"><?= htmlspecialchars($employeeEmail) ?></span>
      <?php else: ?>
        <span class="badge text-bg-warning">No valid email — update employee record to send</span>
      <?php endif; ?>
    </div>
  </div>

  <div class="soft-card">
    <div class="soft-card-header"><?= $isOverduePay ? 'Settlement receipt preview' : 'Payslip preview' ?></div>
    <div class="p-0">
      <iframe
        title="Payslip preview"
        src="<?= htmlspecialchars($frameUrl) ?>"
        style="width:100%;min-height:900px;border:0;background:#fff;border-radius:0 0 12px 12px;"
      ></iframe>
    </div>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
