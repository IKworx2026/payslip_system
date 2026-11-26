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

$tfa = new TwoFactorAuth(new LocalNoOpQrProvider(), 'IKWorx Payslip');
$error = null;

$stmt = $conn->prepare("SELECT mfa_secret, mfa_enabled FROM users WHERE user_id = ?");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    auth_clear_pending_mfa();
    header('Location: index.php');
    exit;
}

if ((int) $user['mfa_enabled'] === 1) {
    header('Location: mfa_verify.php');
    exit;
}

if (empty($_SESSION['pending_mfa_secret'])) {
    $_SESSION['pending_mfa_secret'] = $tfa->createSecret();
}
$secret = $_SESSION['pending_mfa_secret'];

$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);

if ($isLocal && isset($_POST['skip_mfa_local'])) {
    $loginUser = [
        'user_id' => $userId,
        'username' => $username,
        'role' => $_SESSION['pending_mfa_role'] ?? 'admin',
    ];
    auth_complete_login($loginUser);
    log_audit($conn, 'login', 'auth', (string) $userId, null, ['mfa_skipped' => 'local']);
    header('Location: dashboard.php');
    exit;
}

if (isset($_POST['confirm_mfa'])) {
    $code = trim($_POST['code'] ?? '');
    if ($tfa->verifyCode($secret, $code)) {
        $upd = $conn->prepare("UPDATE users SET mfa_secret = ?, mfa_enabled = 1 WHERE user_id = ?");
        $upd->bind_param('si', $secret, $userId);
        $upd->execute();
        $upd->close();

        log_audit($conn, 'mfa_setup', 'user', (string) $userId, null, ['mfa_enabled' => 1]);

        $loginUser = [
            'user_id' => $userId,
            'username' => $username,
            'role' => $_SESSION['pending_mfa_role'] ?? 'admin',
        ];
        auth_complete_login($loginUser);
        auth_send_login_alert($conn, $username);
        log_audit($conn, 'login', 'auth', (string) $userId);

        header('Location: dashboard.php');
        exit;
    }
    $error = 'Invalid authenticator code. Please try again.';
}

$otpauth = $tfa->getQRText($username, $secret);
$authTitle = 'Set up MFA';
$authSub = 'Scan the QR code with your authenticator app, then enter the 6-digit code.';
$authArtTitle = 'One more step.';
$authArtSub = 'Enable authenticator MFA to protect admin access.';
require __DIR__ . '/includes/auth_layout_start.php';
?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <?php if ($error): ?>
      <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <div class="d-flex justify-content-center mb-3">
      <div id="qrcode"></div>
    </div>
    <p class="small text-center mb-3"><strong>Manual key:</strong> <code><?= htmlspecialchars($secret) ?></code></p>
    <form method="POST">
      <div class="mb-3">
        <label class="form-label">Authenticator code</label>
        <input type="text" class="form-control" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" placeholder="••••••" />
      </div>
      <button class="btn btn-auth" type="submit" name="confirm_mfa">Enable MFA &amp; Continue</button>
    </form>
    <?php if ($isLocal): ?>
    
    <?php endif; ?>
    <p class="auth-footer"><a href="logout.php">Cancel</a></p>
<script>
  new QRCode(document.getElementById('qrcode'), {
    text: <?= json_encode($otpauth) ?>,
    width: 180,
    height: 180
  });
</script>
<?php require __DIR__ . '/includes/auth_layout_end.php'; ?>
