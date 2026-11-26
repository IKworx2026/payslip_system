<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');

$action = trim($_GET['action'] ?? '');
$entity = trim($_GET['entity_type'] ?? '');
$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');

$sql = 'SELECT * FROM audit_log WHERE 1=1';
$types = '';
$params = [];

if ($action !== '') {
    $sql .= ' AND action = ?';
    $types .= 's';
    $params[] = $action;
}
if ($entity !== '') {
    $sql .= ' AND entity_type = ?';
    $types .= 's';
    $params[] = $entity;
}
if ($from !== '') {
    $sql .= ' AND DATE(created_at) >= ?';
    $types .= 's';
    $params[] = $from;
}
if ($to !== '') {
    $sql .= ' AND DATE(created_at) <= ?';
    $types .= 's';
    $params[] = $to;
}
$sql .= ' ORDER BY created_at DESC LIMIT 200';

$rows = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
}
if (!empty($rows)) {
    audit_preload_names($conn, $rows);
}
$pageTitle = 'Change History';
$pageEyebrow = 'Audit';
require __DIR__ . '/includes/layout_start.php';
?>
  <form method="GET" class="row g-2 mb-4 soft-card soft-card-body">
    <div class="col-md-2">
      <label class="form-label">Action</label>
      <input type="text" name="action" class="form-control" value="<?= htmlspecialchars($action) ?>" placeholder="create, login..." />
    </div>
    <div class="col-md-2">
      <label class="form-label">Entity</label>
      <input type="text" name="entity_type" class="form-control" value="<?= htmlspecialchars($entity) ?>" placeholder="payslip, employee..." />
    </div>
    <div class="col-md-2">
      <label class="form-label">From</label>
      <input type="date" name="from" class="form-control" value="<?= htmlspecialchars($from) ?>" />
    </div>
    <div class="col-md-2">
      <label class="form-label">To</label>
      <input type="date" name="to" class="form-control" value="<?= htmlspecialchars($to) ?>" />
    </div>
    <div class="col-md-2 d-flex align-items-end">
      <button class="btn btn-primary w-100" type="submit">Filter</button>
    </div>
    <div class="col-md-2 d-flex align-items-end">
      <a class="btn btn-outline-secondary w-100" href="history.php">Reset</a>
    </div>
  </form>

  <div class="soft-card">
    <div class="table-responsive">
      <table class="table table-sm mb-0 align-middle">
        <thead>
          <tr>
            <th style="width:11rem">When</th>
            <th style="width:8rem">User</th>
            <th style="width:7rem">Action</th>
            <th>What happened</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="4" class="text-muted p-3">No history found.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $row): ?>
              <?php
                $summary = audit_summary($row);
                $details = audit_detail_lines($row);
                $badge = audit_action_badge_class((string) $row['action']);
              ?>
              <tr>
                <td class="text-nowrap small"><?= htmlspecialchars($row['created_at']) ?></td>
                <td><?= htmlspecialchars($row['username'] ?? '-') ?></td>
                <td>
                  <span class="badge <?= htmlspecialchars($badge) ?>">
                    <?= htmlspecialchars(str_replace('_', ' ', (string) $row['action'])) ?>
                  </span>
                </td>
                <td>
                  <div class="history-summary"><?= htmlspecialchars($summary) ?></div>
                  <?php if (!empty($details)): ?>
                    <ul class="history-details">
                      <?php foreach ($details as $line): ?>
                        <li><?= htmlspecialchars($line) ?></li>
                      <?php endforeach; ?>
                    </ul>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
