<?php
include 'config.php';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';

require_once __DIR__ . '/includes/LocalNoOpQrProvider.php';

use RobThree\Auth\TwoFactorAuth;

header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

auth_require_pending_mfa();

$userId = (int) $_SESSION['pending_mfa_user_id'];
$username = $_SESSION['pending_mfa_username'];

if (!isset($_SESSION['mfa_attempts'])) {
    $_SESSION['mfa_attempts'] = 0;
}

$error = null;
$tfa = new TwoFactorAuth(new LocalNoOpQrProvider(), 'IKWorx Payslip');

$stmt = $conn->prepare("SELECT user_id, username, role, mfa_secret, mfa_enabled FROM users WHERE user_id = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user || (int) $user['mfa_enabled'] !== 1 || empty($user['mfa_secret'])) {
    header('Location: mfa_setup.php');
    exit;
}

if (isset($_POST['verify_mfa'])) {
    if ($_SESSION['mfa_attempts'] >= 5) {
        $error = 'Too many MFA attempts. Please log in again.';
        auth_clear_pending_mfa();
    } else {
        $code = trim($_POST['code'] ?? '');
        if ($tfa->verifyCode($user['mfa_secret'], $code)) {
            auth_complete_login($user);
            auth_send_login_alert($conn, $user['username']);
            log_audit($conn, 'login', 'auth', (string) $user['user_id']);
            header('Location: dashboard.php');
            exit;
        }
        $_SESSION['mfa_attempts']++;
        $error = 'Invalid authenticator code.';
    }
}
$authTitle = 'Authenticator Code';
$authSub = 'Enter the 6-digit code from your authenticator app for ' . $username;
$authArtTitle = 'Secure sign-in.';
$authArtSub = 'Two-factor authentication keeps payroll data protected.';
require __DIR__ . '/includes/auth_layout_start.php';
?>
    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="POST">
      <div class="mb-3">
        <label class="form-label">Code</label>
        <input type="text" class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autofocus autocomplete="one-time-code" placeholder="••••••" />
      </div>
      <button class="btn btn-auth" type="submit" name="verify_mfa">Verify</button>
    </form>
    <p class="auth-footer"><a href="logout.php">Back to login</a></p>
<?php require __DIR__ . '/includes/auth_layout_end.php'; ?>
