<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
auth_require_admin();

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

$success = null;
$error = null;

if (isset($_POST['add_admin'])) {
  $username = trim($_POST['username'] ?? '');
  $raw_password = trim($_POST['password'] ?? '');
  $email = trim($_POST['email'] ?? '');
  $password = password_hash($raw_password, PASSWORD_DEFAULT);

  $check = $conn->prepare("SELECT user_id FROM users WHERE username = ?");
  $check->bind_param('s', $username);
  $check->execute();
  $check_result = $check->get_result();

  if ($check_result->num_rows > 0) {
    $error = "Username already exists.";
  } else {
    $stmt = $conn->prepare("INSERT INTO users (username, password, email, role) VALUES (?, ?, ?, 'admin')");
    $stmt->bind_param('sss', $username, $password, $email);
    if ($stmt->execute()) {
      log_audit($conn, 'create', 'user', (string) $stmt->insert_id, null, [
        'username' => $username,
        'email' => $email,
        'role' => 'admin',
      ]);
      $success = "Admin user added successfully. They will set up MFA on first login.";
    } else {
      $error = "Error: " . $stmt->error;
    }
    $stmt->close();
  }
  $check->close();
}
$pageTitle = 'Add Admin';
$pageEyebrow = 'Account';
require __DIR__ . '/includes/layout_start.php';
?>
<div class="soft-card" style="max-width: 480px;">
  <div class="soft-card-body">
    <?php if ($success): ?>
      <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="POST">
      <div class="mb-3">
        <label class="form-label">Username</label>
        <input type="text" class="form-control" name="username" required autocomplete="off" />
      </div>
      <div class="mb-3">
        <label class="form-label">Password</label>
        <input type="password" class="form-control" name="password" required autocomplete="off" />
      </div>
      <div class="mb-3">
        <label class="form-label">Email</label>
        <input type="email" class="form-control" name="email" required autocomplete="off" />
      </div>
      <button type="submit" name="add_admin" class="btn btn-primary">Add Admin</button>
    </form>
  </div>
</div>
<?php require __DIR__ . '/includes/layout_end.php'; ?>