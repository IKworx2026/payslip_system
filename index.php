<?php
include 'config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';

header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

if (auth_is_admin()) {
    header('Location: dashboard.php');
    exit;
}

$error = null;

if (isset($_POST['login'])) {
    if (!isset($_SESSION['login_attempts'])) {
        $_SESSION['login_attempts'] = 0;
        $_SESSION['block_time'] = null;
    }

    if ($_SESSION['login_attempts'] >= 5) {
        if ($_SESSION['block_time'] === null) {
            $_SESSION['block_time'] = time();
        }
        $block_duration = 15 * 60;
        if ((time() - $_SESSION['block_time']) < $block_duration) {
            $error = 'Too many failed login attempts. Please try again after 15 minutes.';
        } else {
            $_SESSION['login_attempts'] = 0;
            $_SESSION['block_time'] = null;
        }
    }

    if ($error === null) {
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');

        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND role = 'admin' LIMIT 1");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $row = $result->fetch_assoc();
            if (password_verify($password, $row['password'])) {
                $_SESSION['login_attempts'] = 0;
                $_SESSION['block_time'] = null;
                $_SESSION['mfa_attempts'] = 0;
                $_SESSION['pending_mfa_user_id'] = (int) $row['user_id'];
                $_SESSION['pending_mfa_username'] = $row['username'];
                $_SESSION['pending_mfa_email'] = $row['email'] ?? null;
                $_SESSION['pending_mfa_role'] = $row['role'];

                if ((int) ($row['mfa_enabled'] ?? 0) === 1) {
                    header('Location: mfa_verify.php');
                } else {
                    header('Location: mfa_setup.php');
                }
                exit;
            }
            $_SESSION['login_attempts']++;
            $error = 'Invalid password.';
        } else {
            $_SESSION['login_attempts']++;
            $error = "Invalid username or you don't have admin privileges.";
        }
        $stmt->close();
    }
}

$authTitle = 'Welcome Back';
$authSub = 'Enter your username and password to sign in';
$authArtTitle = 'Payroll, simplified.';
$authArtSub = 'Create, review, and export payslips from one calm workspace.';
require __DIR__ . '/includes/auth_layout_start.php';
?>
    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="POST">
      <div class="mb-3">
        <label class="form-label">Username</label>
        <input type="text" class="form-control" name="username" placeholder="Your username" required autocomplete="off" />
      </div>
      <div class="mb-3">
        <label class="form-label">Password</label>
        <input type="password" class="form-control" name="password" placeholder="Your password" required autocomplete="off" />
      </div>
      <div class="auth-toggle">
        <button type="button" class="toggle-switch on" id="rememberToggle" aria-pressed="true" onclick="this.classList.toggle('on'); this.setAttribute('aria-pressed', this.classList.contains('on'));"></button>
        <span>Remember me</span>
      </div>
      <button class="btn btn-auth" type="submit" name="login">Sign In</button>
    </form>
    <p class="auth-footer">Authenticator MFA is required after sign-in.</p>
<?php require __DIR__ . '/includes/auth_layout_end.php'; ?>
