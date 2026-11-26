<?php
/**
 * Session / role helpers for the payslip admin area.
 */

function auth_is_admin(): bool
{
    return isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin';
}

function auth_has_pending_mfa(): bool
{
    return isset($_SESSION['pending_mfa_user_id']);
}

function auth_require_admin(): void
{
    if (!auth_is_admin()) {
        header('Location: index.php');
        exit;
    }
}

function auth_require_pending_mfa(): void
{
    if (!auth_has_pending_mfa()) {
        header('Location: index.php');
        exit;
    }
}

function auth_clear_pending_mfa(): void
{
    unset(
        $_SESSION['pending_mfa_user_id'],
        $_SESSION['pending_mfa_username'],
        $_SESSION['pending_mfa_email'],
        $_SESSION['pending_mfa_role'],
        $_SESSION['pending_mfa_secret']
    );
}

function auth_complete_login(array $user): void
{
    auth_clear_pending_mfa();
    $_SESSION['user_id'] = (int) $user['user_id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['login_attempts'] = 0;
    $_SESSION['block_time'] = null;
    $_SESSION['mfa_attempts'] = 0;
}

function auth_send_login_alert(mysqli $conn, string $adminName): void
{
    require_once __DIR__ . '/mailer.php';

    $adminQuery = $conn->query("SELECT email FROM users WHERE role='admin' AND email IS NOT NULL AND email != ''");
    if (!$adminQuery) {
        return;
    }

    $adminEmails = [];
    while ($row = $adminQuery->fetch_assoc()) {
        $adminEmails[] = $row['email'];
    }
    if (empty($adminEmails)) {
        return;
    }

    try {
        $mail = mailer_create();
        foreach ($adminEmails as $email) {
            $mail->addAddress($email);
        }
        $mail->Subject = 'Admin Login Alert';
        $mail->Body = "Admin {$adminName} has logged in to the system on " . date('d F Y H:i:s');
        $mail->send();
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        // Keep login flow resilient if mail fails.
    }
}
