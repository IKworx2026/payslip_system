<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/payment_arrangements.php';
auth_require_admin();

header('Cache-Control: no-cache, no-store, must-revalidate');

pa_activate_due($conn);

$success = null;
$error = null;
$statusFilter = trim($_GET['status'] ?? 'open');
if (!in_array($statusFilter, ['open', 'all', 'draft', 'approved', 'active', 'completed', 'cancelled'], true)) {
    $statusFilter = 'open';
}

$listStatus = $statusFilter === 'open' ? null : $statusFilter;
$arrangements = pa_list($conn, $listStatus);
if ($statusFilter === 'open') {
    $arrangements = array_values(array_filter(
        $arrangements,
        static fn(array $r): bool => in_array($r['status'], ['draft', 'approved', 'active'], true)
    ));
}

$stats = pa_summary_stats($conn);
$openOverdue = payslip_list_open_overdue($conn);

$pageTitle = 'Payment Arrangements';
$pageEyebrow = 'Payroll';
require __DIR__ . '/includes/layout_start.php';
?>
  <?php if (!empty($_GET['created'])): ?>
    <div class="alert alert-success">Payment arrangement created as draft. Approve it to lock the plan.</div>
  <?php endif; ?>
  <?php if (!empty($_GET['approved'])): ?>
    <div class="alert alert-success">Arrangement approved. Terms are locked and cannot be silently changed.</div>
  <?php endif; ?>
  <?php if (!empty($_GET['cancelled'])): ?>
    <div class="alert alert-warning">Arrangement cancelled with recorded reason.</div>
  <?php endif; ?>
  <?php if (!empty($_GET['paid'])): ?>
    <div class="alert alert-success">Instalment recorded. Outstanding balance updated.</div>
  <?php endif; ?>

  <div class="stat-grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); margin-bottom: 20px;">
    <div class="stat-card">
      <div>
        <div class="stat-label">Active / approved</div>
        <div class="stat-value"><?= (int) $stats['active_count'] ?></div>
      </div>
      <div class="stat-icon warn"><i class="bi bi-calendar2-check"></i></div>
    </div>
    <div class="stat-card">
      <div>
        <div class="stat-label">Drafts</div>
        <div class="stat-value"><?= (int) $stats['draft_count'] ?></div>
      </div>
      <div class="stat-icon"><i class="bi bi-pencil-square"></i></div>
    </div>
    <div class="stat-card">
      <div>
        <div class="stat-label">Arranged outstanding</div>
        <div class="stat-value is-danger">R <?= number_format((float) $stats['total_outstanding'], 2) ?></div>
      </div>
      <div class="stat-icon danger"><i class="bi bi-cash-stack"></i></div>
    </div>
    <div class="stat-card">
      <div>
        <div class="stat-label">Employees with overdue</div>
        <div class="stat-value"><?= count($openOverdue) ?></div>
      </div>
      <div class="stat-icon warn"><i class="bi bi-people"></i></div>
    </div>
  </div>

  <div class="action-bar mb-3">
    <a href="payment_arrangement.php?new=1" class="btn btn-primary">New arrangement</a>
    <a href="pay_overdue.php" class="btn btn-outline-secondary">View overdue</a>
    <div class="d-flex flex-wrap gap-2 ms-auto">
      <?php
        $filters = [
            'open' => 'Open',
            'all' => 'All',
            'draft' => 'Draft',
            'active' => 'Active',
            'approved' => 'Approved',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ];
        foreach ($filters as $key => $label):
      ?>
        <a class="btn btn-sm <?= $statusFilter === $key ? 'btn-primary' : 'btn-outline-secondary' ?>"
           href="?status=<?= urlencode($key) ?>"><?= htmlspecialchars($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="soft-card">
    <div class="soft-card-header">
      <span>Payment arrangements</span>
      <span class="small text-muted"><?= count($arrangements) ?> shown</span>
    </div>
    <?php if (empty($arrangements)): ?>
      <div class="empty-state">
        <strong>No arrangements</strong>
        Create a plan to settle outstanding salary across multiple months.
        <?php if (!empty($openOverdue)): ?>
          <div class="mt-2"><a href="payment_arrangement.php?new=1">Start from open overdue</a></div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th>Employee</th>
              <th>Original due</th>
              <th>Instalment</th>
              <th>Period</th>
              <th>Outstanding</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($arrangements as $row): ?>
              <?php
                $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                $instLabel = $row['instalment_type'] === 'percentage'
                    ? number_format((float) $row['payment_percentage'], 1) . '% · R ' . number_format((float) $row['instalment_amount'], 2)
                    : 'R ' . number_format((float) $row['instalment_amount'], 2) . ' fixed';
              ?>
              <tr>
                <td>
                  <strong><?= htmlspecialchars($name !== '' ? $name : $row['employee_id']) ?></strong>
                  <div class="small text-muted"><code><?= htmlspecialchars($row['employee_id']) ?></code></div>
                </td>
                <td>R <?= number_format((float) $row['original_amount'], 2) ?></td>
                <td><?= htmlspecialchars($instLabel) ?></td>
                <td class="small">
                  <?= htmlspecialchars($row['start_date']) ?>
                  →
                  <?= htmlspecialchars($row['end_date']) ?>
                </td>
                <td class="fw-semibold <?= (float) $row['outstanding_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                  R <?= number_format((float) $row['outstanding_balance'], 2) ?>
                </td>
                <td>
                  <span class="badge <?= pa_status_badge_class($row['status']) ?>">
                    <?= htmlspecialchars(pa_status_label($row['status'])) ?>
                  </span>
                </td>
                <td>
                  <a class="btn btn-sm btn-outline-primary" href="payment_arrangement.php?id=<?= (int) $row['id'] ?>">View</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>
